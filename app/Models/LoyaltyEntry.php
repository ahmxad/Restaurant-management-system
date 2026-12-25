<?php

namespace App\Models;

use App\Enums\LoyaltyEntryKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the points ledger. Only ManageLoyalty writes it.
 *
 * @property int $id
 * @property int $customer_id
 * @property int|null $order_id
 * @property LoyaltyEntryKind $kind
 * @property int $points Negative when points leave
 * @property int $remaining What is left of points that came in
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable $created_at
 * @property-read Order|null $order
 */
#[Fillable(['order_id', 'kind', 'points', 'remaining', 'expires_at'])]
class LoyaltyEntry extends Model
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
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function usable(Builder $query): void
    {
        $query->where('remaining', '>', 0)
            ->where(fn (Builder $open) => $open->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => LoyaltyEntryKind::class, 'expires_at' => 'immutable_datetime'];
    }
}
