<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Cash that entered or left the till without an order. Rows are only ever added.
 *
 * @property int $id
 * @property int $cash_session_id
 * @property int $amount Negative when cash leaves
 * @property string $reason
 * @property string $user_name
 * @property CarbonImmutable $created_at
 */
#[Fillable(['amount', 'reason', 'user_id', 'user_name'])]
class CashMovement extends Model
{
    public const null UPDATED_AT = null;
}
