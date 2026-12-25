<?php

namespace App\Enums;

use Illuminate\Support\Str;

enum Role: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Kitchen = 'kitchen';
    case Cashier = 'cashier';
    case FrontDesk = 'front_desk';
    case Delivery = 'delivery';
    case Inventory = 'inventory';

    public function label(): string
    {
        return Str::ucfirst(Str::lower(Str::headline($this->name)));
    }
}
