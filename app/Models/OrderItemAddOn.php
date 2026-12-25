<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $order_item_id
 * @property int|null $add_on_id
 * @property string $group_name
 * @property string $name
 * @property int $price
 */
#[Fillable(['add_on_id', 'group_name', 'name', 'price'])]
class OrderItemAddOn extends Model {}
