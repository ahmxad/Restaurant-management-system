<?php

use App\Actions\ChangeOrderStatus;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Events\OrdersChanged;
use App\Models\Order;
use App\Models\User;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/**
 * Switch from the null driver to Reverb. Nothing listens on this port.
 */
function useReverb(): void
{
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb' => [
            'driver' => 'reverb', 'key' => 'key', 'secret' => 'secret', 'app_id' => 'id',
            'options' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http', 'useTLS' => false],
        ],
    ]);

    // Channels belong to a driver, so the new one needs them too.
    require base_path('routes/channels.php');
}

test('only roles that work with orders can subscribe to the orders channel', function (?Role $role, bool $isAllowed) {
    useReverb();

    $this->actingAs(User::factory()->create(['role' => $role]))
        ->postJson('/broadcasting/auth', ['channel_name' => 'private-orders', 'socket_id' => '1.1'])
        ->assertStatus($isAllowed ? 200 : 403);
})->with([
    [Role::Owner, true], [Role::Manager, true], [Role::Kitchen, true],
    [Role::Cashier, true], [Role::FrontDesk, false], [Role::Delivery, false], [Role::Inventory, false], [null, false],
]);

test('guests and unverified accounts cannot subscribe', function () {
    useReverb();
    $request = ['channel_name' => 'private-orders', 'socket_id' => '1.1'];

    $this->postJson('/broadcasting/auth', $request)->assertUnauthorized();
    $this->actingAs(User::factory()->unverified()->create(['role' => Role::Kitchen]))
        ->postJson('/broadcasting/auth', $request)->assertForbidden();
});

test('the broadcast goes to the private channel and carries no data', function () {
    $sent = new ArrayObject;
    Broadcast::extend('capture', fn () => new class($sent) extends NullBroadcaster
    {
        /** @param ArrayObject<int, array<mixed>> $sent */
        public function __construct(private readonly ArrayObject $sent) {}

        public function broadcast(array $channels, $event, array $payload = []): void
        {
            $this->sent->append([array_map(strval(...), $channels), $event, $payload]);
        }
    });
    config(['broadcasting.default' => 'capture', 'broadcasting.connections.capture' => ['driver' => 'capture']]);

    app(ChangeOrderStatus::class)->handle(Order::factory()->create(), OrderStatus::Preparing, User::factory()->create());

    expect($sent->getArrayCopy())->toBe([[['private-orders'], OrdersChanged::class, []]]);
});

test('a refused step sends nothing', function () {
    Event::fake([OrdersChanged::class]);
    $order = Order::factory()->create();

    rescue(fn () => app(ChangeOrderStatus::class)->handle($order, OrderStatus::Completed, User::factory()->create()), report: false);

    Event::assertNotDispatched(OrdersChanged::class);
});

test('the broadcast waits until the change is saved', function () {
    Queue::fake();
    $order = Order::factory()->create();

    DB::transaction(function () use ($order) {
        app(ChangeOrderStatus::class)->handle($order, OrderStatus::Preparing, User::factory()->create());
        Queue::assertNotPushed(BroadcastEvent::class);
    });

    Queue::assertPushed(BroadcastEvent::class, 1);
});

test('a step still works when Reverb is down', function () {
    useReverb();
    Exceptions::fake();
    $order = Order::factory()->create();

    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Preparing, User::factory()->create());

    expect($order->fresh()->status)->toBe(OrderStatus::Preparing);
    Exceptions::assertReportedCount(1);
});

test('the order list of managers follows the broadcast', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Manager]));
    $list = Livewire::test('pages::admin.orders')->assertSee('There are no open orders');

    $order = Order::factory()->create();

    $list->dispatch('echo-private:orders,OrdersChanged')->assertSee($order->number());
});
