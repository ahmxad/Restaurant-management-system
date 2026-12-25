<?php

namespace App\Enums;

enum ItemAvailability
{
    case Available;
    case SoldOut;
    case OutsideSchedule;

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Available',
            self::SoldOut => 'Sold out',
            self::OutsideSchedule => 'Not served right now',
        };
    }
}
