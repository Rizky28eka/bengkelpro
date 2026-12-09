<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendReminder;
use App\Models\Reminder;
use App\Models\Vehicle;
use App\Services\ReminderSchedule;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ReminderController extends Controller
{
    /**
     * @response array{data: array<int, array{id: int, organization_id: int, vehicle_id: int, due_date: string|null, due_odometer_km: int|null, note: string, sent_at: string|null, done_at: string|null, work_order_id: int|null, status: 'pending'|'sent'|'failed', last_error: string|null, dispatched_on: string|null, created_at: string|null, updated_at: string|null, is_due: bool, vehicle: array{id: int, plate: string, brand: string, last_odometer_km: int, customer_id: int}}>}
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('reminder.view');
        $q = Reminder::query()->with('vehicle:id,plate,brand,last_odometer_km,customer_id')->whereNull('done_at')->orderBy('due_date');
        if (Permissions::mustScopeToOwn($request->user(), 'reminder.view')) {
            $q->whereHas('vehicle.customer', fn ($c) => $c->where('user_id', $request->user()->id));
        }
        $items = $q->get();
        if ($request->boolean('due')) {
            $items = $items->filter(fn (Reminder $r) => ReminderSchedule::isDue($r))->values();
        }

        return response()->json(['data' => $items->map(fn (Reminder $r) => $r->toArray() + ['is_due' => ReminderSchedule::isDue($r)])]);
    }

    /** Pengingat berdasarkan tanggal, kilometer, atau keduanya (minimal salah satu). */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('reminder.manage');
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'due_date' => ['nullable', 'date', 'after_or_equal:today'],
            'due_odometer_km' => ['nullable', 'integer', 'min:1', 'max:5000000'],
            'note' => ['required', 'string', 'max:200'],
        ]);
        if (empty($data['due_date']) && empty($data['due_odometer_km'])) {
            throw ValidationException::withMessages(['due_date' => 'Isi tanggal atau kilometer servis berikutnya.']);
        }
        $vehicle = Vehicle::findOrFail($data['vehicle_id']);
        if (! empty($data['due_odometer_km']) && $data['due_odometer_km'] <= $vehicle->last_odometer_km) {
            throw ValidationException::withMessages(['due_odometer_km' => "Harus lebih besar dari kilometer terakhir ({$vehicle->last_odometer_km} km)."]);
        }

        return response()->json(['data' => Reminder::create($data)->refresh()], 201);
    }

    /** Kirim atau kirim ulang sekarang; hasilnya terlihat pada `status` dan `last_error`. */
    public function send(int $reminder): JsonResponse
    {
        $r = Reminder::findOrFail($reminder);
        Gate::authorize('reminder.manage', $r);
        if ($r->done_at !== null) {
            throw ValidationException::withMessages(['reminder' => 'Pengingat sudah ditutup.']);
        }
        SendReminder::dispatchSync($r->id, today()->toDateString());

        return response()->json(['data' => $r->refresh()]);
    }

    public function done(int $reminder): JsonResponse
    {
        $r = Reminder::findOrFail($reminder);
        Gate::authorize('reminder.manage', $r);
        $r->forceFill(['done_at' => now()])->save();

        return response()->json(['data' => $r]);
    }
}
