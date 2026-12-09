<?php

namespace App\Http\Controllers\Api;

use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\WorkOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /**
     * Laporan harian (zona waktu aplikasi):
     * - omzet: total pembayaran sah yang diterima hari itu (tunai dan transfer dipisah);
     * - kendaraan: jumlah kendaraan berbeda yang order-nya dibuat hari itu;
     * - suku cadang: jumlah suku cadang yang dicatat pada order hari itu.
     */
    public function daily(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->summary($request)]);
    }

    /** Laporan harian yang sama sebagai berkas CSV. */
    public function dailyCsv(Request $request): StreamedResponse
    {
        $r = $this->summary($request);
        $rows = [
            ['Tanggal', $r['date']],
            ['Omzet', $r['revenue']],
            ['Tunai', $r['revenue_by_method']['cash']],
            ['Transfer', $r['revenue_by_method']['transfer']],
            ['Kendaraan', $r['vehicles']],
            ['Order kerja', $r['work_orders']],
            [],
            ['Suku cadang', 'Jumlah', 'Nilai'],
            ...$r['parts_used']->map(fn (array $p) => [$this->safeCell($p['name']), $p['quantity'], $p['value']])->all(),
        ];

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            foreach ($rows as $row) {
                fputcsv($out, $row, escape: '');
            }
            fclose($out);
        }, "laporan-{$r['date']}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Mencegah isi sel dijalankan sebagai rumus oleh aplikasi lembar kerja. */
    private function safeCell(string $value): string
    {
        // juga setelah ";": Excel berlokal Indonesia memakainya sebagai pemisah kolom
        return (string) preg_replace('/(^|;)(?=\s*[=+\-@]|[\t\r])/', "$1'", $value);
    }

    /** @return array{date: string, revenue: int, revenue_by_method: array{cash: int, transfer: int}, vehicles: int, work_orders: int, parts_used: Collection<int, array{name: string, quantity: int, value: int}>} */
    private function summary(Request $request): array
    {
        Gate::authorize('report.view');
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $day = isset($data['date']) ? Carbon::parse($data['date']) : today();
        $range = [$day->copy()->startOfDay(), $day->copy()->endOfDay()];
        $org = $request->user()->organization_id;

        $payments = Payment::whereNull('voided_at')->whereBetween('paid_at', $range)->get(['method', 'amount']);
        $orders = WorkOrder::whereBetween('created_at', $range)->where('status', '!=', WorkOrderStatus::Cancelled);
        $parts = DB::table('order_items')
            ->join('work_orders', 'work_orders.id', '=', 'order_items.work_order_id')
            ->where('work_orders.organization_id', $org)
            ->where('work_orders.status', '!=', WorkOrderStatus::Cancelled->value)
            ->where('order_items.type', OrderItem::PART)
            ->whereBetween('order_items.created_at', $range)
            ->selectRaw('order_items.name as name, SUM(order_items.quantity) as quantity, SUM(order_items.quantity * order_items.unit_price) as value')
            ->groupBy('order_items.name')->orderBy('order_items.name')->get();

        return [
            'date' => $day->toDateString(),
            'revenue' => (int) $payments->sum('amount'),
            'revenue_by_method' => [
                'cash' => (int) $payments->where('method', 'cash')->sum('amount'),
                'transfer' => (int) $payments->where('method', 'transfer')->sum('amount'),
            ],
            'vehicles' => (clone $orders)->distinct()->count('vehicle_id'),
            'work_orders' => (clone $orders)->count(),
            'parts_used' => $parts->map(fn ($p) => ['name' => (string) $p->name, 'quantity' => (int) $p->quantity, 'value' => (int) $p->value]),
        ];
    }
}
