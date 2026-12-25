<?php

namespace App\Enums;

/**
 * The life of a purchase order. Receiving goods decides between partly received and received.
 */
enum PurchaseStatus: string
{
    case Draft = 'draft';
    case Ordered = 'ordered';
    case PartlyReceived = 'partly_received';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function canReceive(): bool
    {
        return in_array($this, [self::Ordered, self::PartlyReceived], true);
    }

    /**
     * What has arrived stays in stock; cancelling gives up the rest.
     */
    public function canCancel(): bool
    {
        return ! in_array($this, [self::Received, self::Cancelled], true);
    }

    public function label(): string
    {
        return $this === self::PartlyReceived ? 'Partly received' : $this->name;
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'zinc',
            self::Ordered => 'amber',
            self::PartlyReceived => 'blue',
            self::Received => 'green',
            self::Cancelled => 'red',
        };
    }
}
