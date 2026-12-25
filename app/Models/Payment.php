<?php

namespace App\Models;

use App\Enums\PaymentKind;
use App\Enums\Tender;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money received for an order, or given back. Rows are only ever added.
 *
 * @property int $id
 * @property int $order_id
 * @property PaymentKind $kind
 * @property Tender $tender
 * @property int $amount
 * @property int|null $received
 * @property string|null $reason
 * @property int|null $user_id
 * @property string $user_name
 * @property int|null $cash_session_id
 * @property CarbonImmutable $created_at
 * @property-read Order $order
 */
#[Fillable(['order_id', 'kind', 'tender', 'amount', 'received', 'reason', 'user_id', 'user_name', 'cash_session_id'])]
class Payment extends Model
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
     * Get the amount as it changes the money of the restaurant: only a payment adds to it.
     */
    public function signedAmount(): int
    {
        return $this->kind === PaymentKind::Payment ? $this->amount : -$this->amount;
    }

    /**
     * The same rule for sums in the database.
     *
     * @return literal-string
     */
    public static function signedSql(): string
    {
        return "CASE WHEN payments.kind = 'payment' THEN payments.amount ELSE -payments.amount END";
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => PaymentKind::class, 'tender' => Tender::class];
    }
}
