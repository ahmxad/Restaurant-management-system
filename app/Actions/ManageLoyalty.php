<?php

namespace App\Actions;

use App\Enums\LoyaltyEntryKind;
use App\Models\Customer;
use App\Models\LoyaltyEntry;
use App\Models\Order;
use App\Models\RestaurantSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place that writes the points ledger. The customer is locked each time, so points cannot be used twice.
 */
class ManageLoyalty
{
    public function __construct(private readonly RestaurantSettings $settings) {}

    /**
     * Give points for the food of a completed order, after discounts and without the delivery fee.
     */
    public function earn(Order $order): void
    {
        $perPoint = $this->settings->loyalty_spend_per_point;
        $points = $perPoint > 0 ? intdiv($order->subtotal - $order->discount, $perPoint) : 0;

        if ($order->customer_id !== null && $points > 0) {
            $this->add($order->customer_id, LoyaltyEntryKind::Earned, $points, $order);
        }
    }

    /**
     * Use points for an order, those that expire first before the others.
     *
     * @throws ValidationException
     */
    public function spend(Order $order, int $points): void
    {
        DB::transaction(function () use ($order, $points): void {
            $customer = Customer::query()->lockForUpdate()->find($order->customer_id);
            $available = $customer?->points() ?? 0;

            if ($customer === null || $points > $available) {
                throw ValidationException::withMessages(['points' => "This guest has {$available} points."]);
            }

            $this->take($customer, LoyaltyEntryKind::Spent, $points, $order);
        });
    }

    /**
     * Return the points of a cancelled order. They count as new, so a late cancellation does not lose them.
     */
    public function giveBack(Order $order): void
    {
        $spent = LoyaltyEntry::query()->where('order_id', $order->id)->where('kind', LoyaltyEntryKind::Spent)->first();

        if ($spent !== null) {
            $this->add($spent->customer_id, LoyaltyEntryKind::Returned, -$spent->points, $order);
        }
    }

    /**
     * Take back the points of money that was refunded. Points that the guest has used already are not chased.
     */
    public function reverse(Order $order): void
    {
        $earned = (int) LoyaltyEntry::query()->where('order_id', $order->id)->where('kind', LoyaltyEntryKind::Earned)->sum('points');

        if ($earned === 0) {
            return;
        }

        DB::transaction(function () use ($order, $earned): void {
            $customer = Customer::query()->lockForUpdate()->findOrFail($order->customer_id);
            $food = $order->subtotal - $order->discount;
            $keeps = intdiv($earned * max(0, $food - $order->load('payments')->refunded()), $food);
            $taken = -(int) $customer->loyaltyEntries()->where('order_id', $order->id)->where('kind', LoyaltyEntryKind::Reversed)->sum('points');
            $points = min($earned - $keeps - $taken, $customer->points());

            if ($points > 0) {
                $this->take($customer, LoyaltyEntryKind::Reversed, $points, $order);
            }
        });
    }

    /**
     * Remove the points whose time is over.
     *
     * @return int How many entries expired
     */
    public function expire(): int
    {
        $expired = 0;

        LoyaltyEntry::query()->where('remaining', '>', 0)->where('expires_at', '<=', now())->select(['id', 'customer_id'])
            ->eachById(function (LoyaltyEntry $entry) use (&$expired): void {
                DB::transaction(function () use ($entry, &$expired): void {
                    $customer = Customer::query()->lockForUpdate()->findOrFail($entry->customer_id);
                    $left = (int) LoyaltyEntry::query()->whereKey($entry->id)->value('remaining');

                    if ($left > 0) {
                        LoyaltyEntry::query()->whereKey($entry->id)->update(['remaining' => 0]);
                        $customer->loyaltyEntries()->create(['kind' => LoyaltyEntryKind::Expired, 'points' => -$left]);
                        $expired++;
                    }
                });
            });

        return $expired;
    }

    private function add(int $customerId, LoyaltyEntryKind $kind, int $points, Order $order): void
    {
        $days = $this->settings->loyalty_expiry_days;

        DB::transaction(fn () => Customer::query()->lockForUpdate()->findOrFail($customerId)->loyaltyEntries()->create([
            'kind' => $kind,
            'points' => $points,
            'remaining' => $points,
            'order_id' => $order->id,
            'expires_at' => $days > 0 ? now()->addDays($days) : null,
        ]));
    }

    private function take(Customer $customer, LoyaltyEntryKind $kind, int $points, Order $order): void
    {
        $left = $points;

        foreach ($customer->loyaltyEntries()->usable()->orderByRaw('expires_at NULLS LAST, id')->get() as $entry) {
            $used = min($left, $entry->remaining);
            $entry->update(['remaining' => $entry->remaining - $used]);
            $left -= $used;

            if ($left === 0) {
                break;
            }
        }

        $customer->loyaltyEntries()->create(['kind' => $kind, 'points' => -$points, 'order_id' => $order->id]);
    }
}
