<?php

namespace App\Enums;

enum WorkOrderStatus: string
{
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Done = 'done';
    case PickedUp = 'picked_up';
    case Cancelled = 'cancelled';

    /** Urutan maju yang sah: menunggu → dikerjakan → selesai → diambil. */
    public function next(): ?self
    {
        return match ($this) {
            self::Pending => self::InProgress,
            self::InProgress => self::Done,
            self::Done => self::PickedUp,
            self::PickedUp, self::Cancelled => null,
        };
    }

    public function canMoveTo(self $to): bool
    {
        if ($to === self::Cancelled) {
            return in_array($this, [self::Pending, self::InProgress], true);
        }

        return $this->next() === $to;
    }
}
