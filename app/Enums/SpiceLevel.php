<?php

namespace App\Enums;

enum SpiceLevel: int
{
    case Mild = 1;
    case Medium = 2;
    case Hot = 3;

    public function label(): string
    {
        return $this->name;
    }
}
