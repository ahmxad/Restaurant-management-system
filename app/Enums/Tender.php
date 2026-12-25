<?php

namespace App\Enums;

/**
 * How money changed hands. Card means the shop's own card machine; no card details ever reach this application.
 */
enum Tender: string
{
    case Cash = 'cash';
    case Card = 'card';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Card => 'Card machine',
        };
    }
}
