<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $order_id
 * @property int|null $menu_item_id
 * @property int|null $menu_item_variant_id
 * @property string $name
 * @property string $variant_name
 * @property int $unit_price
 * @property int $quantity
 * @property int $total
 * @property-read Collection<int, OrderItemAddOn> $addOns
 */
#[Fillable(['menu_item_id', 'menu_item_variant_id', 'name', 'variant_name', 'unit_price', 'quantity', 'total'])]
class OrderItem extends Model
{
    /**
     * @return HasMany<OrderItemAddOn, $this>
     */
    public function addOns(): HasMany
    {
        return $this->hasMany(OrderItemAddOn::class)->orderBy('id');
    }
}
