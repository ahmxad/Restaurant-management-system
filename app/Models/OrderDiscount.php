<?php

namespace App\Models;

use App\Enums\DiscountKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One reason why an order costs less. The order keeps the sum.
 *
 * @property int $id
 * @property int $order_id
 * @property DiscountKind $kind
 * @property string $label
 * @property int $amount
 * @property int|null $user_id
 * @property string|null $user_name
 */
#[Fillable(['kind', 'label', 'amount', 'user_id', 'user_name'])]
class OrderDiscount extends Model
{
    /**
     * Name the discount for the guest. A reason written by staff is for staff.
     */
    public function publicLabel(): string
    {
        return 'Discount';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => DiscountKind::class];
    }
}
