<?php

namespace App\Models;

use App\Enums\DiscountKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One reason why an order costs less. The order keeps the sum.
 *
 * @property int $id
 * @property int $order_id
 * @property DiscountKind $kind
 * @property string $label
 * @property int $amount
 * @property int|null $coupon_id
 * @property int|null $user_id
 * @property string|null $user_name
 */
#[Fillable(['kind', 'label', 'amount', 'coupon_id', 'user_id', 'user_name'])]
class OrderDiscount extends Model
{
    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Name the discount for the guest. A reason written by staff is for staff.
     */
    public function publicLabel(): string
    {
        return match ($this->kind) {
            DiscountKind::Staff => 'Discount',
            DiscountKind::Coupon => "Coupon {$this->label}",
            DiscountKind::Loyalty => 'Loyalty points',
        };
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => DiscountKind::class];
    }
}
