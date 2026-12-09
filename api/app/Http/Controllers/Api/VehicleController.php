<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\Audit;
use App\Support\Permissions;
use App\Support\Plate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class VehicleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('vehicle.view');
        $q = Vehicle::query()->with('customer:id,name')->orderBy('plate');
        if (Permissions::mustScopeToOwn($request->user(), 'vehicle.view')) {
            $q->whereHas('customer', fn ($c) => $c->where('user_id', $request->user()->id));
        }
        if ($request->filled('customer_id')) {
            $q->where('customer_id', $request->integer('customer_id'));
        }
        if ($term = $request->string('q')->trim()->value()) {
            $q->where('plate', 'like', '%'.strtoupper($term).'%');
        }

        return response()->json($q->paginate(25));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('vehicle.manage');
        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'plate' => ['required', 'string', 'max:15'],
            'brand' => ['required', 'string', 'max:60'],
            'model' => ['nullable', 'string', 'max:60'],
            'last_odometer_km' => ['nullable', 'integer', 'min:0', 'max:5000000'],
        ]);
        Customer::findOrFail($data['customer_id']); // harus di organisasi yang sama (cakupan organisasi)
        $data['plate'] = $this->plate($data['plate']);

        return response()->json(['data' => Vehicle::create($data)->refresh()], 201);
    }

    public function show(int $vehicle): JsonResponse
    {
        $v = Vehicle::with('customer:id,name,user_id')->findOrFail($vehicle);
        Gate::authorize('vehicle.view', $v);

        return response()->json(['data' => $v]);
    }

    public function update(Request $request, int $vehicle): JsonResponse
    {
        $v = Vehicle::findOrFail($vehicle);
        Gate::authorize('vehicle.manage', $v);
        $data = $request->validate([
            'plate' => ['sometimes', 'string', 'max:15'],
            'brand' => ['sometimes', 'string', 'max:60'],
            'model' => ['nullable', 'string', 'max:60'],
            'last_odometer_km' => ['sometimes', 'integer', 'min:0', 'max:5000000'],
            'odometer_correction' => ['sometimes', 'boolean'],
        ]);
        if (isset($data['plate'])) {
            $data['plate'] = $this->plate($data['plate'], $v->id);
        }
        if (isset($data['last_odometer_km']) && $data['last_odometer_km'] < $v->last_odometer_km) {
            if (! $request->boolean('odometer_correction')) {
                throw ValidationException::withMessages(['last_odometer_km' => 'Kilometer tidak boleh mundur tanpa koreksi.']);
            }
            Audit::record('vehicle.odometer_corrected', $v, ['last_odometer_km' => $v->last_odometer_km], ['last_odometer_km' => (int) $data['last_odometer_km']]);
        }
        unset($data['odometer_correction']);
        $v->update($data);

        return response()->json(['data' => $v]);
    }

    /**
     * Riwayat servis kendaraan (dipakai juga oleh pelanggan untuk kendaraannya sendiri).
     *
     * @response array{data: array{vehicle: \App\Models\Vehicle, orders: array<int, array{id: int, number: string, status: \App\Enums\WorkOrderStatus, odometer_in_km: int, created_at: string|null, completed_at: string|null, items: array<int, string>}>}}
     */
    public function history(int $vehicle): JsonResponse
    {
        $v = Vehicle::findOrFail($vehicle);
        Gate::authorize('vehicle.view', $v);
        $orders = $v->workOrders()->with('items')->orderByDesc('id')->get()
            ->map(fn (WorkOrder $o) => [
                'id' => $o->id, 'number' => $o->number, 'status' => $o->status->value,
                'odometer_in_km' => $o->odometer_in_km, 'created_at' => $o->created_at,
                'completed_at' => $o->completed_at, 'items' => $o->items->pluck('name'),
            ]);

        return response()->json(['data' => ['vehicle' => $v, 'orders' => $orders]]);
    }

    private function plate(string $raw, ?int $ignoreId = null): string
    {
        $plate = Plate::normalize($raw);
        if ($plate === null) {
            throw ValidationException::withMessages(['plate' => 'Format plat tidak sah (contoh: B 1234 XY).']);
        }
        if (Vehicle::where('plate', $plate)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            throw ValidationException::withMessages(['plate' => 'Plat sudah terdaftar.']);
        }

        return $plate;
    }
}
