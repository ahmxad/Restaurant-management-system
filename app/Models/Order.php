<?php

namespace App\Models;

use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A placed order. Names and prices are copies from the moment it was placed.
 *
 * @property int $id
 * @property string $idempotency_key
 * @property OrderType $type
 * @property PaymentMethod $payment_method
 * @property string $customer_name
 * @property string $customer_phone
 * @property int|null $delivery_zone_id
 * @property string|null $delivery_zone_name
 * @property string|null $delivery_address
 * @property int|null $dining_table_id
 * @property string|null $dining_table_name
 * @property CarbonImmutable|null $scheduled_for
 * @property string|null $note
 * @property int $subtotal
 * @property int $delivery_fee
 * @property int $total
 * @property CarbonImmutable|null $created_at
 * @property-read Collection<int, OrderItem> $items
 */
#[Fillable([
    'idempotency_key', 'type', 'payment_method', 'customer_name', 'customer_phone',
    'delivery_zone_id', 'delivery_zone_name', 'delivery_address', 'dining_table_id', 'dining_table_name',
    'scheduled_for', 'note', 'subtotal', 'delivery_fee', 'total',
])]
class Order extends Model
{
    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /**
     * Get the short number guests and staff say aloud. It is not a secret, so it must never grant access.
     */
    public function number(): string
    {
        return (string) (1000 + $this->id);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => OrderType::class,
            'payment_method' => PaymentMethod::class,
            'scheduled_for' => 'immutable_datetime',
        ];
    }
}
