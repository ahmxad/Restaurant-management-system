<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $purchase_order_id
 * @property int $ingredient_id
 * @property int $quantity
 * @property int $received Not fillable. Only ManagePurchase changes it.
 * @property int $cost_per_thousand
 * @property-read Ingredient $ingredient
 */
#[Fillable(['ingredient_id', 'quantity', 'cost_per_thousand'])]
class PurchaseOrderLine extends Model
{
    /**
     * @return BelongsTo<Ingredient, $this>
     */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function missing(): int
    {
        return $this->quantity - $this->received;
    }
}
