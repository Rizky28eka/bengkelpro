<?php

namespace App\Http\Controllers\Api;

use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\WorkOrder;
use App\Services\Audit;
use App\Services\InvoiceCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    /**
     * Mencatat pembayaran tunai/transfer. Pembayaran sebelum pekerjaan selesai otomatis ditandai DP.
     * Jumlah tidak boleh melebihi sisa tagihan. Dengan header `Idempotency-Key`, permintaan yang diulang
     * mengembalikan pembayaran yang sama; kunci yang sama untuk isi berbeda ditolak 409.
     */
    public function store(Request $request, int $workOrder): JsonResponse
    {
        Gate::authorize('payment.create');
        $key = trim((string) $request->header('Idempotency-Key'));
        $key = $key === '' ? null : $key;
        validator(['idempotency_key' => $key], ['idempotency_key' => ['nullable', 'string', 'max:100']])->validate();
        $data = $request->validate([
            'method' => ['required', Rule::in(['cash', 'transfer'])],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
        ]);

        $payment = DB::transaction(function () use ($workOrder, $data, $request, $key) {
            $order = WorkOrder::lockForUpdate()->findOrFail($workOrder);
            $previous = $key === null ? null : Payment::where('idempotency_key', $key)->first();
            if ($previous !== null) {
                $same = $previous->work_order_id === $order->id && $previous->method === $data['method'] && $previous->amount === (int) $data['amount'];
                abort_unless($same, 409, 'Idempotency-Key sudah dipakai untuk pembayaran lain.');

                return $previous;
            }
            if ($order->status === WorkOrderStatus::Cancelled) {
                throw ValidationException::withMessages(['amount' => 'Order sudah dibatalkan.']);
            }
            $inv = InvoiceCalculator::for($order);
            if ($inv['total'] === 0) {
                throw ValidationException::withMessages(['amount' => 'Belum ada item pada order ini.']);
            }
            if ($data['amount'] > $inv['balance']) {
                throw ValidationException::withMessages(['amount' => "Melebihi sisa tagihan (Rp{$inv['balance']})."]);
            }
            $payment = new Payment([
                'work_order_id' => $order->id,
                'received_by' => $request->user()->id,
                'method' => $data['method'],
                'amount' => $data['amount'],
                'is_deposit' => in_array($order->status, [WorkOrderStatus::Pending, WorkOrderStatus::InProgress], true),
                'paid_at' => now(),
            ]);
            $payment->forceFill(['idempotency_key' => $key])->save();
            Audit::record('payment.created', $payment, null, $payment->only(['method', 'amount', 'is_deposit', 'work_order_id']));

            return $payment;
        });

        return response()->json(['data' => $payment->refresh()], 201);
    }

    public function void(int $payment): JsonResponse
    {
        $p = Payment::findOrFail($payment);
        Gate::authorize('payment.void', $p);
        // kunci order lebih dulu agar tidak berlomba dengan penyerahan kendaraan
        $p = DB::transaction(function () use ($p) {
            $order = WorkOrder::lockForUpdate()->findOrFail($p->work_order_id);
            $p = Payment::lockForUpdate()->findOrFail($p->id);
            if ($p->voided_at !== null) {
                throw ValidationException::withMessages(['payment' => 'Pembayaran sudah dibatalkan.']);
            }
            if ($order->status === WorkOrderStatus::PickedUp) {
                throw ValidationException::withMessages(['payment' => 'Kendaraan sudah diambil; pembayaran tidak bisa dibatalkan.']);
            }
            $p->forceFill(['voided_at' => now()])->save();
            Audit::record('payment.voided', $p, ['amount' => $p->amount, 'voided' => false], ['voided' => true]);

            return $p;
        });

        return response()->json(['data' => $p]);
    }
}
