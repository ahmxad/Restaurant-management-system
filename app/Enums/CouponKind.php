<?php

namespace App\Enums;

enum CouponKind: string
{
    case Percent = 'percent';
    case Fixed = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::Percent => 'Percentage of the food',
            self::Fixed => 'Fixed amount',
        };
    }
}
