<?php

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Order;
use App\Models\RestaurantSettings;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    RestaurantSettings::factory()->create(['timezone' => 'Asia/Karachi', 'currency_symbol' => 'Rs']);
    $this->actingAs(User::factory()->create(['name' => 'Bilal', 'role' => Role::Manager]));
});

test('the list opens on open orders and filters by status and type', function () {
    Order::factory()->create(['customer_name' => 'Waiting Guest']);
    Order::factory()->delivery()->status(OrderStatus::Ready)->create(['customer_name' => 'Delivery Guest']);
    Order::factory()->status(OrderStatus::Completed)->create(['customer_name' => 'Finished Guest']);
    Order::factory()->status(OrderStatus::Cancelled)->create(['customer_name' => 'Cancelled Guest']);

    Livewire::test('pages::admin.orders')
        ->assertSeeInOrder(['Delivery Guest', 'Waiting Guest'])->assertDontSee('Finished Guest')->assertDontSee('Cancelled Guest')
        ->set('type', 'delivery')->assertSee('Delivery Guest')->assertDontSee('Waiting Guest')
        ->set('type', '')->set('status', 'completed')->assertSee('Finished Guest')->assertDontSee('Delivery Guest')
        ->set('status', 'all')->assertSee(['Waiting Guest', 'Delivery Guest', 'Finished Guest', 'Cancelled Guest']);
});

test('search finds an order by number, name or phone', function () {
    $sana = Order::factory()->create(['customer_name' => 'Sana Khan', 'customer_phone' => '0300 123-4567']);
    Order::factory()->create(['customer_name' => '100% Omar', 'customer_phone' => '0321 9999999']);

    $page = Livewire::test('pages::admin.orders');

    foreach ([$sana->number(), '#'.$sana->number(), ' sana ', '1234567', '(0300) 123'] as $terms) {
        $page->set('search', $terms)->assertSee('Sana Khan')->assertDontSee('100% Omar');
    }

    $page->set('search', '0% o')->assertSee('100% Omar')->assertDontSee('Sana Khan')
        ->set('search', '99999999999999999999999')->assertSee('No order matches');
});

test('the list is paginated without extra queries for each order', function () {
    $count = function (): int {
        app()->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('admin.orders'))->assertOk();

        return count(DB::getQueryLog());
    };

    Order::factory()->create();
    $before = $count();
    Order::factory()->count(25)->create();

    expect($count())->toBe($before);
    Livewire::test('pages::admin.orders')->tap(
        fn ($page) => expect($page->instance()->orders()->count())->toBe(25)->and($page->instance()->orders()->total())->toBe(26)
    );
});

test('staff see the whole order and move it to the end', function () {
    $order = Order::factory()->delivery()->create(['customer_name' => 'Sana', 'customer_phone' => '0300 1234567', 'note' => 'Ring twice', 'created_at' => '2026-12-28 10:00']);
    $order->items()->create(['name' => 'Seekh kebab', 'variant_name' => 'Half plate', 'unit_price' => 50000, 'quantity' => 2, 'total' => 100000])
        ->addOns()->create(['group_name' => 'Heat', 'name' => 'Mild', 'price' => 0]);

    $this->get(route('admin.orders.show', $order))->assertOk()
        ->assertSee(['Sana', '0300 1234567', 'House 1, Ember Road, Clifton', 'Ring twice', '2 × Seekh kebab', 'Heat: Mild', 'Rs 1,150', 'Monday 28 December, 3 pm']);

    $page = Livewire::test('pages::admin.order', ['order' => $order->fresh()]);

    foreach (['preparing', 'ready', 'out_for_delivery', 'completed'] as $status) {
        $page->assertSee('Mark as '.str_replace('_', ' ', $status))->call('moveTo', $status)->assertHasNoErrors();
    }

    $page->assertDontSee('Mark as')->assertDontSee('Cancel order')->assertSee('by Bilal');
    expect($order->fresh()->status)->toBe(OrderStatus::Completed)
        ->and($order->statusChanges()->pluck('user_id')->unique()->all())->toBe([auth()->id()]);
});

test('a step that is not allowed shows why, and an unknown one does not exist', function () {
    $order = Order::factory()->create();
    $page = Livewire::test('pages::admin.order', ['order' => $order->fresh()]);

    $page->call('moveTo', 'out_for_delivery')->assertHasErrors('status')->assertSee('cannot become');
    $page->call('moveTo', 'cancelled')->assertHasErrors('reason');
    $page->call('moveTo', 'eaten')->assertNotFound();
    expect($order->fresh()->status)->toBe(OrderStatus::Placed);
});

test('staff cancel an order with a reason', function () {
    $order = Order::factory()->create();

    Livewire::test('pages::admin.order', ['order' => $order->fresh()])
        ->call('askCancel')
        ->set('reason', '   ')->call('cancel')->assertHasErrors('reason')
        ->set('reason', ' Out of charcoal ')->call('cancel')->assertHasNoErrors()
        ->assertSee('Reason: Out of charcoal')->assertDontSee('Mark as');

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled);
});

test('an account that loses its role cannot move an order on an open page', function () {
    $order = Order::factory()->create();
    $page = Livewire::test('pages::admin.order', ['order' => $order->fresh()]);

    auth()->user()->forceFill(['role' => Role::Kitchen])->save();

    $page->call('moveTo', 'preparing')->assertForbidden();
    expect($order->fresh()->status)->toBe(OrderStatus::Placed);
});

test('the print view shows what the kitchen and the rider need', function () {
    $order = Order::factory()->delivery()->create(['note' => 'Ring twice']);
    $order->items()->create(['name' => 'Seekh kebab', 'variant_name' => 'Half plate', 'unit_price' => 100000, 'quantity' => 1, 'total' => 100000]);

    $this->get(route('admin.orders.print', $order))->assertOk()
        ->assertSee(["Order {$order->number()}", '1 × Seekh kebab', 'Half plate', 'Ring twice', 'House 1, Ember Road, Clifton', 'Rs 1,150', 'Cash when it arrives']);
});
