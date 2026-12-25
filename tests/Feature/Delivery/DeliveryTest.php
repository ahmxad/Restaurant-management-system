<?php

use App\Actions\AssignRider;
use App\Actions\ChangeOrderStatus;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RestaurantSettings;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    RestaurantSettings::factory()->create(['currency_symbol' => 'Rs']);
    $this->manager = User::factory()->create(['role' => Role::Manager]);
    $this->rider = User::factory()->create(['name' => 'Kamran', 'role' => Role::Delivery]);
});

test('only an unfinished delivery that has not left can be assigned', function () {
    foreach (OrderStatus::cases() as $status) {
        $order = Order::factory()->delivery()->status($status)->create();
        $assigned = rescue(fn () => app(AssignRider::class)->handle($order, $this->rider)->rider_name, report: false);

        expect($assigned)->toBe(in_array($status, [OrderStatus::Placed, OrderStatus::Preparing, OrderStatus::Ready], true) ? 'Kamran' : null, $status->value)
            ->and($order->fresh()->rider_id)->toBe($assigned === null ? null : $this->rider->id);
    }
});

test('a pickup order or an account of another role is refused', function () {
    expect(fn () => app(AssignRider::class)->handle(Order::factory()->create(), $this->rider))->toThrow('Only delivery orders')
        ->and(fn () => app(AssignRider::class)->handle(Order::factory()->delivery()->create(), $this->manager))->toThrow('does not deliver');
});

test('the manager assigns, changes and removes a rider on the board', function () {
    $order = Order::factory()->delivery()->status(OrderStatus::Ready)->create();
    Order::factory()->create(['delivery_address' => null, 'customer_name' => 'Pickup Guest']);

    $board = Livewire::actingAs($this->manager)->test('pages::admin.dispatch')
        ->assertSee($order->number())->assertSee('Rs 1,150')
        ->call('assign', $order->id, (string) $this->rider->id)->assertHasNoErrors();
    expect($order->fresh()->rider_id)->toBe($this->rider->id);

    $board->call('assign', $order->id, '');
    expect($order->fresh()->rider_id)->toBeNull();

    $board->call('moveOn', $order->id, 'out_for_delivery')->call('assign', $order->id, (string) $this->rider->id)->assertHasErrors('rider')
        ->call('moveOn', $order->id, 'completed')->assertDontSee($order->number());
    expect($order->fresh()->status)->toBe(OrderStatus::Completed);
});

test('a rider sees only their own open deliveries', function () {
    $other = User::factory()->create(['role' => Role::Delivery]);
    app(AssignRider::class)->handle(Order::factory()->delivery()->create(['customer_name' => 'My Guest', 'customer_phone' => '0300 1234567']), $this->rider);
    app(AssignRider::class)->handle(Order::factory()->delivery()->create(['customer_name' => 'Other Guest']), $other);
    Order::factory()->delivery()->create(['customer_name' => 'Nobody Yet']);

    $this->actingAs($this->rider)->get(route('admin.my-deliveries'))->assertOk()
        ->assertSee(['My Guest', 'tel:03001234567', 'House 1, Ember Road, Clifton', 'Collect Rs 1,150'])
        ->assertDontSee('Other Guest')->assertDontSee('Nobody Yet');
});

test('a rider cannot touch the delivery of another rider', function (string $action) {
    $order = Order::factory()->delivery()->status(OrderStatus::Ready)->create();
    app(AssignRider::class)->handle($order, User::factory()->create(['role' => Role::Delivery]));

    Livewire::actingAs($this->rider)->test('pages::admin.my-deliveries')->call($action, $order->id)->assertForbidden();
    expect($order->fresh()->status)->toBe(OrderStatus::Ready);
})->with(['pickUp', 'askConfirm']);

test('a rider picks up, delivers and collects the cash', function () {
    $order = Order::factory()->delivery()->status(OrderStatus::Ready)->create();
    app(AssignRider::class)->handle($order, $this->rider);

    $page = Livewire::actingAs($this->rider)->test('pages::admin.my-deliveries')
        ->call('pickUp', $order->id)->assertHasNoErrors()
        ->call('askConfirm', $order->id)->call('deliver')->assertHasErrors('collected');
    expect($order->fresh()->status)->toBe(OrderStatus::OutForDelivery)->and(Payment::count())->toBe(0);

    $page->set('collected', true)->call('deliver')->assertHasNoErrors()->assertSee('You have no deliveries now');
    expect($order->fresh())->status->toBe(OrderStatus::Completed)->due()->toBe(0)
        ->and(Payment::query()->sole())->user_id->toBe($this->rider->id)->amount->toBe(115000)
        ->and($order->statusChanges()->pluck('user_name')->unique()->all())->toBe(['Kamran']);
});

test('a delivery follows the central rules', function () {
    $order = Order::factory()->delivery()->create();
    app(AssignRider::class)->handle($order, $this->rider);
    $page = Livewire::actingAs($this->rider)->test('pages::admin.my-deliveries');

    $page->call('pickUp', $order->id)->assertHasErrors('status');
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled, $this->manager, 'The guest called');
    $page->call('pickUp', $order->id)->assertHasErrors('status');
    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled);
});

test('each delivery screen is closed to other roles', function () {
    foreach ([null, ...Role::cases()] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $manages = in_array($role, [Role::Owner, Role::Manager], true);

        $this->get(route('admin.dispatch'))->assertStatus($manages ? 200 : 403);
        $this->get(route('admin.zones'))->assertStatus($manages ? 200 : 403);
        $this->get(route('admin.my-deliveries'))->assertStatus($role === Role::Delivery ? 200 : 403);
    }
});

test('areas are added, changed and deleted, and old orders keep their fee', function () {
    $zone = DeliveryZone::factory()->create(['name' => 'Clifton', 'fee' => 15000]);
    $order = Order::factory()->delivery()->create(['delivery_zone_id' => $zone->id]);

    $page = Livewire::actingAs($this->manager)->test('pages::admin.zones')
        ->call('create')->set('name', 'Clifton')->set('fee', 'free')->call('save')->assertHasErrors(['name' => 'unique', 'fee' => 'regex'])
        ->set('name', 'Saddar')->set('fee', '250.50')->set('minimum_order', '1500')->call('save')->assertHasNoErrors()
        ->call('edit', $zone->id)->assertSet('fee', '150')->set('fee', '300')->call('save')->assertHasNoErrors();

    expect(DeliveryZone::query()->where('name', 'Saddar')->sole())->fee->toBe(25050)->minimum_order->toBe(150000)
        ->and($zone->fresh()->fee)->toBe(30000)->and($order->fresh()->delivery_fee)->toBe(15000);

    $page->call('delete', $zone->id);
    expect($order->fresh())->delivery_zone_id->toBeNull()->delivery_zone_name->toBe('Clifton');
});
