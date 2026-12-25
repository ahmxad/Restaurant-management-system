<?php

use App\Actions\ChangeOrderStatus;
use App\Enums\DiscountKind;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\LoyaltyEntry;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\RestaurantSettings;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

// Rs 100 of food earns a point, and a point is worth Rs 1. The dish costs Rs 500.
beforeEach(function () {
    RestaurantSettings::factory()->create(['currency_symbol' => 'Rs', 'loyalty_spend_per_point' => 10000, 'loyalty_point_value' => 100, 'loyalty_expiry_days' => 30]);
    $this->actingAs($this->staff = User::factory()->create(['role' => Role::Manager]));
    $this->customer = Customer::factory()->create(['phone' => '0300 0000000', 'phone_key' => '3000000000']);
    $this->item = MenuItem::factory()->priced(50000)->create();
});

/** The points that can be used must always equal the sum of the ledger, once expired points are written off. */
afterEach(function () {
    $this->artisan('loyalty:expire');
    expect($this->customer->points())->toBe((int) $this->customer->loyaltyEntries()->sum('points'));
});

function completed(int $food, int $deliveryFee = 0, int $discount = 0): Order
{
    $order = Order::factory()->delivery()->status(OrderStatus::OutForDelivery)->create([
        'customer_id' => test()->customer->id, 'subtotal' => $food, 'delivery_fee' => $deliveryFee, 'discount' => $discount, 'total' => $food + $deliveryFee - $discount,
    ]);

    return app(ChangeOrderStatus::class)->handle($order, OrderStatus::Completed, test()->staff);
}

function sale(string $points): Testable
{
    return Livewire::test('pages::admin.pos')->call('startOver')->call('pick', test()->item->id)->set('customer_phone', '0300 0000000')->set('points', $points);
}

test('a completed order earns points for its food after discounts', function () {
    completed(259900, deliveryFee: 15000, discount: 10000);

    expect($this->customer->points())->toBe(24)
        ->and(LoyaltyEntry::query()->sole()->expires_at->isSameDay(now()->addDays(30)))->toBeTrue();
});

test('nothing is earned without a customer, below one point, or with loyalty switched off', function () {
    completed(9999);
    app(ChangeOrderStatus::class)->handle(Order::factory()->status(OrderStatus::Ready)->create(), OrderStatus::Completed, $this->staff);
    RestaurantSettings::query()->update(['loyalty_spend_per_point' => 0]);
    app()->forgetScopedInstances();
    completed(500000);

    expect(LoyaltyEntry::count())->toBe(0);
});

test('staff use the points of a guest, those that expire first before the others', function () {
    completed(1000000);
    $this->travel(10)->days();
    completed(1000000);

    sale('150')->assertSee('This guest has 200, worth Rs 200')->assertSee('Rs 350')->call('place')->assertHasNoErrors();

    $order = Order::query()->latest('id')->first();
    expect($order)->total->toBe(35000)
        ->and($order->discounts()->sole())->kind->toBe(DiscountKind::Loyalty)->amount->toBe(15000)
        ->and($this->customer->loyaltyEntries()->where('kind', 'earned')->orderBy('id')->pluck('remaining')->all())->toBe([0, 50]);
});

test('nobody uses more points than they have, or more than the food costs', function () {
    completed(1000000);
    sale('101')->call('place')->assertHasErrors('points');
    completed(5000000);
    sale('501')->call('place')->assertHasErrors('points');
    sale('-5')->call('place')->assertHasErrors('points');

    expect($this->customer->points())->toBe(600)->and(Order::query()->where('status', OrderStatus::Placed)->count())->toBe(0);
});

test('points come after a coupon and cannot be used without a phone number', function () {
    completed(5000000);
    Coupon::factory()->create(['code' => 'HALF', 'value' => 50]);

    sale('300')->set('coupon', 'half')->call('place')->assertHasErrors('points')
        ->set('points', '250')->assertSet('shownTotal', 0)->call('place')->assertHasNoErrors();
    expect(Order::query()->latest('id')->first())->total->toBe(0)->discount->toBe(50000)
        ->and($this->customer->points())->toBe(250);

    Livewire::test('pages::admin.pos')->call('pick', $this->item->id)->set('points', '10')->call('place')->assertHasErrors('points');
});

test('a cancelled order returns its points once', function () {
    completed(1000000);
    sale('80')->call('place')->assertHasNoErrors();
    $order = Order::query()->latest('id')->first();

    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled, $this->staff, 'Asked by the guest');
    expect($this->customer->points())->toBe(100);
    expect(fn () => app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled, $this->staff, 'Again'))->toThrow('Nothing was changed');
    expect($this->customer->points())->toBe(100);
});

test('points stop working when they expire, and are written off once', function () {
    completed(1000000);
    $this->travel(29)->days();
    completed(300000);
    $this->travel(2)->days();

    expect($this->customer->points())->toBe(30);
    sale('31')->call('place')->assertHasErrors('points');

    $this->artisan('loyalty:expire')->expectsOutput('Expired entries: 1');
    $this->artisan('loyalty:expire')->expectsOutput('Expired entries: 0');
    expect($this->customer->loyaltyEntries()->where('kind', 'expired')->sole()->points)->toBe(-100);
    $this->get(route('admin.customers.show', $this->customer))->assertSee(['Loyalty points: 30', 'Expired', '-100']);
});

test('the owner sets the loyalty rules', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Owner]));

    Livewire::test('pages::admin.settings')->assertSet('spendPerPoint', '100')
        ->set('pointValue', 'one')->call('save')->assertHasErrors('pointValue')
        ->set('pointValue', '2.50')->set('spendPerPoint', '0')->set('details.loyalty_expiry_days', 0)->call('save')->assertHasNoErrors();
    expect(RestaurantSettings::query()->sole())->loyalty_point_value->toBe(250)->loyalty_spend_per_point->toBe(0)->loyalty_expiry_days->toBe(0);
});
