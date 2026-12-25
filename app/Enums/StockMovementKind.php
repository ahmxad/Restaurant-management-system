<?php

namespace App\Enums;

enum StockMovementKind: string
{
    case Received = 'received';
    case Used = 'used';
    case Returned = 'returned';
    case Wasted = 'wasted';
    case Counted = 'counted';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Received',
            self::Used => 'Used for an order',
            self::Returned => 'Back from a cancelled order',
            self::Wasted => 'Wasted',
            self::Counted => 'Corrected by a count',
        };
    }
}
