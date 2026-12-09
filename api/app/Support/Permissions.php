<?php

namespace App\Support;

use App\Contracts\OwnedByUser;
use App\Enums\Role;
use App\Models\User;

/**
 * Matriks izin: sumber tunggal kebenaran. Dipakai Gate (penegakan di server),
 * dokumen docs/peran.md (dibangkitkan), dan tes (satu tes per sel).
 *
 * Sel: A = diizinkan, O = hanya milik sendiri, D = ditolak.
 */
final class Permissions
{
    public const ALLOW = 'A';

    public const OWN = 'O';

    public const DENY = 'D';

    /**
     * Urutan peran per baris: Pemilik, Kasir/admin, Montir, Gudang, Pelanggan.
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}>
     */
    public const MATRIX = [
        // aksi                    => [label, owner, cashier, mechanic, warehouse, customer]
        'customer.view' => ['Melihat data pelanggan', 'A', 'A', 'D', 'D', 'O'],
        'customer.manage' => ['Menambah/mengubah pelanggan', 'A', 'A', 'D', 'D', 'D'],
        'vehicle.view' => ['Melihat kendaraan', 'A', 'A', 'D', 'D', 'O'],
        'vehicle.manage' => ['Menambah/mengubah kendaraan', 'A', 'A', 'D', 'D', 'D'],
        'workorder.view' => ['Melihat order kerja', 'A', 'A', 'O', 'D', 'O'],
        'workorder.create' => ['Membuat order kerja', 'A', 'A', 'D', 'D', 'D'],
        'workorder.assign' => ['Menugaskan montir', 'A', 'A', 'D', 'D', 'D'],
        'workorder.update_status' => ['Mengubah status order', 'A', 'A', 'O', 'D', 'D'],
        'workorder.cancel' => ['Membatalkan order (sensitif)', 'A', 'D', 'D', 'D', 'D'],
        'estimate.manage' => ['Membuat dan mengirim estimasi biaya', 'A', 'A', 'D', 'D', 'D'],
        'inspection.view' => ['Melihat inspeksi kendaraan', 'A', 'A', 'O', 'D', 'O'],
        'inspection.manage' => ['Mengisi dan menandatangani inspeksi', 'A', 'A', 'O', 'D', 'D'],
        'message.view' => ['Melihat riwayat pesan pelanggan', 'A', 'A', 'D', 'D', 'D'],
        'message.send' => ['Mengirim pesan ke pelanggan', 'A', 'A', 'D', 'D', 'D'],
        'email.view' => ['Membaca kotak email sandbox', 'A', 'D', 'D', 'D', 'D'],
        'warranty.claim' => ['Mencatat klaim garansi', 'A', 'A', 'D', 'D', 'D'],
        'workorder.delete' => ['Menghapus order (sensitif)', 'A', 'D', 'D', 'D', 'D'],
        'orderitem.manage' => ['Mencatat jasa/suku cadang pada order', 'A', 'A', 'O', 'D', 'D'],
        'catalog.view' => ['Melihat daftar jasa dan suku cadang', 'A', 'A', 'A', 'A', 'D'],
        'catalog.manage' => ['Mengelola daftar jasa/suku cadang', 'A', 'D', 'D', 'A', 'D'],
        'catalog.price' => ['Mengubah harga (sensitif)', 'A', 'D', 'D', 'D', 'D'],
        'stock.manage' => ['Mengubah stok dan pembelian', 'A', 'D', 'D', 'A', 'D'],
        'payment.view' => ['Melihat nota dan pembayaran', 'A', 'A', 'D', 'D', 'O'],
        'payment.create' => ['Mencatat pembayaran', 'A', 'A', 'D', 'D', 'D'],
        'payment.void' => ['Membatalkan pembayaran (sensitif)', 'A', 'D', 'D', 'D', 'D'],
        'reminder.view' => ['Melihat pengingat servis', 'A', 'A', 'D', 'D', 'O'],
        'reminder.manage' => ['Mengelola pengingat servis', 'A', 'A', 'D', 'D', 'D'],
        'report.view' => ['Melihat laporan', 'A', 'D', 'D', 'D', 'D'],
        'user.manage' => ['Mengelola pengguna dan peran (sensitif)', 'A', 'D', 'D', 'D', 'D'],
        'audit.view' => ['Melihat log audit', 'A', 'D', 'D', 'D', 'D'],
        'settings.manage' => ['Mengubah pengaturan', 'A', 'D', 'D', 'D', 'D'],
    ];

    /** @return list<string> */
    public static function abilities(): array
    {
        return array_keys(self::MATRIX);
    }

    public static function cell(string $ability, Role $role): string
    {
        $row = self::MATRIX[$ability] ?? null;
        if ($row === null) {
            return self::DENY; // aksi tak dikenal ditolak
        }

        return $row[1 + array_search($role, Role::cases(), true)];
    }

    /**
     * Keputusan izin. Tanpa sumber daya, sel "O" diizinkan (daftar harus difilter ke milik sendiri
     * dengan {@see self::mustScopeToOwn}); dengan sumber daya, harus milik pengguna dan satu organisasi.
     */
    public static function allows(User $user, string $ability, mixed $resource = null): bool
    {
        if ($user->isRevoked()) {
            return false;
        }
        if (is_object($resource) && isset($resource->organization_id) && $resource->organization_id !== $user->organization_id) {
            return false;
        }

        return match (self::cell($ability, $user->role)) {
            self::ALLOW => true,
            self::OWN => $resource === null || ($resource instanceof OwnedByUser && $resource->isOwnedBy($user)),
            default => false,
        };
    }

    public static function mustScopeToOwn(User $user, string $ability): bool
    {
        return self::cell($ability, $user->role) === self::OWN;
    }

    public static function markdownTable(): string
    {
        $legend = ['A' => 'ya', 'O' => 'milik sendiri', 'D' => 'tidak'];
        $head = '| Aksi | `ability` | '.implode(' | ', array_map(fn (Role $r) => $r->label(), Role::cases()))." |\n";
        $head .= '|---|---|'.str_repeat('---|', count(Role::cases()))."\n";
        $rows = '';
        foreach (self::MATRIX as $ability => $row) {
            $cells = array_map(fn (string $c) => $legend[$c], array_slice($row, 1));
            $rows .= "| {$row[0]} | `$ability` | ".implode(' | ', $cells)." |\n";
        }

        return $head.$rows;
    }
}
