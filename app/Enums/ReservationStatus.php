<?php

namespace App\Enums;

/**
 * The life of a reservation. These are the only transition rules; ChangeReservationStatus applies them.
 */
enum ReservationStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Arrived = 'arrived';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    /**
     * @return list<self>
     */
    public function next(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::Rejected, self::Cancelled],
            self::Confirmed => [self::Arrived, self::Cancelled],
            self::Arrived => [self::Completed],
            self::Completed, self::Rejected, self::Cancelled => [],
        };
    }

    /**
     * Get the statuses that keep a table. The database constraint uses the same list.
     *
     * @return list<self>
     */
    public static function holding(): array
    {
        return [self::Pending, self::Confirmed, self::Arrived];
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for an answer',
            default => $this->name,
        };
    }

    /**
     * Get the words on the button that leads to this status.
     */
    public function action(): string
    {
        return match ($this) {
            self::Pending => 'Reopen',
            self::Confirmed => 'Confirm',
            self::Arrived => 'Guests are here',
            self::Completed => 'Guests left',
            self::Rejected => 'Reject',
            self::Cancelled => 'Cancel',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Confirmed => 'green',
            self::Arrived => 'blue',
            self::Completed => 'zinc',
            self::Rejected, self::Cancelled => 'red',
        };
    }
}
