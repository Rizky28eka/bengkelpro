<?php

namespace App\Enums;

enum Role: string
{
    case Owner = 'owner';
    case Cashier = 'cashier';
    case Mechanic = 'mechanic';
    case Warehouse = 'warehouse';
    case Customer = 'customer';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Pemilik',
            self::Cashier => 'Kasir/admin',
            self::Mechanic => 'Montir',
            self::Warehouse => 'Gudang',
            self::Customer => 'Pelanggan',
        };
    }

    /** Peran yang memakai aplikasi mobile. */
    public function usesMobile(): bool
    {
        return in_array($this, [self::Mechanic, self::Customer, self::Owner, self::Cashier], true);
    }
}
