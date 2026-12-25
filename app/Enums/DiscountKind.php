<?php

namespace App\Enums;

enum DiscountKind: string
{
    case Staff = 'staff';
    case Coupon = 'coupon';
    case Loyalty = 'loyalty';

    public function label(): string
    {
        return match ($this) {
            self::Staff => 'Given by staff',
            self::Coupon => 'Coupon',
            self::Loyalty => 'Loyalty points',
        };
    }
}
