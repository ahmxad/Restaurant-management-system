<?php

use App\Actions\ChangeOrderStatus;
use App\Enums\CouponKind;
use App\Enums\DiscountKind;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Coupon;
use App\Models\MenuItem;
use App\Models\OpeningHour;
use App\Models\Order;
use App\Models\RestaurantSettings;
use App\Models\User;
use App\Services\Cart;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

// Monday 28 December 2026, 2 pm in Karachi. The cart holds food for Rs 1,000.
beforeEach(function () {
    RestaurantSettings::factory()->create(['timezone' => 'Asia/Karachi', 'currency_symbol' => 'Rs']);
    OpeningHour::factory()->count(7)->sequence(fn ($sequence) => ['weekday' => $sequence->index])->create(['starts_at' => '13:00', 'ends_at' => '01:00']);
    $this->travelTo(CarbonImmutable::parse('2026-12-28 14:00', 'Asia/Karachi'));
    $this->item = MenuItem::factory()->priced(50000)->create();
});

function orderPage(string $phone = '0300 0000000'): Testable
{
    app(Cart::class)->clear();
    app(Cart::class)->add(test()->item->variants()->sole()->id, [], 2);

    return Livewire::test('pages::checkout')->set('customer_name', 'Sana')->set('customer_phone', $phone);
}

test('a guest uses a code and sees the new total before ordering', function () {
    $coupon = Coupon::factory()->create(['code' => 'WELCOME10', 'value' => 10]);

    orderPage()->set('couponCode', ' welcome10 ')->call('useCoupon')->assertHasNoErrors()->assertSee(['Coupon WELCOME10', '-Rs 100', 'Rs 900'])
        ->call('place')->assertHasNoErrors()->assertRedirect(route('order.placed'));

    $order = Order::query()->sole();
    expect($order)->discount->toBe(10000)->total->toBe(90000)
        ->and($order->discounts()->sole())->kind->toBe(DiscountKind::Coupon)->coupon_id->toBe($coupon->id)->user_id->toBeNull();
    $this->get(route('order.placed'))->assertSee('Coupon WELCOME10');
});

test('a code that is typed but not used stops the order until the guest sees the total', function () {
    Coupon::factory()->create(['code' => 'WELCOME10']);

    $page = orderPage()->set('couponCode', 'WELCOME10')->call('place')->assertSee('Check the new total')->assertSee('Rs 900');
    expect(Order::count())->toBe(0);
    $page->call('place')->assertRedirect(route('order.placed'));
});

test('a removed code changes nothing', function () {
    Coupon::factory()->create(['code' => 'WELCOME10']);

    orderPage()->set('couponCode', 'WELCOME10')->call('useCoupon')->call('removeCoupon')->call('place')->assertRedirect();
    expect(Order::query()->sole()->total)->toBe(100000);
});

test('the discount is calculated and capped', function (array $coupon, int $amount) {
    expect(Coupon::factory()->create($coupon)->amountFor(99999))->toBe($amount);
})->with([
    'percent, rounded down' => [['value' => 15], 14999],
    'percent with a cap' => [['value' => 50, 'maximum_discount' => 20000], 20000],
    'fixed' => [['kind' => CouponKind::Fixed, 'value' => 25000], 25000],
    'fixed above the food' => [['kind' => CouponKind::Fixed, 'value' => 200000], 99999],
]);

test('a code outside its rules is refused', function (array $rules, string $message) {
    Coupon::factory()->create(['code' => 'RULES', ...$rules]);

    orderPage()->set('couponCode', 'RULES')->call('useCoupon')->assertSee($message)->assertSet('usedCoupon', '');
})->with([
    'switched off' => [['is_active' => false], 'does not work'],
    'not started' => [['starts_on' => '2026-12-29'], 'does not work'],
    'ended' => [['ends_on' => '2026-12-27'], 'expired'],
    'small order' => [['minimum_order' => 100001], 'works from Rs 1,000.01'],
]);

test('a code works on its first and last day in the timezone of the restaurant', function () {
    Coupon::factory()->create(['code' => 'TODAY', 'starts_on' => '2026-12-28', 'ends_on' => '2026-12-28', 'minimum_order' => 100000]);
    $this->travelTo(CarbonImmutable::parse('2026-12-28 23:30', 'Asia/Karachi'));

    orderPage()->set('couponCode', 'TODAY')->call('useCoupon')->assertHasNoErrors()->call('place')->assertRedirect();
});

test('the total limit holds, and a cancelled order gives its use back', function () {
    Coupon::factory()->create(['code' => 'ONCE', 'total_limit' => 1]);
    $late = orderPage('0300 2222222')->set('couponCode', 'ONCE')->call('useCoupon')->assertHasNoErrors();
    orderPage()->set('couponCode', 'ONCE')->call('useCoupon')->call('place')->assertRedirect();

    app(Cart::class)->add($this->item->variants()->sole()->id, [], 2);
    $late->call('place')->assertHasErrors('coupon');
    expect(Order::count())->toBe(1);

    app(ChangeOrderStatus::class)->handle(Order::query()->sole(), OrderStatus::Cancelled, User::factory()->create(), 'Asked');
    $late->call('place')->assertHasNoErrors();
    expect(Order::count())->toBe(2);
});

test('the limit per guest follows the phone number', function () {
    Coupon::factory()->create(['code' => 'EACH', 'customer_limit' => 1]);
    orderPage('0300 1111111')->set('couponCode', 'EACH')->call('useCoupon')->call('place')->assertRedirect();

    orderPage('+92 300 1111111')->set('couponCode', 'EACH')->call('useCoupon')->call('place')->assertHasErrors('coupon');
    orderPage('0300 2222222')->set('couponCode', 'EACH')->call('useCoupon')->call('place')->assertRedirect();
});

test('an order waits while another one uses the same code', function () {
    config(['database.connections.rival' => config('database.connections.pgsql')]);
    $rival = DB::connection('rival');

    try {
        $rival->table('coupons')->insert(['code' => 'RIVAL', 'kind' => 'percent', 'value' => 10, 'total_limit' => 1]);
        $rival->beginTransaction();
        $rival->table('coupons')->where('code', 'RIVAL')->lockForUpdate()->first();

        $page = orderPage()->set('couponCode', 'RIVAL')->call('useCoupon')->assertHasNoErrors();
        DB::statement("SET LOCAL lock_timeout = '200ms'");
        expect(fn () => DB::transaction(fn () => $page->call('place')))->toThrow(QueryException::class, 'lock timeout');
    } finally {
        $rival->rollBack();
        $rival->table('coupons')->where('code', 'RIVAL')->delete();
        DB::disconnect('rival');
    }
});

test('guessing codes is slowed down', function () {
    $page = orderPage();

    foreach (range(1, 20) as $try) {
        $page->set('couponCode', "GUESS{$try}")->call('useCoupon')->assertSee('does not work');
    }

    $page->set('couponCode', 'GUESS21')->call('useCoupon')->assertSee('Too many tries');
});

test('managers write coupons', function () {
    $page = Livewire::actingAs(User::factory()->create(['role' => Role::Manager]))->test('pages::admin.coupons')
        ->call('create')->set('code', 'a b')->set('value', '101')->set('starts_on', '2027-01-02')->set('ends_on', '2027-01-01')->call('save')
        ->assertHasErrors(['code', 'value', 'ends_on'])
        ->set('code', 'eid-250')->set('kind', 'fixed')->set('value', '0')->set('ends_on', '')->call('save')->assertHasErrors('value')
        ->set('value', '250')->set('customer_limit', '')->call('save')->assertHasNoErrors()->assertSee(['EID-250', 'Rs 250']);

    $coupon = Coupon::query()->sole();
    expect($coupon->value)->toBe(25000)
        ->and($coupon->customer_limit)->toBeNull()
        ->and($coupon->starts_on->toDateString())->toBe('2027-01-02');
    $page->call('edit', $coupon->id)->assertSet('value', '250')->set('is_active', false)->call('save')->assertHasNoErrors();
    expect($coupon->fresh()->is_active)->toBeFalse();
});
