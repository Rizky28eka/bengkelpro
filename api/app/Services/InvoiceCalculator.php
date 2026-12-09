<?php

namespace App\Services;

use App\Models\WorkOrder;

/** Menghitung nota dari item dan pembayaran (pembayaran yang dibatalkan tidak dihitung). Satuan: rupiah. */
class InvoiceCalculator
{
    /** @return array{lines: list<array<string, mixed>>, total: int, paid: int, deposit: int, balance: int, status: string} */
    public static function for(WorkOrder $order): array
    {
        $order->loadMissing(['items', 'payments']);
        $lines = $order->items->map(fn ($i) => [
            'id' => $i->id, 'type' => $i->type, 'name' => $i->name,
            'quantity' => $i->quantity, 'unit_price' => $i->unit_price, 'subtotal' => $i->subtotal(),
        ])->values()->all();
        $total = (int) $order->items->sum(fn ($i) => $i->subtotal());
        $valid = $order->payments->whereNull('voided_at');
        $paid = (int) $valid->sum('amount');
        $deposit = (int) $valid->where('is_deposit', true)->sum('amount');
        $balance = $total - $paid;

        return [
            'lines' => $lines,
            'total' => $total,
            'paid' => $paid,
            'deposit' => $deposit,
            'balance' => $balance,
            'status' => match (true) {
                $total > 0 && $balance <= 0 => 'lunas',
                $paid > 0 => 'dp',
                default => 'belum_bayar',
            },
        ];
    }
}
