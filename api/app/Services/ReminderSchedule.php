<?php

namespace App\Services;

use App\Models\Reminder;

/**
 * Kapan pengingat dianggap jatuh tempo: tanggal tinggal ≤ 7 hari lagi, atau kilometer kendaraan
 * sudah dalam jarak ≤ 500 km dari target. Mana pun yang lebih dulu.
 */
class ReminderSchedule
{
    public const DAYS_AHEAD = 7;

    public const KM_AHEAD = 500;

    public static function isDue(Reminder $r): bool
    {
        if ($r->done_at !== null) {
            return false;
        }
        $byDate = $r->due_date !== null && $r->due_date->lte(today()->addDays(self::DAYS_AHEAD));
        $byKm = $r->due_odometer_km !== null && $r->vehicle->last_odometer_km >= $r->due_odometer_km - self::KM_AHEAD;

        return $byDate || $byKm;
    }
}
