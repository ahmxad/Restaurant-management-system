<?php

use App\Actions\PlaceOrder;
use App\Actions\RecordPayment;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\Role;
use App\Enums\Tender;
use App\Models\AddOn;
use App\Models\AddOnGroup;
use App\Models\DeliveryZone;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\OpeningHour;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RestaurantSettings;
use App\Models\User;
use App\Services\Cart;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

// No opening hours exist here, so the restaurant counts as closed. Staff can sell anyway.
beforeEach(function () {
    RestaurantSettings::factory()->create(['timezone' => 'Asia/Karachi', 'currency_symbol' => 'Rs']);
    $this->item = MenuItem::factory()->priced(50000)->create(['name' => 'Seekh kebab']);
    $this->actingAs($this->cashier = User::factory()->create(['name' => 'Hina', 'role' => Role::Cashier]));
});

function ticket(MenuItem $item): Testable
{
    return Livewire::test('pages::admin.pos')->call('pick', $item->id)->call('pick', $item->id);
}

test('owner, manager and cashier can use the POS', function (Role $role) {
    $this->actingAs(User::factory()->create(['role' => $role]))->get(route('admin.pos'))->assertOk()->assertSee('Seekh kebab');
})->with([Role::Owner, Role::Manager, Role::Cashier]);

test('other accounts cannot use the POS', function (?Role $role) {
    $this->actingAs(User::factory()->create(['role' => $role]));

    $this->get(route('admin.pos'))->assertForbidden();
    Livewire::test('pages::admin.pos')->assertForbidden();
})->with([null, Role::Kitchen, Role::FrontDesk, Role::Delivery, Role::Inventory]);

test('a walk-in order is placed and paid in one step, with change', function () {
    ticket($this->item)->assertSee('Rs 1,000')->set('received', '5000')->call('place')->assertHasNoErrors()
        ->assertSee('Give Rs 4,000 change')->assertSee('Choose a dish to start');

    $order = Order::query()->sole();
    expect($order)
        ->type->toBe(OrderType::Pickup)->channel->toBe(OrderChannel::Counter)
        ->customer_name->toBe('Walk-in guest')->customer_phone->toBeNull()
        ->placed_by_id->toBe($this->cashier->id)->placed_by_name->toBe('Hina')
        ->total->toBe(100000)
        ->and($order->due())->toBe(0)
        ->and($order->payments()->sole())->amount->toBe(100000)->received->toBe(500000)->tender->toBe(Tender::Cash)->user_name->toBe('Hina');
});

test('a phone order for delivery needs contact details and adds the fee', function () {
    $zone = DeliveryZone::factory()->create(['name' => 'Clifton', 'fee' => 15000]);
    $page = ticket($this->item)->set('type', 'delivery')->set('channel', 'phone')->set('payment', 'later');

    $page->call('place')->assertHasErrors(['customer_name', 'customer_phone', 'delivery_zone_id', 'delivery_address']);
    $page->set('customer_name', 'Sana')->set('customer_phone', '0300 0000000')->set('delivery_zone_id', (string) $zone->id)->set('delivery_address', 'House 1')
        ->call('place')->assertHasNoErrors()->assertSee('To pay: Rs 1,150');

    expect(Order::query()->sole())->channel->toBe(OrderChannel::Phone)->delivery_zone_name->toBe('Clifton')->total->toBe(115000)
        ->and(Payment::count())->toBe(0);
});

test('a dine-in order goes to its table and can be paid later', function () {
    $table = DiningTable::factory()->create(['name' => 'Table 4']);

    ticket($this->item)->set('type', 'dine_in')->set('payment', 'later')->call('place')->assertHasErrors('dining_table_id')
        ->set('dining_table_id', (string) $table->id)->call('place')->assertHasNoErrors();

    expect(Order::query()->sole())->type->toBe(OrderType::DineIn)->dining_table_id->toBe($table->id);
});

test('a dish with choices asks for them and follows the same rules as the website', function () {
    $group = AddOnGroup::factory()->create(['name' => 'Heat', 'min_selections' => 1, 'max_selections' => 1]);
    $hot = AddOn::factory()->for($group, 'group')->create(['name' => 'Hot', 'price' => 5000]);
    $this->item->addOnGroups()->attach($group);

    Livewire::test('pages::admin.pos')->call('pick', $this->item->id)->assertSet('showChoices', true)
        ->call('addChosen')->assertHasErrors('cart')
        ->set("choices.{$group->id}", (string) $hot->id)->call('addChosen')->assertHasNoErrors()->assertSet('showChoices', false)
        ->call('place')->assertHasNoErrors();

    expect(Order::query()->sole()->total)->toBe(55000);
});

test('a manager gives a discount with a reason', function () {
    $this->actingAs($manager = User::factory()->create(['name' => 'Bilal', 'role' => Role::Manager]));

    ticket($this->item)->set('discount', '150')->assertSee('Rs 850')
        ->call('place')->assertHasErrors('discount_reason')
        ->set('discount_reason', 'Cold food')->call('place')->assertHasNoErrors();

    $order = Order::query()->sole();
    expect($order)->subtotal->toBe(100000)->discount->toBe(15000)->total->toBe(85000)
        ->and($order->discounts()->sole())->label->toBe('Cold food')->user_id->toBe($manager->id)
        ->and($order->paid())->toBe(85000);

    $this->get(route('admin.orders.show', $order))->assertSee(['Cold food', 'Bilal', '-Rs 150']);
    $this->get(route('admin.orders.print', $order))->assertSee('-Rs 150')->assertDontSee('Cold food');
});

test('a cashier cannot give a discount, even without the field', function () {
    ticket($this->item)->assertDontSee('Discount (Rs)')
        ->set('discount', '150')->set('discount_reason', 'A friend')->call('place')->assertHasErrors('discount');

    expect(Order::count())->toBe(0);
});

test('a guest cannot send a discount', function () {
    $details = ['type' => OrderType::DineIn, 'customer_name' => 'Sana', 'customer_phone' => '0300', 'delivery_zone_id' => null, 'delivery_address' => null,
        'dining_table_id' => DiningTable::factory()->create()->id, 'slot' => null, 'note' => null, 'discount' => 100, 'discount_reason' => 'Because'];
    $this->travelTo(now('Asia/Karachi')->setTime(14, 0));
    OpeningHour::factory()->create(['weekday' => now('Asia/Karachi')->dayOfWeek, 'starts_at' => '10:00', 'ends_at' => '20:00']);

    app(PlaceOrder::class)->handle('key', $details, [['variant_id' => $this->item->variants()->sole()->id, 'add_on_ids' => [], 'quantity' => 1]], 49900);
})->throws(ValidationException::class, 'Only a manager');

test('too little cash saves neither the order nor a payment', function () {
    ticket($this->item)->set('received', '900')->call('place')->assertHasErrors('payment')->assertSee('less than the amount');

    expect(Order::count())->toBe(0)->and(Payment::count())->toBe(0);
});

test('the order survives a reload and does not touch the website cart', function () {
    ticket($this->item);

    $this->get(route('admin.pos'))->assertSee('Rs 1,000')->assertDontSee('Choose a dish to start');
    expect(app(Cart::class)->count())->toBe(0);
});

test('a cashier takes a payment on the order page, in parts if needed', function () {
    $order = Order::factory()->create(['total' => 100000]);
    $page = Livewire::test('pages::admin.order', ['order' => $order->fresh()])->assertSet('amount', '1000');

    $page->set('amount', '1500')->call('pay')->assertHasErrors('payment')
        ->set('amount', '400')->set('tender', 'card')->call('pay')->assertHasNoErrors()->assertSee('To pay: Rs 600')->assertSet('amount', '600')
        ->call('pay')->assertHasNoErrors()->assertSee('Paid in full');

    expect($order->payments()->pluck('amount')->all())->toBe([40000, 60000]);
});

test('money is never taken twice or for a cancelled order', function (OrderStatus $status, bool $isPaid, string $message) {
    $order = Order::factory()->status($status)->create();

    if ($isPaid) {
        app(RecordPayment::class)->handle($order, Tender::Cash, 100000, $this->cashier);
    }

    expect(fn () => app(RecordPayment::class)->handle($order, Tender::Cash, 100000, $this->cashier))->toThrow($message);
})->with([
    'paid' => [OrderStatus::Placed, true, 'already paid'],
    'cancelled' => [OrderStatus::Cancelled, false, 'is cancelled'],
]);

test('a cashier cannot cancel an order', function () {
    $order = Order::factory()->create();
    $page = fn () => Livewire::test('pages::admin.order', ['order' => $order->fresh()])->assertDontSee('Cancel order');

    $page()->call('askCancel')->assertForbidden();
    $page()->set('reason', 'No reason')->call('cancel')->assertForbidden();
    $page()->call('moveTo', 'cancelled')->assertForbidden();
    expect($order->fresh()->status)->toBe(OrderStatus::Placed);
});

test('the receipt shows the order as it was sold', function () {
    ticket($this->item)->set('received', '2000')->call('place');
    $this->item->update(['name' => 'Renamed']);
    $this->item->variants()->update(['price' => 99900]);

    $this->get(route('admin.orders.print', Order::query()->sole()))->assertOk()
        ->assertSee(['2 × Seekh kebab', 'Rs 1,000', 'Paid, cash', 'Received', 'Rs 2,000', 'Change', 'Served by Hina'])->assertDontSee('Renamed');
});

test('the order list marks what is not paid', function () {
    $order = Order::factory()->create();
    Livewire::test('pages::admin.orders')->assertSee('Unpaid');

    app(RecordPayment::class)->handle($order, Tender::Cash, 100000, $this->cashier);
    Livewire::test('pages::admin.orders')->assertDontSee('Unpaid');
});
