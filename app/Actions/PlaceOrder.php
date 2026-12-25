<?php

namespace App\Actions;

use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Events\OrdersChanged;
use App\Models\DeliveryZone;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\RestaurantSettings;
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
    ) {}

    /**
     * @param  string  $key  The cart's key. Submitting it again returns the first order.
     * @param  array{type: OrderType, customer_name: string, customer_phone: string, delivery_zone_id: int|null, delivery_address: string|null, dining_table_id: int|null, slot: int|null, note: string|null}  $details
     * @param  array<array-key, array{variant_id: int, add_on_ids: list<int>, quantity: int}>  $selections
     * @param  int  $shownTotal  The total the guest agreed to
     *
     * @throws ValidationException
     */
    public function handle(string $key, array $details, array $selections, int $shownTotal): Order
    {
        $placed = Order::query()->withToken($key)->first();

        if ($placed !== null) {
            return $placed;
        }

        $type = $details['type'];
        $time = $this->time($type, $details['slot']);
        $lines = $this->lines($selections, $time ?? $this->schedule->now());
        $subtotal = (int) $lines->sum(fn (OrderLine $line) => $line->total());
        $zone = $type === OrderType::Delivery ? $this->zone($details['delivery_zone_id'], $subtotal) : null;
        $table = $type === OrderType::DineIn ? $this->table($details['dining_table_id']) : null;
        $fee = $zone->fee ?? 0;

        if ($subtotal + $fee !== $shownTotal) {
            $this->refuse('cart', "A price changed while you were ordering. The total is now {$this->settings->formatMoney($subtotal + $fee)}. Check your order and place it again.");
        }

        $attributes = [
            'token_hash' => Order::hashToken($key),
            'type' => $type,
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
            'delivery_fee' => $fee,
            'total' => $subtotal + $fee,
        ];

        try {
            return DB::transaction(fn (): Order => $this->store($attributes, $lines));
        } catch (UniqueConstraintViolationException) {
            // The same cart was submitted twice at once, and the other request won.
            return Order::query()->withToken($key)->firstOrFail();
        }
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
     * Get the chosen time, or nothing for an order that is wanted now.
     */
    private function time(OrderType $type, ?int $slot): ?CarbonImmutable
    {
        if ($slot !== null && $type !== OrderType::DineIn) {
            return $this->schedule->slots()[$slot]
                ?? $this->refuse('slot', 'This time is no longer available. Choose another one.');
        }

        if (! $this->schedule->isOpenAt($this->schedule->now())) {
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
