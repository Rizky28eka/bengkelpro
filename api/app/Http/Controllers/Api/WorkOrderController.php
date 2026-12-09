<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use App\Models\WorkOrder;
use App\Services\InvoiceCalculator;
use App\Services\WorkOrderService;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class WorkOrderController extends Controller
{
    public function __construct(private WorkOrderService $service) {}

    /**
     * @response array{current_page: int, last_page: int, per_page: int, total: int, data: array<int, array{id: int, organization_id: int, vehicle_id: int, customer_id: int, mechanic_id: int|null, number: string, status: \App\Enums\WorkOrderStatus, complaint: string|null, odometer_in_km: int, completed_at: string|null, picked_up_at: string|null, created_at: string|null, updated_at: string|null, vehicle: array{id: int, plate: string, brand: string, model: string|null}, customer: array{id: int, name: string}, mechanic: array{id: int, name: string}|null}>}
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('workorder.view');
        $user = $request->user();
        $q = WorkOrder::query()->with(['vehicle:id,plate,brand,model', 'customer:id,name', 'mechanic:id,name'])->orderByDesc('id');
        if (Permissions::mustScopeToOwn($user, 'workorder.view')) {
            $user->role === Role::Mechanic
                ? $q->where('mechanic_id', $user->id)
                : $q->whereHas('customer', fn ($c) => $c->where('user_id', $user->id));
        }
        if ($request->filled('status')) {
            $q->where('status', $request->validate(['status' => [Rule::enum(WorkOrderStatus::class)]])['status']);
        }

        return response()->json($q->paginate(25));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('workorder.create');
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'complaint' => ['nullable', 'string', 'max:1000'],
            'odometer_in_km' => ['required', 'integer', 'min:0', 'max:5000000'],
            'mechanic_id' => ['nullable', 'integer'],
        ]);
        if (! empty($data['mechanic_id'])) {
            Gate::authorize('workorder.assign');
        }

        return response()->json(['data' => $this->service->create($data)->refresh()], 201);
    }

    /**
     * @response array{data: array{id: int, organization_id: int, vehicle_id: int, customer_id: int, mechanic_id: int|null, number: string, status: \App\Enums\WorkOrderStatus, complaint: string|null, odometer_in_km: int, completed_at: string|null, picked_up_at: string|null, created_at: string|null, updated_at: string|null, vehicle: \App\Models\Vehicle, customer: \App\Models\Customer, mechanic: array{id: int, name: string}|null, items: array<int, \App\Models\OrderItem>}}
     */
    public function show(int $workOrder): JsonResponse
    {
        $o = $this->find($workOrder);
        Gate::authorize('workorder.view', $o);

        return response()->json(['data' => $o->load(['vehicle', 'customer', 'mechanic:id,name', 'items'])]);
    }

    public function assign(Request $request, int $workOrder): JsonResponse
    {
        $o = $this->find($workOrder);
        Gate::authorize('workorder.assign', $o);
        $data = $request->validate(['mechanic_id' => ['required', 'integer']]);

        return response()->json(['data' => $this->service->assign($o, $data['mechanic_id'])]);
    }

    public function status(Request $request, int $workOrder): JsonResponse
    {
        $o = $this->find($workOrder);
        $data = $request->validate(['status' => ['required', Rule::enum(WorkOrderStatus::class)]]);
        $to = WorkOrderStatus::from($data['status']);
        Gate::authorize($to === WorkOrderStatus::Cancelled ? 'workorder.cancel' : 'workorder.update_status', $o);

        return response()->json(['data' => $this->service->transition($o, $to, $request->user())]);
    }

    public function destroy(int $workOrder): JsonResponse
    {
        $o = $this->find($workOrder);
        Gate::authorize('workorder.delete', $o);
        $this->service->delete($o);

        return response()->json(null, 204);
    }

    public function addItem(Request $request, int $workOrder): JsonResponse
    {
        $o = $this->find($workOrder);
        Gate::authorize('orderitem.manage', $o);
        $data = $request->validate([
            'catalog_item_id' => ['nullable', 'integer'],
            'type' => ['required_without:catalog_item_id', Rule::in([OrderItem::SERVICE, OrderItem::PART])],
            'name' => ['required_without:catalog_item_id', 'string', 'max:120'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'unit_price' => ['required_without:catalog_item_id', 'integer', 'min:0', 'max:1000000000'],
        ]);

        return response()->json(['data' => $this->service->addItem($o, $data, $request->user())->refresh()], 201);
    }

    public function removeItem(int $workOrder, int $item): JsonResponse
    {
        $o = $this->find($workOrder);
        Gate::authorize('orderitem.manage', $o);
        $this->service->removeItem($o, $o->items()->findOrFail($item));

        return response()->json(null, 204);
    }

    /**
     * @response array{data: array{work_order: array{id: int, number: string, status: \App\Enums\WorkOrderStatus}, customer: array{id: int, name: string}, vehicle: array{id: int, plate: string, brand: string, model: string|null}, payments: array<int, array{id: int, method: 'cash'|'transfer', amount: int, is_deposit: bool, paid_at: string, voided_at: string|null}>, lines: array<int, array{id: int, type: 'service'|'part', name: string, quantity: int, unit_price: int, subtotal: int}>, total: int, paid: int, deposit: int, balance: int, status: 'lunas'|'dp'|'belum_bayar'}}
     */
    public function invoice(int $workOrder): JsonResponse
    {
        $o = $this->find($workOrder);
        Gate::authorize('payment.view', $o);

        return response()->json(['data' => [
            'work_order' => $o->only(['id', 'number', 'status']),
            'customer' => $o->customer->only(['id', 'name']),
            'vehicle' => $o->vehicle->only(['id', 'plate', 'brand', 'model']),
            'payments' => $o->payments()->orderBy('id')->get(['id', 'method', 'amount', 'is_deposit', 'paid_at', 'voided_at']),
        ] + InvoiceCalculator::for($o)]);
    }

    private function find(int $id): WorkOrder
    {
        return WorkOrder::findOrFail($id); // cakupan organisasi: order organisasi lain = 404
    }
}
