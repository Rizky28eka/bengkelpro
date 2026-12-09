<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\WorkOrderStatus;
use App\Events\WorkOrderCompleted;
use App\Models\CatalogItem;
use App\Models\EstimateItem;
use App\Models\OrderItem;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Aturan bisnis order kerja. Semua aturan ada di server; antarmuka hanya menampilkan. */
class WorkOrderService
{
    /** @param  array{vehicle_id: int, complaint?: ?string, odometer_in_km: int, mechanic_id?: ?int}  $data */
    public function create(array $data): WorkOrder
    {
        return DB::transaction(function () use ($data) {
            $vehicle = Vehicle::lockForUpdate()->findOrFail($data['vehicle_id']);
            if ($data['odometer_in_km'] < $vehicle->last_odometer_km) {
                throw ValidationException::withMessages([
                    'odometer_in_km' => "Kilometer tidak boleh lebih kecil dari catatan terakhir ({$vehicle->last_odometer_km} km).",
                ]);
            }
            $mechanicId = $data['mechanic_id'] ?? null;
            if ($mechanicId !== null) {
                $this->mechanic($mechanicId);
            }

            $order = new WorkOrder([
                'vehicle_id' => $vehicle->id,
                'customer_id' => $vehicle->customer_id,
                'mechanic_id' => $mechanicId,
                'number' => $this->nextNumber(),
                'status' => WorkOrderStatus::Pending,
                'complaint' => $data['complaint'] ?? null,
                'odometer_in_km' => $data['odometer_in_km'],
            ]);
            $order->save();
            $vehicle->update(['last_odometer_km' => $data['odometer_in_km']]);
            if ($mechanicId !== null) {
                $this->notifyAssigned($order, $mechanicId);
            }

            return $order;
        });
    }

    public function assign(WorkOrder $order, int $mechanicId): WorkOrder
    {
        $this->mechanic($mechanicId);
        if (in_array($order->status, [WorkOrderStatus::PickedUp, WorkOrderStatus::Cancelled], true)) {
            throw ValidationException::withMessages(['mechanic_id' => 'Order sudah diambil atau dibatalkan.']);
        }
        $before = $order->mechanic_id;
        $order->update(['mechanic_id' => $mechanicId]);
        Audit::record('workorder.assigned', $order, ['mechanic_id' => $before], ['mechanic_id' => $mechanicId]);
        if ($before !== $mechanicId) {
            $this->notifyAssigned($order, $mechanicId);
        }

        return $order;
    }

    /** Lompatan atau mundur status ditolak 409; syarat yang belum terpenuhi ditolak 422. */
    public function transition(WorkOrder $order, WorkOrderStatus $to, User $actor): WorkOrder
    {
        return DB::transaction(function () use ($order, $to, $actor) {
            // dikunci agar dua permintaan bersamaan tidak mengembalikan stok dua kali
            $order = WorkOrder::lockForUpdate()->findOrFail($order->id);
            $from = $order->status;
            if (! $from->canMoveTo($to)) {
                throw new ConflictHttpException('Status hanya bisa maju satu langkah (menunggu → dikerjakan → selesai → diambil) atau dibatalkan sebelum selesai.');
            }
            $this->ensureReady($order, $to, $actor);

            $order->status = $to;
            if ($to === WorkOrderStatus::Done) {
                $order->completed_at = now();
            }
            if ($to === WorkOrderStatus::PickedUp) {
                $order->picked_up_at = now();
            }
            if ($to === WorkOrderStatus::Cancelled) {
                $order->items->each(fn (OrderItem $item) => $this->returnStock($item));
            }
            $order->save();
            Audit::record('workorder.status_changed', $order, ['status' => $from->value], ['status' => $to->value]);
            if ($to === WorkOrderStatus::Done) {
                DB::afterCommit(fn () => WorkOrderCompleted::dispatch($order));
            }

            return $order;
        });
    }

    private function ensureReady(WorkOrder $order, WorkOrderStatus $to, User $actor): void
    {
        $problem = match (true) {
            $actor->role === Role::Mechanic && $to === WorkOrderStatus::PickedUp => 'Penyerahan kendaraan dilakukan kasir atau pemilik.',
            $to === WorkOrderStatus::InProgress && $order->mechanic_id === null => 'Tugaskan montir sebelum pekerjaan dimulai.',
            $to === WorkOrderStatus::Done && $order->items()->count() === 0 => 'Catat minimal satu jasa atau suku cadang sebelum menandai selesai.',
            $to === WorkOrderStatus::PickedUp && InvoiceCalculator::for($order)['balance'] > 0 => 'Tagihan belum lunas.',
            $to === WorkOrderStatus::Cancelled && $order->payments()->whereNull('voided_at')->exists() => 'Batalkan pembayaran lebih dulu sebelum membatalkan order.',
            default => null,
        };
        if ($problem !== null) {
            throw ValidationException::withMessages(['status' => $problem]);
        }
    }

    /** Mengunci order lalu memeriksa ulang statusnya, agar tidak berlomba dengan pembatalan atau pembayaran. */
    private function lockEditable(WorkOrder $order): WorkOrder
    {
        $order = WorkOrder::lockForUpdate()->findOrFail($order->id);
        if (! in_array($order->status, [WorkOrderStatus::Pending, WorkOrderStatus::InProgress], true)) {
            throw ValidationException::withMessages(['status' => 'Item hanya bisa diubah saat order menunggu atau dikerjakan.']);
        }

        return $order;
    }

    private function returnStock(OrderItem $item): void
    {
        if ($item->catalog_item_id === null) {
            return;
        }
        $cat = CatalogItem::lockForUpdate()->find($item->catalog_item_id);
        if ($cat?->isPart()) {
            $cat->increment('stock', $item->quantity);
        }
    }

    /**
     * Menambah item. Dari katalog: harga diambil dari katalog dan stok suku cadang berkurang (terkunci, tidak bisa negatif).
     * Item bebas (harga diketik) hanya untuk peran yang boleh menentukan harga.
     *
     * @param  array{catalog_item_id?: ?int, type?: string, name?: string, quantity: int, unit_price?: int}  $data
     */
    public function addItem(WorkOrder $order, array $data, User $actor): OrderItem
    {
        return DB::transaction(function () use ($order, $data, $actor) {
            $order = $this->lockEditable($order);
            $qty = $data['quantity'];
            if (! empty($data['catalog_item_id'])) {
                $cat = CatalogItem::lockForUpdate()->findOrFail($data['catalog_item_id']);
                if (! $cat->active) {
                    throw ValidationException::withMessages(['catalog_item_id' => 'Item katalog tidak aktif.']);
                }
                if ($cat->isPart()) {
                    if ($cat->stock < $qty) {
                        throw ValidationException::withMessages(['quantity' => "Stok tidak cukup (tersisa {$cat->stock})."]);
                    }
                    $before = $cat->stock;
                    $cat->decrement('stock', $qty);
                    $this->warnLowStock($cat, $before);
                }
                $item = $order->items()->create([
                    'catalog_item_id' => $cat->id, 'type' => $cat->type, 'name' => $cat->name,
                    'quantity' => $qty, 'unit_price' => $cat->price,
                ]);
            } else {
                if (! $actor->hasRole(Role::Owner, Role::Cashier)) {
                    throw ValidationException::withMessages(['catalog_item_id' => 'Pilih item dari katalog; harga tidak bisa diketik manual oleh peran ini.']);
                }
                $item = $order->items()->create([
                    'type' => $data['type'], 'name' => $data['name'], 'quantity' => $qty, 'unit_price' => $data['unit_price'],
                ]);
            }
            Audit::record('orderitem.added', $order, null, [
                'name' => $item->name, 'quantity' => $item->quantity, 'unit_price' => $item->unit_price,
            ]);

            return $item;
        });
    }

    private function notifyAssigned(WorkOrder $order, int $mechanicId): void
    {
        $order->loadMissing('vehicle');
        app(Notifier::class)->send([User::findOrFail($mechanicId)], 'order_assigned', "Order baru untuk {$order->vehicle->plate}", "Order {$order->number} ditugaskan kepada Anda.", "/order/{$order->id}");
    }

    /** Hanya saat stok baru menyentuh titik pesan ulang, supaya tidak mengulang peringatan. */
    private function warnLowStock(CatalogItem $cat, int $stockBefore): void
    {
        $cat->refresh();
        if ($stockBefore > $cat->reorder_point && $cat->stock <= $cat->reorder_point) {
            $users = User::where('organization_id', $cat->organization_id)->whereIn('role', [Role::Owner->value, Role::Warehouse->value])->whereNull('revoked_at')->get();
            app(Notifier::class)->send($users, 'low_stock', "Stok {$cat->name} menipis", "Tersisa {$cat->stock}. Buat pesanan pembelian.", '/pembelian');
        }
    }

    /** Item yang disetujui pelanggan: harga mengikuti estimasi, stok suku cadang dipotong. Panggil di dalam transaksi. */
    public function addApprovedItem(WorkOrder $order, EstimateItem $line): void
    {
        $cat = $line->catalog_item_id === null ? null : CatalogItem::withoutGlobalScopes()->lockForUpdate()->find($line->catalog_item_id);
        if ($cat?->isPart()) {
            if ($cat->stock < $line->quantity) {
                throw ValidationException::withMessages(['quantity' => "Stok {$cat->name} tidak cukup. Hubungi bengkel."]);
            }
            $cat->decrement('stock', $line->quantity);
        }
        $order->items()->create([
            'catalog_item_id' => $cat?->id, 'type' => $line->type, 'name' => $line->name,
            'quantity' => $line->quantity, 'unit_price' => $line->unit_price,
        ]);
    }

    public function removeItem(WorkOrder $order, OrderItem $item): void
    {
        DB::transaction(function () use ($order, $item) {
            $order = $this->lockEditable($order);
            $item = $order->items()->lockForUpdate()->findOrFail($item->id); // sudah dihapus permintaan lain = 404
            $inv = InvoiceCalculator::for($order);
            if ($inv['paid'] > $inv['total'] - $item->subtotal()) {
                throw ValidationException::withMessages(['item' => 'Tidak bisa menghapus: total akan lebih kecil dari yang sudah dibayar.']);
            }
            $this->returnStock($item);
            Audit::record('orderitem.removed', $order, [
                'name' => $item->name, 'quantity' => $item->quantity, 'unit_price' => $item->unit_price,
            ], null);
            $item->delete();
        });
    }

    public function delete(WorkOrder $order): void
    {
        if ($order->status !== WorkOrderStatus::Pending || $order->payments()->exists()) {
            throw ValidationException::withMessages(['status' => 'Hanya order menunggu tanpa pembayaran yang bisa dihapus.']);
        }
        DB::transaction(function () use ($order) {
            foreach ($order->items as $item) {
                $this->removeItem($order, $item);
            }
            Audit::record('workorder.deleted', $order, ['number' => $order->number, 'complaint' => $order->complaint], null);
            $order->delete();
        });
    }

    private function mechanic(int $id): User
    {
        $user = User::where('organization_id', auth()->user()->organization_id)->find($id);
        if ($user === null || $user->role !== Role::Mechanic || $user->isRevoked()) {
            throw ValidationException::withMessages(['mechanic_id' => 'Montir tidak ditemukan.']);
        }

        return $user;
    }

    private function nextNumber(): string
    {
        $prefix = 'WO-'.now()->format('Ymd').'-';
        // ambil nomor terbesar hari ini (bukan jumlah) agar order yang dihapus tidak membuat nomor ganda
        $last = WorkOrder::where('number', 'like', $prefix.'%')->orderByDesc('number')->value('number');
        $next = $last === null ? 1 : ((int) substr((string) $last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }
}
