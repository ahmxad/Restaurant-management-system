<?php

namespace App\Enums;

/**
 * Where an order came from.
 */
enum OrderChannel: string
{
    case Website = 'website';
    case Counter = 'counter';
    case Phone = 'phone';

    public function label(): string
    {
        return $this->name;
    }
}
