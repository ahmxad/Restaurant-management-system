<?php

namespace App\Enums;

enum LoyaltyEntryKind: string
{
    case Earned = 'earned';
    case Spent = 'spent';
    case Returned = 'returned';
    case Reversed = 'reversed';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Earned => 'Earned',
            self::Spent => 'Used',
            self::Returned => 'Back from a cancelled order',
            self::Reversed => 'Taken back after a refund',
            self::Expired => 'Expired',
        };
    }
}
