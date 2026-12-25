<?php

namespace App\Enums;

enum DiscountKind: string
{
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Staff => 'Given by staff',
        };
    }
}
