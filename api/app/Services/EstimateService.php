<?php

namespace App\Services;

use App\Enums\WorkOrderStatus;
use App\Models\CatalogItem;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\GoneHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Estimasi dan persetujuan pelanggan. Hanya item yang disetujui yang masuk ke order, dengan harga yang disetujui. */
class EstimateService
{
    public const VALID_HOURS = 48;

    public function __construct(private WorkOrderService $orders) {}

    /**
     * Membuat versi baru dan membatalkan tautan sebelumnya.
     *
     * @param  list<array{catalog_item_id?: ?int, type?: string, name?: string, quantity: int, unit_price?: int}>  $lines
     * @return array{Estimate, string} estimasi dan token asli (hanya tersedia saat ini)
     */
    public function create(WorkOrder $order, array $lines): array
    {
        return DB::transaction(function () use ($order, $lines) {
            $order = WorkOrder::lockForUpdate()->findOrFail($order->id);
            $this->ensureNotStarted($order);

            $items = array_map(function (array $line) {
                if (empty($line['catalog_item_id'])) {
                    return ['type' => $line['type'], 'name' => $line['name'], 'quantity' => $line['quantity'], 'unit_price' => $line['unit_price']];
                }
                $cat = CatalogItem::findOrFail($line['catalog_item_id']);
                if (! $cat->active) {
                    throw ValidationException::withMessages(['items' => "{$cat->name} tidak aktif."]);
                }

                return ['catalog_item_id' => $cat->id, 'type' => $cat->type, 'name' => $cat->name, 'quantity' => $line['quantity'], 'unit_price' => $cat->price];
            }, $lines);

            $previous = Estimate::where('work_order_id', $order->id);
            $version = (int) (clone $previous)->max('version') + 1;
            (clone $previous)->whereNull('responded_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);

            $token = Str::random(64);
            $estimate = new Estimate([
                'work_order_id' => $order->id, 'version' => $version,
                'token_hash' => Estimate::hashToken($token), 'expires_at' => now()->addHours(self::VALID_HOURS),
            ]);
            $estimate->organization_id = $order->organization_id;
            $estimate->save();
            $estimate->items()->createMany($items);
            Audit::record('estimate.created', $estimate, null, ['work_order_id' => $order->id, 'version' => $version]);

            return [$estimate->refresh()->load('items'), $token];
        });
    }

    /** Pencarian publik: tanpa cakupan organisasi, karena pembukanya bisa staf bengkel lain yang sedang masuk. */
    public function findByToken(string $token): Estimate
    {
        $estimate = Estimate::withoutGlobalScopes()->where('token_hash', Estimate::hashToken($token))->first();
        if ($estimate === null || $estimate->revoked_at !== null) {
            throw new NotFoundHttpException('Tautan estimasi tidak ditemukan.');
        }
        if ($estimate->responded_at === null && $estimate->expires_at->isPast()) {
            throw new GoneHttpException('Tautan estimasi sudah kedaluwarsa. Minta tautan baru ke bengkel.');
        }

        return $estimate;
    }

    /** @param  array<int, bool>  $decisions  id item => disetujui */
    public function respond(Estimate $estimate, array $decisions): void
    {
        DB::transaction(function () use ($estimate, $decisions) {
            $estimate = Estimate::withoutGlobalScopes()->lockForUpdate()->findOrFail($estimate->id);
            if ($estimate->responded_at !== null) {
                throw new ConflictHttpException('Estimasi ini sudah dijawab.');
            }
            $order = WorkOrder::withoutGlobalScopes()->lockForUpdate()->findOrFail($estimate->work_order_id);
            $this->ensureNotStarted($order);

            $items = $estimate->items()->get();
            if ($items->pluck('id')->sort()->values()->all() !== collect(array_keys($decisions))->sort()->values()->all()) {
                throw ValidationException::withMessages(['decisions' => 'Jawab setiap item: setuju atau tolak.']);
            }
            $items->each(function (EstimateItem $item) use ($order, $decisions) {
                $approved = $decisions[$item->id];
                $item->update(['approval_status' => $approved ? 'approved' : 'rejected']);
                if ($approved) {
                    $this->orders->addApprovedItem($order, $item);
                }
            });
            $estimate->forceFill(['responded_at' => now()])->save();
            Audit::record('estimate.responded', $estimate, null, ['approved' => count(array_filter($decisions)), 'total' => count($decisions)]);
        });
    }

    private function ensureNotStarted(WorkOrder $order): void
    {
        if ($order->status !== WorkOrderStatus::Pending) {
            throw new ConflictHttpException('Estimasi hanya berlaku sebelum pekerjaan dimulai.');
        }
    }
}
