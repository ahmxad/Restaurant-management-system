<?php

namespace App\Models;

use App\Enums\CouponKind;
use App\Enums\OrderStatus;
use App\Services\OpeningSchedule;
use Carbon\CarbonImmutable;
use Database\Factories\CouponFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $code
 * @property CouponKind $kind
 * @property int $value A percentage, or an amount in the smallest currency unit
 * @property int|null $maximum_discount
 * @property int $minimum_order
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $ends_on The last day it works
 * @property int|null $total_limit
 * @property int|null $customer_limit
 * @property bool $is_active
 */
#[Fillable(['code', 'kind', 'value', 'maximum_discount', 'minimum_order', 'starts_on', 'ends_on', 'total_limit', 'customer_limit', 'is_active'])]
class Coupon extends Model
{
    /** @use HasFactory<CouponFactory> */
    use HasFactory;

    public const string UNKNOWN = 'This code does not work.';

    /** Mirrors the database defaults. */
    protected $attributes = ['minimum_order' => 0, 'is_active' => true];

    public static function normalize(string $code): string
    {
        return Str::upper(trim($code));
    }

    /**
     * The orders that used it. A cancelled order gives its use back.
     *
     * @return HasMany<OrderDiscount, $this>
     */
    public function uses(): HasMany
    {
        return $this->hasMany(OrderDiscount::class)->whereHas('order', fn ($order) => $order->where('status', '!=', OrderStatus::Cancelled));
    }

    public function amountFor(int $subtotal): int
    {
        $amount = $this->kind === CouponKind::Percent ? intdiv($subtotal * $this->value, 100) : $this->value;

        return min($amount, $this->maximum_discount ?? $amount, $subtotal);
    }

    /**
     * Say why the coupon cannot be used, or nothing when it can. To be sure under load, call it with the row locked.
     */
    public function problem(int $subtotal, ?Customer $customer = null): ?string
    {
        $settings = app(RestaurantSettings::class);
        $today = app(OpeningSchedule::class)->now()->toDateString();

        return match (true) {
            ! $this->is_active, $this->starts_on?->toDateString() > $today => self::UNKNOWN,
            $this->ends_on !== null && $this->ends_on->toDateString() < $today => 'This code has expired.',
            $subtotal < $this->minimum_order => "This code works from {$settings->formatMoney($this->minimum_order)} of food.",
            $this->total_limit !== null && $this->uses()->count() >= $this->total_limit => 'This code has been used up.',
            $this->customer_limit !== null && $customer !== null && $this->usesBy($customer) >= $this->customer_limit => 'This phone number has already used the code.',
            default => null,
        };
    }

    private function usesBy(Customer $customer): int
    {
        return $this->uses()->whereHas('order', fn ($order) => $order->where('customer_id', $customer->id))->count();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => CouponKind::class, 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'is_active' => 'boolean'];
    }
}
