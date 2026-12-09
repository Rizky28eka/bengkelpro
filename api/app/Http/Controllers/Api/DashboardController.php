<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Reminder;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\ReminderSchedule;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Ringkasan beranda. Bagian yang tidak boleh dilihat peran bernilai null.
     *
     * @response array{data: array{orders: array{pending: int, in_progress: int, done: int}|null, due_reminders: int|null, low_stock: int|null, revenue_today: int|null}}
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $can = fn (string $ability) => Permissions::allows($user, $ability);

        return response()->json(['data' => [
            'orders' => $can('workorder.view') ? $this->orders($user) : null,
            'due_reminders' => $can('reminder.view') ? $this->dueReminders($user) : null,
            'low_stock' => $can('stock.manage') ? CatalogItem::where('type', OrderItem::PART)->whereColumn('stock', '<=', 'reorder_point')->count() : null,
            'revenue_today' => $can('report.view')
                ? (int) Payment::whereNull('voided_at')->whereBetween('paid_at', [today()->startOfDay(), today()->endOfDay()])->sum('amount')
                : null,
        ]]);
    }

    /** @return array{pending: int, in_progress: int, done: int} */
    private function orders(User $user): array
    {
        $q = WorkOrder::query();
        if (Permissions::mustScopeToOwn($user, 'workorder.view')) {
            $user->role === Role::Mechanic
                ? $q->where('mechanic_id', $user->id)
                : $q->whereHas('customer', fn ($c) => $c->where('user_id', $user->id));
        }
        $counts = $q->selectRaw('status, COUNT(*) as total')->groupBy('status')->toBase()->pluck('total', 'status');

        return [
            'pending' => (int) $counts->get(WorkOrderStatus::Pending->value, 0),
            'in_progress' => (int) $counts->get(WorkOrderStatus::InProgress->value, 0),
            'done' => (int) $counts->get(WorkOrderStatus::Done->value, 0),
        ];
    }

    private function dueReminders(User $user): int
    {
        $q = Reminder::with('vehicle')->whereNull('done_at');
        if (Permissions::mustScopeToOwn($user, 'reminder.view')) {
            $q->whereHas('vehicle.customer', fn ($c) => $c->where('user_id', $user->id));
        }

        return $q->get()->filter(fn (Reminder $r) => ReminderSchedule::isDue($r))->count();
    }
}
