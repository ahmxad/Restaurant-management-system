<?php

namespace App\Models;

use Database\Factories\AddOnGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property int $min_selections
 * @property int|null $max_selections
 * @property-read Collection<int, AddOn> $addOns
 */
#[Fillable(['name', 'min_selections', 'max_selections'])]
class AddOnGroup extends Model
{
    /** @use HasFactory<AddOnGroupFactory> */
    use HasFactory;

    /**
     * @return HasMany<AddOn, $this>
     */
    public function addOns(): HasMany
    {
        return $this->hasMany(AddOn::class)->orderBy('position')->orderBy('name');
    }

    /**
     * @return BelongsToMany<MenuItem, $this>
     */
    public function items(): BelongsToMany
    {
        return $this->belongsToMany(MenuItem::class);
    }

    /**
     * Whether guests must pick exactly one, which a form shows as radio buttons.
     */
    public function isSingleChoice(): bool
    {
        return $this->min_selections === 1 && $this->max_selections === 1;
    }

    /**
     * Describe the selection rule for guests.
     */
    public function rule(): string
    {
        [$min, $max] = [$this->min_selections, $this->max_selections];

        return match (true) {
            $min > 0 && $min === $max => "Choose {$min}",
            $min > 0 && $max !== null => "Choose {$min} to {$max}",
            $min > 0 => "Choose at least {$min}",
            $max !== null => "Optional, up to {$max}",
            default => 'Optional',
        };
    }
}
