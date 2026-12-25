<?php

namespace App\Actions;

use App\Enums\DiscountKind;
use App\Enums\OrderChannel;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Events\OrdersChanged;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\RestaurantSettings;
use App\Models\User;
use App\Services\OpeningSchedule;
use App\Services\OrderLine;
use App\Services\OrderPricing;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a cart into one order. Every rule is checked again here, because the menu may have changed since the page loaded.
 */
class PlaceOrder
{
    public function __construct(
        private readonly OrderPricing $pricing,
        private readonly OpeningSchedule $schedule,
        private readonly RestaurantSettings $settings,
        private readonly ManageLoyalty $loyalty,
    ) {}

    /**
     * @param  string  $key  The cart's key. Submitting it again returns the first order.
     * @param  array{type: OrderType, customer_name: string, customer_phone: string|null, delivery_zone_id: int|null, delivery_address: string|null, dining_table_id: int|null, slot: int|null, note: string|null, channel?: OrderChannel, coupon?: string|null, discount?: int, discount_reason?: string|null, points?: int}  $details
     * @param  array<array-key, array{variant_id: int, add_on_ids: list<int>, quantity: int}>  $selections
     * @param  int  $shownTotal  The total the guest agreed to
     * @param  User|null  $staff  Who enters the order at the counter or by phone. Only staff can give a discount or use a guest's points.
     *
     * @throws ValidationException
     */
    public function handle(string $key, array $details, array $selections, int $shownTotal, ?User $staff = null): Order
    {
        $placed = Order::query()->withToken($key)->first();

        if ($placed !== null) {
            return $placed;
        }

        $type = $details['type'];
        $time = $this->time($type, $details['slot'], $staff !== null);
        $lines = $this->lines($selections, $time ?? $this->schedule->now());
        $subtotal = (int) $lines->sum(fn (OrderLine $line) => $line->total());
        $zone = $type === OrderType::Delivery ? $this->zone($details['delivery_zone_id'], $subtotal) : null;
        $table = $type === OrderType::DineIn ? $this->table($details['dining_table_id']) : null;

        $attributes = [
            'token_hash' => Order::hashToken($key),
            'type' => $type,
            'channel' => $staff === null ? OrderChannel::Website : ($details['channel'] ?? OrderChannel::Counter),
            'placed_by_id' => $staff?->id,
            'placed_by_name' => $staff?->name,
            'payment_method' => PaymentMethod::for($type),
            'customer_name' => $details['customer_name'],
            'customer_phone' => $details['customer_phone'],
            'delivery_zone_id' => $zone?->id,
            'delivery_zone_name' => $zone?->name,
            'delivery_address' => $zone === null ? null : $details['delivery_address'],
            'dining_table_id' => $table?->id,
            'dining_table_name' => $table?->name,
            // Eloquent writes the clock time as it is, so it must be UTC first.
            'scheduled_for' => $time?->utc(),
            'note' => $details['note'],
            'subtotal' => $subtotal,
            'delivery_fee' => $zone->fee ?? 0,
        ];

        try {
            return DB::transaction(function () use ($attributes, $lines, $details, $shownTotal, $staff): Order {
                $customer = $this->customer($attributes['customer_name'], $attributes['customer_phone']);
                $attributes['customer_id'] = $customer?->id;
                $discounts = $this->discounts($details, $attributes['subtotal'], $customer, $staff);
                $attributes['discount'] = array_sum(array_column($discounts, 'amount'));
                $attributes['total'] = $attributes['subtotal'] + $attributes['delivery_fee'] - $attributes['discount'];

                if ($attributes['total'] !== $shownTotal) {
                    $this->refuse('cart', "A price changed while you were ordering. The total is now {$this->settings->formatMoney($attributes['total'])}. Check your order and place it again.");
                }

                $order = $this->store($attributes, $lines);
                $order->discounts()->createMany($discounts);

                if (($details['points'] ?? 0) > 0) {
                    $this->loyalty->spend($order, $details['points']);
                }

                return $order;
            });
        } catch (UniqueConstraintViolationException) {
            // The same cart was submitted twice at once, and the other request won.
            return Order::query()->withToken($key)->firstOrFail();
        }
    }

    /**
     * Find or remember the guest. The name stays as it was first given, because anyone can type any number.
     */
    private function customer(string $name, ?string $phone): ?Customer
    {
        return $phone === null ? null : Customer::query()->createOrFirst(['phone_key' => Customer::phoneKey($phone)], ['name' => $name, 'phone' => $phone]);
    }

    /**
     * Work out every discount: the coupon first, then what staff give, then points. Together they never exceed the food.
     *
     * @param  array<string, mixed>  $details
     * @return list<array{kind: DiscountKind, label: string, amount: int, coupon_id: int|null, user_id: int|null, user_name: string|null}>
     */
    private function discounts(array $details, int $subtotal, ?Customer $customer, ?User $staff): array
    {
        $discounts = [];
        $left = $subtotal;
        $add = function (DiscountKind $kind, string $label, int $amount, ?int $couponId = null) use (&$discounts, &$left, $staff): void {
            if ($amount < 1) {
                return;
            }

            $discounts[] = ['kind' => $kind, 'label' => $label, 'amount' => $amount, 'coupon_id' => $couponId, 'user_id' => $staff?->id, 'user_name' => $staff?->name];
            $left -= $amount;
        };

        if (filled($details['coupon'] ?? null)) {
            // Locked until the order is saved, so the last use cannot be taken twice.
            $coupon = Coupon::query()->where('code', Coupon::normalize($details['coupon']))->lockForUpdate()->first();
            $problem = $coupon === null ? Coupon::UNKNOWN : $coupon->problem($subtotal, $customer);

            if ($coupon === null || $problem !== null) {
                $this->refuse('coupon', (string) $problem);
            }

            if ($coupon->customer_limit !== null && $customer === null) {
                $this->refuse('coupon', 'This code needs the phone number of the guest.');
            }

            $add(DiscountKind::Coupon, $coupon->code, $coupon->amountFor($subtotal), $coupon->id);
        }

        $given = $details['discount'] ?? 0;

        if ($given !== 0) {
            if ($staff === null || $staff->cannot('approve-exceptions')) {
                $this->refuse('discount', 'Only a manager or the owner can give a discount.');
            }

            if ($given < 0 || $given > $left) {
                $this->refuse('discount', "The discount cannot be more than the food, {$this->settings->formatMoney($left)}.");
            }

            if (blank($details['discount_reason'] ?? null)) {
                $this->refuse('discount_reason', 'Enter why the guest gets a discount.');
            }

            $add(DiscountKind::Staff, $details['discount_reason'], $given);
        }

        $points = $details['points'] ?? 0;

        if ($points !== 0) {
            $worth = $points * $this->settings->loyalty_point_value;

            if ($staff === null || $customer === null || $worth < 1) {
                $this->refuse('points', 'Points need the phone number of the guest, and only staff can use them.');
            }

            if ($worth > $left) {
                $this->refuse('points', "These points are worth more than the food that is left to pay, {$this->settings->formatMoney($left)}.");
            }

            $add(DiscountKind::Loyalty, "{$points} points", $worth);
        }

        return $discounts;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  Collection<array-key, OrderLine>  $lines
     */
    private function store(array $attributes, Collection $lines): Order
    {
        $order = Order::query()->create($attributes);

        foreach ($lines as $line) {
            $item = $order->items()->create([
                'menu_item_id' => $line->item->id,
                'menu_item_variant_id' => $line->variant->id,
                'name' => $line->item->name,
                'variant_name' => $line->variant->name,
                'unit_price' => $line->variant->price,
                'quantity' => $line->quantity,
                'total' => $line->total(),
            ]);

            foreach ($line->addOns as $addOn) {
                $item->addOns()->create([
                    'add_on_id' => $addOn->id,
                    'group_name' => $line->item->addOnGroups->firstWhere('id', $addOn->add_on_group_id)?->name,
                    'name' => $addOn->name,
                    'price' => $addOn->price,
                ]);
            }
        }

        OrdersChanged::dispatch();

        return $order;
    }

    /**
     * Get the chosen time, or nothing for an order that is wanted now. Staff know whether the kitchen still cooks, so hours do not stop them.
     */
    private function time(OrderType $type, ?int $slot, bool $isStaff): ?CarbonImmutable
    {
        if ($slot !== null && $type !== OrderType::DineIn) {
            return $this->schedule->slots()[$slot]
                ?? $this->refuse('slot', 'This time is no longer available. Choose another one.');
        }

        if (! $isStaff && ! $this->schedule->isOpenAt($this->schedule->now())) {
            $this->refuse('slot', $type === OrderType::DineIn
                ? 'The restaurant is closed, so table orders are not open right now.'
                : 'The restaurant is closed right now. Choose a later time.');
        }

        return null;
    }

    /**
     * @param  array<array-key, array{variant_id: int, add_on_ids: list<int>, quantity: int}>  $selections
     * @return Collection<array-key, OrderLine>
     */
    private function lines(array $selections, CarbonImmutable $servedAt): Collection
    {
        $lines = $this->pricing->lines($selections);

        if ($lines->isEmpty()) {
            $this->refuse('cart', 'Your order is empty.');
        }

        $problems = $lines->map(fn (OrderLine $line) => $line->problem($this->schedule->now(), $servedAt))->filter();

        if ($problems->isNotEmpty()) {
            $this->refuse('cart', $problems->join(' '));
        }

        return $lines;
    }

    private function zone(?int $id, int $subtotal): DeliveryZone
    {
        $zone = DeliveryZone::query()->active()->find($id)
            ?? $this->refuse('delivery_zone_id', 'We do not deliver to this area. Choose another one.');

        if ($subtotal < $zone->minimum_order) {
            $this->refuse('delivery_zone_id', "Delivery to {$zone->name} starts at {$this->settings->formatMoney($zone->minimum_order)} of food. Your order is {$this->settings->formatMoney($subtotal)}.");
        }

        return $zone;
    }

    private function table(?int $id): DiningTable
    {
        return DiningTable::query()->active()->find($id)
            ?? $this->refuse('dining_table_id', 'This table is not available. Choose another one.');
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
