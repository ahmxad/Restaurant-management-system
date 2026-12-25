<?php

use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Events\OrdersChanged;
use App\Models\AddOn;
use App\Models\AddOnGroup;
use App\Models\DeliveryZone;
use App\Models\DiningTable;
use App\Models\HolidayClosure;
use App\Models\MenuItem;
use App\Models\OpeningHour;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\RestaurantSettings;
use App\Services\Cart;
use App\Services\OpeningSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

// Monday 28 December 2026, 2 pm in Karachi. Open every day from 1 pm to 1 am.
beforeEach(function () {
    RestaurantSettings::factory()->create(['timezone' => 'Asia/Karachi', 'currency_symbol' => 'Rs']);
    OpeningHour::factory()->count(7)->sequence(fn ($sequence) => ['weekday' => $sequence->index])->create(['starts_at' => '13:00', 'ends_at' => '01:00']);
    $this->travelTo(CarbonImmutable::parse('2026-12-28 14:00', 'Asia/Karachi'));

    $this->item = MenuItem::factory()->priced(50000)->create(['name' => 'Seekh kebab']);
    app(Cart::class)->add($this->item->variants()->sole()->id, [], 2);
});

/**
 * The checkout page with valid contact details for a pickup.
 */
function checkout(): Testable
{
    return Livewire::test('pages::checkout')->set('customer_name', ' Sana ')->set('customer_phone', '0300 0000000');
}

function karachi(string $time): string
{
    return (string) CarbonImmutable::parse($time, 'Asia/Karachi')->getTimestamp();
}

test('a guest places a pickup order and sees the confirmation', function () {
    Event::fake([OrdersChanged::class]);

    checkout()->set('note', 'No onions')->call('place')->assertHasNoErrors()->assertRedirect(route('order.placed'));
    Event::assertDispatchedTimes(OrdersChanged::class, 1);

    $order = Order::query()->sole();
    expect($order)
        ->type->toBe(OrderType::Pickup)
        ->payment_method->toBe(PaymentMethod::CashAtRestaurant)
        ->customer_name->toBe('Sana')
        ->scheduled_for->toBeNull()
        ->subtotal->toBe(100000)
        ->total->toBe(100000)
        ->and(app(Cart::class)->count())->toBe(0);

    $this->get(route('order.placed'))->assertOk()->assertSee([$order->number(), 'Sana', 'Seekh kebab', 'Rs 1,000', 'No onions']);
});

test('a delivery adds the fee of its area', function () {
    $zone = DeliveryZone::factory()->create(['name' => 'Clifton', 'fee' => 15000, 'minimum_order' => 100000]);

    checkout()
        ->set('type', 'delivery')
        ->set('delivery_zone_id', (string) $zone->id)
        ->set('delivery_address', 'House 1, Ember Road')
        ->assertSee('Rs 1,150')
        ->call('place')
        ->assertHasNoErrors();

    expect(Order::query()->sole())
        ->type->toBe(OrderType::Delivery)
        ->payment_method->toBe(PaymentMethod::CashOnDelivery)
        ->delivery_zone_name->toBe('Clifton')
        ->delivery_address->toBe('House 1, Ember Road')
        ->delivery_fee->toBe(15000)
        ->total->toBe(115000);
});

test('a guest at a table orders to that table', function () {
    $table = DiningTable::factory()->create(['name' => 'Table 4']);

    checkout()->set('type', 'dine_in')->set('dining_table_id', (string) $table->id)->call('place')->assertHasNoErrors();

    expect(Order::query()->sole())->type->toBe(OrderType::DineIn)->dining_table_name->toBe('Table 4')->delivery_fee->toBe(0);
});

test('a chosen time is stored in UTC and shown in the restaurant timezone', function () {
    checkout()->set('slot', karachi('2026-12-29 00:30'))->call('place')->assertHasNoErrors();

    expect(DB::table('orders')->value('scheduled_for'))->toStartWith('2026-12-28 19:30:00');
    $this->get(route('order.placed'))->assertSee('Tuesday 29 December, 12:30 am');
});

test('the page offers the ordering times by day, and only later ones while closed', function () {
    checkout()
        ->assertSee('As soon as possible')
        ->assertSeeInOrder(['Today, 2:30 pm', 'Tomorrow, midnight', 'Tomorrow, 1 pm', 'Wednesday 30 December, 1 pm'])
        ->assertDontSee('Today, 2 pm');

    $this->travelTo(CarbonImmutable::parse('2026-12-28 11:00', 'Asia/Karachi'));
    checkout()->assertDontSee('As soon as possible')->assertDontSee('At my table')->assertSeeInOrder(['Choose a time', 'Today, 1 pm']);
});

test('orders are refused with a clear message and nothing is saved', function (Closure $arrange, string $field, string $message) {
    $fields = $arrange($this) ?? [];
    $page = checkout();

    foreach ($fields as $name => $value) {
        $page->set($name, $value);
    }

    $page->call('place')->assertHasErrors($field)->assertSee($message);
    expect(Order::count())->toBe(0)->and(app(Cart::class)->count())->toBe(2);
})->with([
    'no name' => [fn () => ['customer_name' => '  '], 'customer_name', 'Enter your name'],
    'a wrong phone number' => [fn () => ['customer_phone' => 'call me'], 'customer_phone', 'Enter a phone number'],
    'no area' => [function () {
        DeliveryZone::factory()->create();

        return ['type' => 'delivery', 'delivery_address' => 'Ember Road'];
    }, 'delivery_zone_id', 'Choose your area'],
    'no address' => [fn () => ['type' => 'delivery', 'delivery_zone_id' => (string) DeliveryZone::factory()->create()->id], 'delivery_address', 'Enter the address'],
    'a closed area' => [fn () => ['type' => 'delivery', 'delivery_address' => 'Ember Road', 'delivery_zone_id' => (string) DeliveryZone::factory()->create(['is_active' => false])->id], 'delivery_zone_id', 'do not deliver'],
    'below the minimum' => [fn () => ['type' => 'delivery', 'delivery_address' => 'Ember Road', 'delivery_zone_id' => (string) DeliveryZone::factory()->create(['minimum_order' => 100001])->id], 'delivery_zone_id', 'Your order is Rs 1,000'],
    'a closed table' => [function () {
        DiningTable::factory()->create();

        return ['type' => 'dine_in', 'dining_table_id' => (string) DiningTable::factory()->create(['is_active' => false])->id];
    }, 'dining_table_id', 'not available'],
    'closed now without a time' => [function ($test) {
        $test->travelTo(CarbonImmutable::parse('2026-12-28 11:00', 'Asia/Karachi'));
    }, 'slot', 'closed right now'],
    'a table while closed' => [function ($test) {
        $test->travelTo(CarbonImmutable::parse('2026-12-28 11:00', 'Asia/Karachi'));

        return ['type' => 'dine_in', 'dining_table_id' => (string) DiningTable::factory()->create()->id];
    }, 'slot', 'table orders are not open'],
    'a time that is too soon' => [fn () => ['slot' => karachi('2026-12-28 14:00')], 'slot', 'no longer available'],
    'a time when closed' => [fn () => ['slot' => karachi('2026-12-29 09:00')], 'slot', 'no longer available'],
    'a time between slots' => [fn () => ['slot' => karachi('2026-12-28 16:10')], 'slot', 'no longer available'],
    'a time too far ahead' => [fn () => ['slot' => karachi('2027-01-10 16:00')], 'slot', 'no longer available'],
    'a holiday' => [function () {
        HolidayClosure::factory()->create(['starts_on' => '2026-12-29', 'ends_on' => '2026-12-29']);

        return ['slot' => karachi('2026-12-29 16:00')];
    }, 'slot', 'no longer available'],
    'a dish not served at that time' => [function ($test) {
        $test->item->schedules()->create(['weekday' => 1, 'starts_at' => '13:00', 'ends_at' => '17:00']);

        return ['slot' => karachi('2026-12-28 20:00')];
    }, 'cart', 'not served at that time'],
]);

test('a change on the menu during checkout is never charged silently', function (Closure $change, string $message) {
    $page = checkout();
    $change($this->item);

    $page->call('place')->assertHasErrors('cart')->assertSee($message);
    expect(Order::count())->toBe(0);
})->with([
    'a new price' => [fn (MenuItem $item) => $item->variants()->update(['price' => 60000]), 'The total is now Rs 1,200'],
    'sold out' => [fn (MenuItem $item) => $item->update(['is_sold_out' => true]), 'is sold out'],
    'removed' => [fn (MenuItem $item) => $item->delete(), 'Your order is empty'],
]);

test('after a price change the guest can accept the new total', function () {
    $page = checkout();
    $this->item->variants()->update(['price' => 60000]);

    $page->call('place')->assertHasErrors('cart')->call('place')->assertHasNoErrors();
    expect(Order::query()->sole()->total)->toBe(120000);
});

test('the total and key on the page cannot be changed by the browser', function (string $property) {
    expect(fn () => checkout()->set($property, '1'))->toThrow('Cannot update locked property');
})->with(['shownTotal', 'key']);

test('submitting twice creates one order and keeps a cart started since', function () {
    $page = checkout();
    $page->call('place');
    app(Cart::class)->add($this->item->variants()->sole()->id, [], 1);

    $page->call('place')->assertHasNoErrors()->assertRedirect(route('order.placed'));

    expect(Order::count())->toBe(1)->and(app(Cart::class)->count())->toBe(1);

    checkout()->call('place')->assertHasNoErrors();
    expect(Order::count())->toBe(2);
});

test('an ordered cart that comes back gets a new key', function () {
    $cart = app(Cart::class);
    $selections = $cart->selections();
    $key = $cart->key();
    checkout()->call('place');

    // What a late request does when it saves the session it loaded before the order.
    session(['cart.lines' => $selections, 'cart.key' => $key]);
    checkout()->call('place')->assertHasNoErrors();

    expect(Order::count())->toBe(2);
});

test('the cart has its key before checkout, so two tabs opened at once share it', function () {
    $key = session('cart.key');

    expect($key)->toBeString()->and(checkout()->get('key'))->toBe($key)->and(checkout()->get('key'))->toBe($key);
});

test('when two requests race, the loser returns the winning order', function () {
    // A second connection commits the winner between this request's check and its insert.
    config(['database.connections.rival' => config('database.connections.pgsql')]);
    $winner = null;
    Order::creating(function (Order $order) use (&$winner) {
        $winner ??= DB::connection('rival')->table('orders')->insertGetId([
            ...$order->getAttributes(), 'customer_name' => 'Winner', 'customer_id' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    });

    try {
        checkout()->call('place')->assertHasNoErrors()->assertRedirect(route('order.placed'));

        expect(Order::query()->sole())->id->toBe($winner)->customer_name->toBe('Winner')
            ->and(OrderItem::count())->toBe(0);
    } finally {
        DB::connection('rival')->table('orders')->where('id', $winner)->delete();
        DB::disconnect('rival');
    }
});

test('a failure halfway leaves no partial order', function () {
    OrderItem::creating(fn () => throw new RuntimeException('disk full'));

    expect(fn () => checkout()->call('place'))->toThrow('disk full');
    expect(Order::count())->toBe(0)->and(app(Cart::class)->count())->toBe(2);
});

test('menu edits and deletions never change a placed order', function () {
    $group = AddOnGroup::factory()->create(['name' => 'Sides']);
    $raita = AddOn::factory()->for($group, 'group')->create(['name' => 'Raita', 'price' => 12000]);
    $this->item->addOnGroups()->attach($group);
    $variant = $this->item->variants()->sole();
    app(Cart::class)->add($variant->id, [$raita->id], 3);
    checkout()->call('place')->assertHasNoErrors();

    $variantName = $variant->name;
    $group->delete();
    $this->item->delete();

    $order = Order::query()->with('items.addOns')->sole();
    expect($order->total)->toBe(286000)
        ->and($order->items->map->only(['menu_item_id', 'name', 'variant_name', 'unit_price', 'quantity', 'total'])->all())->toBe([
            ['menu_item_id' => null, 'name' => 'Seekh kebab', 'variant_name' => $variantName, 'unit_price' => 50000, 'quantity' => 2, 'total' => 100000],
            ['menu_item_id' => null, 'name' => 'Seekh kebab', 'variant_name' => $variantName, 'unit_price' => 50000, 'quantity' => 3, 'total' => 186000],
        ])
        ->and($order->items[1]->addOns->map->only(['add_on_id', 'group_name', 'name', 'price'])->all())->toBe([
            ['add_on_id' => null, 'group_name' => 'Sides', 'name' => 'Raita', 'price' => 12000],
        ]);
});

test('each order has its own number', function () {
    checkout()->call('place');
    app(Cart::class)->add($this->item->variants()->sole()->id, [], 1);
    checkout()->call('place');

    [$first, $second] = Order::query()->orderBy('id')->get()->map->number()->all();
    expect((int) $second)->toBeGreaterThan((int) $first);
});

test('the confirmation is only for the browser that ordered', function () {
    checkout()->call('place');
    $this->flushSession();

    $this->get(route('order.placed'))->assertRedirect(route('menu'));
});

test('checkout without a cart goes back to the cart', function () {
    app(Cart::class)->clear();

    $this->get(route('checkout'))->assertRedirect(route('cart'));
});

test('too many attempts from one connection are stopped', function () {
    $page = checkout()->set('slot', '1');

    foreach (range(1, 30) as $ignored) {
        $page->call('place')->assertHasErrors('slot');
    }

    $page->set('slot', '')->call('place')->assertHasErrors('cart')->assertSee('Too many orders');
    expect(Order::count())->toBe(0);
});

test('ordering times start after the lead time and include a late night', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-29 00:10', 'Asia/Karachi'));
    HolidayClosure::factory()->create(['starts_on' => '2026-12-29', 'ends_on' => '2026-12-29']);

    $slots = array_map(fn (CarbonImmutable $slot) => $slot->format('D H:i'), array_values(app(OpeningSchedule::class)->slots()));

    // Monday's window is still open until 1 am, but nothing starts within 30 minutes of 00:10. Tuesday is closed.
    expect($slots[0])->toBe('Wed 13:00')->and(end($slots))->toBe('Fri 00:30');
});

test('the database refuses an order without a destination', function () {
    Order::query()->create([
        'token_hash' => Order::hashToken('a token'), 'type' => OrderType::Delivery, 'payment_method' => PaymentMethod::CashOnDelivery,
        'customer_name' => 'Sana', 'customer_phone' => '0300 0000000', 'subtotal' => 100, 'total' => 100,
    ]);
})->throws(QueryException::class, 'orders_destination_check');
