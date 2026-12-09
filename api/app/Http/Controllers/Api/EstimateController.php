<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\OrderItem;
use App\Models\Organization;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\EstimateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class EstimateController extends Controller
{
    public function __construct(private EstimateService $service) {}

    /** Estimasi terbaru untuk order ini, atau null. */
    public function show(int $workOrder): JsonResponse
    {
        $order = WorkOrder::findOrFail($workOrder);
        Gate::authorize('estimate.manage', $order);
        $latest = Estimate::with('items')->where('work_order_id', $order->id)->orderByDesc('version')->first();

        return response()->json(['data' => $latest === null ? null : $this->present($latest)]);
    }

    /** `token` hanya dikirim sekali, saat estimasi dibuat. */
    public function store(Request $request, int $workOrder): JsonResponse
    {
        $order = WorkOrder::findOrFail($workOrder);
        Gate::authorize('estimate.manage', $order);
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.catalog_item_id' => ['nullable', 'integer'],
            'items.*.type' => ['required_without:items.*.catalog_item_id', Rule::in([OrderItem::SERVICE, OrderItem::PART])],
            'items.*.name' => ['required_without:items.*.catalog_item_id', 'string', 'max:120'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'items.*.unit_price' => ['required_without:items.*.catalog_item_id', 'integer', 'min:0', 'max:1000000000'],
        ]);
        [$estimate, $token] = $this->service->create($order, array_values($data['items']));

        return response()->json(['data' => $this->present($estimate), 'token' => $token, 'url' => url("/estimasi/$token")], 201);
    }

    /**
     * Publik: tanpa nama, nomor telepon, atau alamat pelanggan.
     *
     * @response array{data: array{workshop: string, number: string, plate: string, id: int, version: int, expires_at: string, responded_at: string|null, total: int, items: array<int, array{id: int, type: string, name: string, quantity: int, unit_price: int, subtotal: int, approval_status: string}>}}
     */
    public function publicShow(string $token): JsonResponse
    {
        $estimate = $this->service->findByToken($token);
        $order = WorkOrder::withoutGlobalScopes()->findOrFail($estimate->work_order_id);

        return response()->json(['data' => [
            'workshop' => Organization::findOrFail($estimate->organization_id)->name,
            'number' => $order->number,
            'plate' => Vehicle::withoutGlobalScopes()->findOrFail($order->vehicle_id)->plate,
        ] + $this->present($estimate)]);
    }

    public function publicRespond(Request $request, string $token): JsonResponse
    {
        $estimate = $this->service->findByToken($token);
        $data = $request->validate([
            'decisions' => ['required', 'array', 'max:50'],
            'decisions.*.id' => ['required', 'integer', 'distinct'],
            'decisions.*.approved' => ['required', 'boolean'],
        ]);
        $this->service->respond($estimate, array_map(boolval(...), array_column($data['decisions'], 'approved', 'id')));

        return response()->json(['message' => 'Terima kasih, jawaban Anda sudah diterima.']);
    }

    /** @return array{id: int, version: int, expires_at: string, responded_at: string|null, total: int, items: list<array{id: int, type: string, name: string, quantity: int, unit_price: int, subtotal: int, approval_status: string}>} */
    private function present(Estimate $estimate): array
    {
        $items = $estimate->items()->get()->map(fn (EstimateItem $i) => [
            'id' => (int) $i->id, 'type' => (string) $i->type, 'name' => (string) $i->name,
            'quantity' => (int) $i->quantity, 'unit_price' => (int) $i->unit_price,
            'subtotal' => (int) $i->quantity * (int) $i->unit_price, 'approval_status' => (string) $i->approval_status,
        ])->values()->all();

        return [
            'id' => (int) $estimate->id,
            'version' => (int) $estimate->version,
            'expires_at' => $estimate->expires_at->toIso8601String(),
            'responded_at' => $estimate->responded_at?->toIso8601String(),
            'total' => (int) array_sum(array_column($items, 'subtotal')),
            'items' => $items,
        ];
    }
}
