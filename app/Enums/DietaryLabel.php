<?php

namespace App\Enums;

enum DietaryLabel: string
{
    case Vegetarian = 'vegetarian';
    case Vegan = 'vegan';

    public function label(): string
    {
        return $this->name;
    }
}
