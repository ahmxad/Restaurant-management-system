<?php

namespace App\Models;

use App\Enums\StockMovementKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the stock ledger. Lines are only ever added, and only by MoveStock.
 *
 * @property int $id
 * @property int $ingredient_id
 * @property StockMovementKind $kind
 * @property int $quantity Negative when stock leaves
 * @property int $balance Stock after this movement
 * @property int $cost_per_thousand
 * @property int|null $order_id
 * @property int|null $purchase_order_id
 * @property string|null $note
 * @property string $user_name
 * @property CarbonImmutable $created_at
 * @property-read Order|null $order
 */
#[Fillable(['kind', 'quantity', 'balance', 'cost_per_thousand', 'order_id', 'purchase_order_id', 'note', 'user_id', 'user_name'])]
class StockMovement extends Model
{
    public const null UPDATED_AT = null;

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => StockMovementKind::class];
    }
}
