<?php

namespace App\Models;

use App\Enums\IngredientUnit;
use Database\Factories\IngredientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property IngredientUnit $unit
 * @property int $stock Not fillable. Only MoveStock changes it, together with the ledger.
 * @property int $low_stock_level
 * @property int $cost_per_thousand Not fillable. The average cost of what was received.
 * @property-read object{quantity: int} $pivot Only when loaded as part of a recipe
 */
#[Fillable(['name', 'unit', 'low_stock_level'])]
class Ingredient extends Model
{
    /** @use HasFactory<IngredientFactory> */
    use HasFactory;

    /** Mirrors the database defaults. */
    protected $attributes = ['stock' => 0, 'cost_per_thousand' => 0, 'low_stock_level' => 0];

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * The sizes that use it. Together these rows are the recipes.
     *
     * @return BelongsToMany<MenuItemVariant, $this>
     */
    public function variants(): BelongsToMany
    {
        return $this->belongsToMany(MenuItemVariant::class)->withPivot('quantity');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function low(Builder $query): void
    {
        $query->whereColumn('stock', '<=', 'low_stock_level');
    }

    public function isLow(): bool
    {
        return $this->stock <= $this->low_stock_level;
    }

    /**
     * Get what a quantity costs, rounded to the smallest currency unit.
     */
    public function costOf(int $quantity): int
    {
        return self::cost($quantity, $this->cost_per_thousand);
    }

    public static function cost(int $quantity, int $costPerThousand): int
    {
        return intdiv($quantity * $costPerThousand + 500, 1000);
    }

    /**
     * Get the average cost of the amount prices are quoted for, such as one kilogram.
     */
    public function unitCost(): int
    {
        return $this->costOf($this->unit->priceBasis());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['unit' => IngredientUnit::class];
    }
}
