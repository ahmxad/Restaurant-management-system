<?php

namespace App\Enums;

enum PaymentKind: string
{
    case Payment = 'payment';
    case Refund = 'refund';
    case Correction = 'correction';

    public function label(): string
    {
        return $this->name;
    }
}
