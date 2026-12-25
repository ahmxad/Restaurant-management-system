<?php

use App\Actions\ChangeOrderStatus;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Order;
use App\Models\RestaurantSettings;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    RestaurantSettings::factory()->create(['timezone' => 'Asia/Karachi']);
    $this->actingAs(User::factory()->create(['name' => 'Bilal', 'role' => Role::Kitchen]));
});

test('owner, manager and kitchen open the board', function (Role $role) {
    $this->actingAs(User::factory()->create(['role' => $role]));

    $this->get(route('admin.kitchen'))->assertOk();
    $this->get(route('dashboard'))->assertOk()->assertSee(route('admin.kitchen'));
})->with([Role::Owner, Role::Manager, Role::Kitchen]);

test('other accounts are refused by the page and by the component', function (?Role $role) {
    $this->actingAs(User::factory()->create(['role' => $role]));

    $this->get(route('admin.kitchen'))->assertForbidden();
    Livewire::test('pages::admin.kitchen')->assertForbidden();
    $this->get(route('dashboard'))->assertOk()->assertDontSee(route('admin.kitchen'));
})->with([null, Role::Cashier, Role::FrontDesk, Role::Delivery, Role::Inventory]);

test('guests are sent to the login page', function () {
    auth()->logout();

    $this->get(route('admin.kitchen'))->assertRedirect(route('login'));
});

test('a ticket shows what to cook, but not who ordered it', function () {
    $order = Order::factory()->delivery()->create(['customer_name' => 'Sana Khan', 'customer_phone' => '0300 1234567', 'note' => 'No onions']);
    $order->items()->create(['name' => 'Seekh kebab', 'variant_name' => 'Half plate', 'unit_price' => 50000, 'quantity' => 2, 'total' => 100000])
        ->addOns()->create(['group_name' => 'Heat', 'name' => 'Mild', 'price' => 0]);

    $this->get(route('admin.kitchen'))->assertOk()
        ->assertSee([$order->number(), '2 × Seekh kebab', 'Half plate', 'Mild', 'No onions', 'Delivery'])
        ->assertDontSee('Sana Khan')->assertDontSee('1234567')->assertDontSee('Ember Road');
});

test('orders are sorted by when they are due, and finished ones are gone', function () {
    $this->travelTo('2026-12-28 10:00');
    Order::factory()->create(['note' => 'for later', 'scheduled_for' => now()->addHours(3), 'created_at' => now()->subDay()]);
    Order::factory()->create(['note' => 'just placed', 'created_at' => now()->subMinute()]);
    Order::factory()->create(['note' => 'overdue', 'scheduled_for' => now()->subMinutes(5), 'created_at' => now()->subDay()]);
    Order::factory()->status(OrderStatus::Completed)->create(['note' => 'was eaten']);
    Order::factory()->status(OrderStatus::Cancelled)->create(['note' => 'was cancelled']);

    Livewire::test('pages::admin.kitchen')
        ->assertSeeInOrder(['overdue', 'just placed', 'for later'])
        ->assertDontSee('was eaten')->assertDontSee('was cancelled');
});

test('the timer counts from the order, or towards the chosen time', function (?string $scheduledFor, string $text, bool $isLate) {
    $this->travelTo('2026-12-28 10:00');
    $order = Order::factory()->create(['created_at' => '2026-12-28 08:45', 'scheduled_for' => $scheduledFor]);

    expect($order->timer())->toBe($text)->and($order->isLate())->toBe($isLate);
})->with([
    'as soon as possible' => [null, 'Waiting 1h 15m', false],
    'later' => ['2026-12-28 10:20', 'In 20m', false],
    'late' => ['2026-12-28 09:53', '7m late', true],
]);

test('the board filters by type', function () {
    foreach ([OrderStatus::Placed, OrderStatus::Preparing, OrderStatus::Ready] as $status) {
        Order::factory()->status($status)->create(['note' => "pickup {$status->value}"]);
        Order::factory()->delivery()->status($status)->create(['note' => "delivery {$status->value}"]);
    }

    Livewire::test('pages::admin.kitchen')
        ->assertSee(['pickup placed', 'delivery placed', 'pickup preparing', 'delivery preparing', 'pickup ready', 'delivery ready'])
        ->set('type', 'delivery')
        ->assertSee(['delivery placed', 'delivery preparing', 'delivery ready'])
        ->assertDontSee('pickup placed')->assertDontSee('pickup preparing')->assertDontSee('pickup ready');
});

test('the kitchen cooks an order from new to ready', function () {
    $order = Order::factory()->create();

    Livewire::test('pages::admin.kitchen')
        ->assertSee('Start cooking')
        ->call('advance', $order->id, 'preparing')->assertSee('Mark as ready')->assertDontSee('Start cooking')
        ->call('advance', $order->id, 'ready')->assertDontSee('Mark as ready')->assertSee($order->number());

    expect($order->fresh()->status)->toBe(OrderStatus::Ready)
        ->and($order->statusChanges()->pluck('user_name')->all())->toBe(['Bilal', 'Bilal']);
});

test('the kitchen cannot cancel, hand over or complete an order', function (string $status) {
    $order = Order::factory()->status(OrderStatus::Ready)->create();

    Livewire::test('pages::admin.kitchen')->call('advance', $order->id, $status)->assertForbidden();
    expect($order->fresh()->status)->toBe(OrderStatus::Ready);
})->with(['cancelled', 'completed', 'out_for_delivery', 'eaten']);

test('a tap on an old ticket changes nothing and says why', function () {
    $order = Order::factory()->create();
    $board = Livewire::test('pages::admin.kitchen');
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled, User::factory()->create(), 'The guest called');

    $board->call('advance', $order->id, 'preparing')
        ->assertDispatched('toast-show', fn (string $name, array $params) => str_contains($params['slots']['text'], "Order {$order->number()}: Nothing was changed"));
    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled);
});

test('an account that loses its role cannot use an open board', function () {
    $order = Order::factory()->create();
    $board = Livewire::test('pages::admin.kitchen');

    auth()->user()->forceFill(['role' => null])->save();

    $board->call('advance', $order->id, 'preparing')->assertForbidden();
    expect($order->fresh()->status)->toBe(OrderStatus::Placed);
});

test('a refresh shows a new order and rings once', function (string $trigger) {
    Order::factory()->create();
    $board = Livewire::test('pages::admin.kitchen')->assertDispatched('board-updated', ring: false);
    $refresh = fn () => $trigger === 'poll' ? $board->call('$refresh') : $board->dispatch('echo-private:orders,OrdersChanged');

    $refresh();
    $board->assertDispatched('board-updated', ring: false);

    $order = Order::factory()->create();
    $refresh();
    $board->assertSee($order->number())->assertDispatched('board-updated', ring: true);

    $refresh();
    $board->assertDispatched('board-updated', ring: false);
})->with(['poll', 'broadcast']);

test('an order hidden by the filter does not ring, now or when the filter is removed', function () {
    $board = Livewire::test('pages::admin.kitchen')->set('type', 'delivery');

    Order::factory()->create();
    $board->call('$refresh')->assertDispatched('board-updated', ring: false)
        ->set('type', '')->assertDispatched('board-updated', ring: false);
});

test('more orders do not cause more queries', function () {
    $count = function (): int {
        app()->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('admin.kitchen'))->assertOk();

        return count(DB::getQueryLog());
    };
    $order = function (): void {
        Order::factory()->create()->items()->create(['name' => 'Seekh kebab', 'variant_name' => 'Half plate', 'unit_price' => 100, 'quantity' => 1, 'total' => 100])
            ->addOns()->create(['group_name' => 'Heat', 'name' => 'Mild', 'price' => 0]);
    };

    $order();
    $before = $count();
    $order();
    $order();

    expect($count())->toBe($before);
});
