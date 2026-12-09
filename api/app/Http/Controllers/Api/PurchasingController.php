<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use App\Models\OrderItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Services\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Pembelian suku cadang. Stok hanya bertambah saat barang diterima, dan hanya sekali. */
class PurchasingController extends Controller
{
    /** Status asal yang sah untuk tiap aksi. */
    private const FROM = ['order' => ['draft'], 'receive' => ['ordered'], 'cancel' => ['draft', 'ordered']];

    private const TO = ['order' => 'ordered', 'receive' => 'received', 'cancel' => 'cancelled'];

    /** @response array{data: array<int, array{id: int, name: string, phone: string|null}>} */
    public function suppliers(): JsonResponse
    {
        Gate::authorize('stock.manage');

        return response()->json(['data' => Supplier::orderBy('name')->get()->map(fn (Supplier $s) => ['id' => $s->id, 'name' => $s->name, 'phone' => $s->phone])]);
    }

    /** @status 201 */
    public function storeSupplier(Request $request): JsonResponse
    {
        Gate::authorize('stock.manage');
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30']]);
        $supplier = Supplier::create($data);

        return response()->json(['data' => ['id' => $supplier->id, 'name' => $data['name'], 'phone' => $data['phone'] ?? null]], 201);
    }

    /**
     * @response array{data: array<int, array{id: int, supplier: string, status: 'draft'|'ordered'|'received'|'cancelled', total: int, created_at: string|null, items: array<int, array{name: string, quantity: int, unit_cost: int}>}>}
     */
    public function index(): JsonResponse
    {
        Gate::authorize('stock.manage');
        $orders = PurchaseOrder::with(['supplier', 'items.catalogItem'])->orderByDesc('id')->limit(100)->get();

        return response()->json(['data' => $orders->map(fn (PurchaseOrder $po) => $this->present($po))]);
    }

    /**
     * @status 201
     *
     * @response array{data: array{id: int, supplier: string, status: 'draft'|'ordered'|'received'|'cancelled', total: int, created_at: string|null, items: array<int, array{name: string, quantity: int, unit_cost: int}>}}
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('stock.manage');
        $data = $request->validate([
            'supplier_id' => ['required', 'integer'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.catalog_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.unit_cost' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ]);
        $supplier = Supplier::findOrFail($data['supplier_id']);
        $ids = array_column($data['items'], 'catalog_item_id');
        if (CatalogItem::where('type', OrderItem::PART)->whereIn('id', $ids)->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['items' => 'Pilih suku cadang dari katalog bengkel ini.']);
        }

        $po = DB::transaction(function () use ($supplier, $data) {
            $po = PurchaseOrder::create(['supplier_id' => $supplier->id]);
            $po->items()->createMany($data['items']);

            return $po;
        });

        return response()->json(['data' => $this->present($po)], 201);
    }

    public function order(int $purchaseOrder): JsonResponse
    {
        return $this->transition($purchaseOrder, 'order');
    }

    public function receive(int $purchaseOrder): JsonResponse
    {
        return $this->transition($purchaseOrder, 'receive');
    }

    public function cancel(int $purchaseOrder): JsonResponse
    {
        return $this->transition($purchaseOrder, 'cancel');
    }

    private function transition(int $id, string $action): JsonResponse
    {
        Gate::authorize('stock.manage');
        $po = DB::transaction(function () use ($id, $action) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($id);
            abort_unless(in_array($po->status, self::FROM[$action], true), 409, "Aksi tidak berlaku untuk pesanan berstatus {$po->status}.");
            if ($action === 'receive') {
                $po->items->each(function (PurchaseOrderItem $line) {
                    $part = CatalogItem::lockForUpdate()->findOrFail($line->catalog_item_id);
                    $part->forceFill(['stock' => $part->stock + $line->quantity, 'last_cost' => $line->unit_cost])->save();
                });
                $po->received_at = now();
            }
            $before = $po->status;
            $po->status = self::TO[$action];
            $po->save();
            Audit::record('purchase.'.self::TO[$action], $po, ['status' => $before], ['status' => $po->status]);

            return $po;
        });

        return response()->json(['data' => $this->present($po)]);
    }

    /** @return array{id: int, supplier: string, status: string, total: int, created_at: string|null, items: list<array{name: string, quantity: int, unit_cost: int}>} */
    private function present(PurchaseOrder $po): array
    {
        $po->load(['supplier', 'items.catalogItem']);
        $items = $po->items->map(fn (PurchaseOrderItem $i) => [
            'name' => (string) $i->catalogItem?->name, 'quantity' => $i->quantity, 'unit_cost' => $i->unit_cost,
        ])->values()->all();

        return [
            'id' => (int) $po->id,
            'supplier' => (string) $po->supplier?->name,
            'status' => $po->status,
            'total' => (int) $po->items->sum(fn (PurchaseOrderItem $i) => $i->quantity * $i->unit_cost),
            'created_at' => $po->created_at?->toIso8601String(),
            'items' => $items,
        ];
    }
}
