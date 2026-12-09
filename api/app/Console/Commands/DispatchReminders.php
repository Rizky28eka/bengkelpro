<?php

namespace App\Console\Commands;

use App\Jobs\SendReminder;
use App\Models\Reminder;
use App\Services\ReminderSchedule;
use Illuminate\Console\Command;

class DispatchReminders extends Command
{
    protected $signature = 'reminders:dispatch';

    protected $description = 'Mengantrekan pengiriman pengingat servis yang jatuh tempo';

    public function handle(): int
    {
        $today = today()->toDateString();
        $count = 0;
        Reminder::with('vehicle')->where('status', Reminder::PENDING)->whereNull('done_at')->eachById(function (Reminder $r) use ($today, &$count) {
            if (! ReminderSchedule::isDue($r)) {
                return;
            }
            // klaim atomik: dua penjadwal yang berjalan bersamaan tidak mengantrekan dua kali
            $claimed = Reminder::whereKey($r->id)
                ->where(fn ($q) => $q->whereNull('dispatched_on')->orWhereDate('dispatched_on', '<', $today))
                ->update(['dispatched_on' => $today]);
            if ($claimed === 1) {
                SendReminder::dispatch($r->id, $today, true);
                $count++;
            }
        });
        $this->info("$count pengingat diantrekan.");

        return self::SUCCESS;
    }
}
