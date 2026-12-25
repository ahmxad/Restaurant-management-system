<?php

use App\Actions\ChangeOrderStatus;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use App\Models\OrderStatusChange;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/** Every allowed step, written out here so that a change in the enum has to be made twice. */
const ALLOWED = [
    'pickup' => [
        'placed' => ['preparing', 'cancelled'],
        'preparing' => ['ready', 'cancelled'],
        'ready' => ['completed', 'cancelled'],
        'out_for_delivery' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ],
    'delivery' => [
        'placed' => ['preparing', 'cancelled'],
        'preparing' => ['ready', 'cancelled'],
        'ready' => ['out_for_delivery', 'cancelled'],
        'out_for_delivery' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ],
];

test('only the allowed steps are accepted', function (OrderType $type) {
    $user = User::factory()->create();
    $allowed = ALLOWED[$type === OrderType::Delivery ? 'delivery' : 'pickup'];
    $factory = match ($type) {
        OrderType::Delivery => Order::factory()->delivery(),
        OrderType::DineIn => Order::factory()->dineIn(),
        OrderType::Pickup => Order::factory(),
    };

    foreach (OrderStatus::cases() as $from) {
        foreach (OrderStatus::cases() as $to) {
            $order = $factory->status($from)->create();
            $step = "{$from->value} to {$to->value}";

            try {
                app(ChangeOrderStatus::class)->handle($order, $to, $user, 'A reason');
                $accepted = true;
            } catch (ValidationException) {
                $accepted = false;
            }

            $isAllowed = in_array($to->value, $allowed[$from->value], true);
            expect($accepted)->toBe($isAllowed, $step)
                ->and($order->fresh()->status)->toBe($isAllowed ? $to : $from, $step)
                ->and($order->statusChanges()->count())->toBe($isAllowed ? 1 : 0, $step);
        }
    }
})->with(OrderType::cases());

test('every step records the time and the person, and outlives the account', function () {
    $user = User::factory()->create(['name' => 'Bilal']);
    $order = Order::factory()->create();

    $this->travelTo('2026-12-28 10:00');
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Preparing, $user, 'ignored');
    $this->travelTo('2026-12-28 10:20');
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled, $user, 'The guest called');
    $user->delete();

    $history = $order->statusChanges()->get();
    expect($history->map->only(['status', 'user_id', 'user_name', 'reason'])->all())->toBe([
        ['status' => OrderStatus::Preparing, 'user_id' => null, 'user_name' => 'Bilal', 'reason' => null],
        ['status' => OrderStatus::Cancelled, 'user_id' => null, 'user_name' => 'Bilal', 'reason' => 'The guest called'],
    ])->and($history->map(fn (OrderStatusChange $change) => $change->created_at->format('H:i'))->all())->toBe(['10:00', '10:20']);
});

test('a cancellation needs a reason', function (?string $reason) {
    $order = Order::factory()->create();

    expect(fn () => app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled, User::factory()->create(), $reason))
        ->toThrow('Enter why the order is cancelled');
    expect($order->fresh()->status)->toBe(OrderStatus::Placed);
})->with([null, '', '  ']);

test('the current status decides, not the one on an old page', function () {
    $user = User::factory()->create();
    $stale = Order::factory()->create();
    app(ChangeOrderStatus::class)->handle($stale, OrderStatus::Preparing, $user);

    expect($stale->status)->toBe(OrderStatus::Placed)
        ->and(fn () => app(ChangeOrderStatus::class)->handle($stale, OrderStatus::Preparing, $user))->toThrow('This order is "Preparing"');
});

test('a status cannot be mass assigned', function () {
    $order = Order::factory()->create();

    expect(fn () => $order->update(['status' => OrderStatus::Completed]))->not->toThrow(Exception::class);
    expect($order->fresh()->status)->toBe(OrderStatus::Placed);
});

test('the database refuses a cancellation without a reason', function () {
    Order::factory()->create()->statusChanges()->create(['status' => OrderStatus::Cancelled, 'user_name' => 'Bilal']);
})->throws(QueryException::class, 'order_status_changes_reason_check');
