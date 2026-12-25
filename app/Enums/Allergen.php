<?php

namespace App\Enums;

enum Allergen: string
{
    case Dairy = 'dairy';
    case Egg = 'egg';
    case Gluten = 'gluten';
    case Mustard = 'mustard';
    case Nuts = 'nuts';
    case Sesame = 'sesame';

    public function label(): string
    {
        return $this->name;
    }
}
