<?php

namespace App\Models;

use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\Tender;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A placed order. Names and prices are copies from the moment it was placed.
 *
 * @property int $id
 * @property string $token_hash
 * @property OrderStatus $status Not fillable. Only ChangeOrderStatus changes it.
 * @property OrderType $type
 * @property PaymentMethod $payment_method
 * @property string $customer_name
 * @property string|null $customer_phone Only a guest at the counter may leave it out
 * @property int|null $customer_id
 * @property OrderChannel $channel
 * @property int|null $placed_by_id Staff who entered the order
 * @property string|null $placed_by_name
 * @property int|null $delivery_zone_id
 * @property string|null $delivery_zone_name
 * @property string|null $delivery_address
 * @property int|null $rider_id Not fillable. Only AssignRider sets it.
 * @property string|null $rider_name
 * @property int|null $dining_table_id
 * @property string|null $dining_table_name
 * @property CarbonImmutable|null $scheduled_for
 * @property string|null $note
 * @property int $subtotal
 * @property int $delivery_fee
 * @property int $discount The sum of the discounts
 * @property int $total
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, OrderItem> $items
 * @property-read Collection<int, OrderStatusChange> $statusChanges
 * @property-read Collection<int, OrderDiscount> $discounts
 * @property-read Collection<int, Payment> $payments
 */
#[Fillable([
    'token_hash', 'type', 'payment_method', 'customer_name', 'customer_phone',
    'delivery_zone_id', 'delivery_zone_name', 'delivery_address', 'dining_table_id', 'dining_table_name',
    'scheduled_for', 'note', 'subtotal', 'delivery_fee', 'discount', 'total',
    'channel', 'placed_by_id', 'placed_by_name', 'customer_id',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    private const int NUMBER_OFFSET = 1000;

    /** Mirrors the database defaults for a new order. */
    protected $attributes = ['status' => OrderStatus::Placed->value, 'channel' => OrderChannel::Website->value, 'delivery_fee' => 0, 'discount' => 0];

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<OrderStatusChange, $this>
     */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(OrderStatusChange::class)->orderBy('id');
    }

    /**
     * @return HasMany<OrderDiscount, $this>
     */
    public function discounts(): HasMany
    {
        return $this->hasMany(OrderDiscount::class)->orderBy('id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    /**
     * Get the money kept for this order: payments less corrections and refunds.
     */
    public function paid(?Tender $tender = null): int
    {
        return (int) $this->loadMissing('payments')->payments
            ->filter(fn (Payment $payment) => $tender === null || $payment->tender === $tender)
            ->sum(fn (Payment $payment) => $payment->signedAmount());
    }

    /**
     * Get the money that was given back to the guest.
     */
    public function refunded(): int
    {
        return (int) $this->loadMissing('payments')->payments->where('kind', PaymentKind::Refund)->sum('amount');
    }

    /**
     * Get what the guest still has to pay. A refund does not make them owe it again, and a cancelled order is owed nothing.
     */
    public function due(): int
    {
        return $this->status === OrderStatus::Cancelled ? 0 : max(0, $this->total - $this->paid() - $this->refunded());
    }

    /**
     * Tokens are stored only as hashes, so a copy of the database opens nobody's tracking page.
     */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withToken(Builder $query, string $token): void
    {
        $query->where('token_hash', self::hashToken($token));
    }

    /**
     * Limit to orders with this number, name or part of a phone number.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $terms): void
    {
        $terms = trim($terms);

        if ($terms === '') {
            return;
        }

        if (preg_match('/^[\d\s#+()-]+$/', $terms) !== 1) {
            $query->whereLike('customer_name', '%'.addcslashes($terms, '\\%_').'%');

            return;
        }

        $digits = preg_replace('/\D/', '', $terms);

        $query->where(fn (Builder $match) => $match
            ->where('id', (int) $digits - self::NUMBER_OFFSET)
            ->orWhereRaw("regexp_replace(customer_phone, '\D', '', 'g') LIKE ?", ["%{$digits}%"]));
    }

    /**
     * Get the last digits of the phone number, enough for guests to recognise their own.
     */
    public function phoneEnding(): string
    {
        return substr((string) preg_replace('/\D/', '', (string) $this->customer_phone), -3);
    }

    /**
     * Get the short number guests and staff say aloud. It is not a secret, so it must never grant access.
     */
    public function number(): string
    {
        return (string) (self::NUMBER_OFFSET + $this->id);
    }

    /**
     * Say how long the guest has waited, or how far the chosen time is, such as "In 1h 20m".
     */
    public function timer(): string
    {
        $span = ($this->scheduled_for ?? $this->created_at)->diffForHumans([
            'syntax' => CarbonInterface::DIFF_ABSOLUTE,
            'short' => true,
            'parts' => 2,
            'minimumUnit' => 'minute',
        ]);

        return match (true) {
            $this->scheduled_for === null => "Waiting {$span}",
            $this->isLate() => "{$span} late",
            default => "In {$span}",
        };
    }

    /**
     * Only an order with a chosen time can be late. The others were promised no time.
     */
    public function isLate(): bool
    {
        return $this->scheduled_for?->isPast() ?? false;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'channel' => OrderChannel::class,
            'type' => OrderType::class,
            'payment_method' => PaymentMethod::class,
            'scheduled_for' => 'immutable_datetime',
        ];
    }
}
