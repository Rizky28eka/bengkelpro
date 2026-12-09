<?php

namespace App\Http\Controllers\Api;

use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Reminder;
use App\Models\Vehicle;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Models\WorkOrder;
use App\Services\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class WarrantyController extends Controller
{
    /**
     * @response array{data: array<int, array{id: int, name: string, work_order_id: int, valid_until_date: string, valid_until_odometer: int|null, status: 'active'|'claimed'|'expired'}>}
     */
    public function index(int $vehicle): JsonResponse
    {
        $v = Vehicle::findOrFail($vehicle);
        Gate::authorize('vehicle.view', $v);
        $rows = Warranty::with('claim')->where('vehicle_id', $v->id)->orderByDesc('id')->get();

        return response()->json(['data' => $rows->map(fn (Warranty $w) => [
            'id' => $w->id, 'name' => $w->name, 'work_order_id' => $w->work_order_id,
            'valid_until_date' => $w->valid_until_date->toDateString(),
            'valid_until_odometer' => $w->valid_until_odometer, 'status' => $w->status(),
        ])]);
    }

    /**
     * Klaim sah bila tanggal dan kilometer (pada order klaim) masih dalam batas, dan belum pernah diklaim.
     *
     * @status 201
     */
    public function claim(Request $request, int $warranty): JsonResponse
    {
        $w = Warranty::findOrFail($warranty);
        Gate::authorize('warranty.claim', $w);
        $data = $request->validate(['work_order_id' => ['required', 'integer'], 'notes' => ['nullable', 'string', 'max:500']]);

        $claim = DB::transaction(function () use ($w, $data) {
            $w = Warranty::lockForUpdate()->findOrFail($w->id);
            $order = WorkOrder::findOrFail($data['work_order_id']);
            if ($order->vehicle_id !== $w->vehicle_id || $order->id === $w->work_order_id || $order->status === WorkOrderStatus::Cancelled) {
                throw ValidationException::withMessages(['work_order_id' => 'Pilih order lain untuk kendaraan yang sama.']);
            }
            $problem = match (true) {
                $w->claim !== null => 'Garansi ini sudah diklaim.',
                $w->valid_until_date->lt(today()) => 'Masa garansi sudah berakhir.',
                $w->valid_until_odometer !== null && $order->odometer_in_km > $w->valid_until_odometer => "Melewati batas {$w->valid_until_odometer} km.",
                default => null,
            };
            if ($problem !== null) {
                throw ValidationException::withMessages(['warranty' => $problem]);
            }
            $claim = WarrantyClaim::create(['warranty_id' => $w->id, 'claim_work_order_id' => $order->id, 'notes' => $data['notes'] ?? null]);
            Reminder::where('warranty_id', $w->id)->whereNull('done_at')->update(['done_at' => now()]);
            Audit::record('warranty.claimed', $w, null, ['claim_work_order_id' => $order->id]);

            return $claim;
        });

        return response()->json(['data' => ['id' => $claim->id, 'warranty_id' => $claim->warranty_id, 'claim_work_order_id' => $claim->claim_work_order_id]], 201);
    }
}
