<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of an order's history. Lines are only ever added.
 *
 * @property int $id
 * @property int $order_id
 * @property OrderStatus $status
 * @property int|null $user_id
 * @property string $user_name
 * @property string|null $reason
 * @property CarbonImmutable $created_at
 */
#[Fillable(['status', 'user_id', 'user_name', 'reason'])]
class OrderStatusChange extends Model
{
    public const null UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => OrderStatus::class];
    }
}
