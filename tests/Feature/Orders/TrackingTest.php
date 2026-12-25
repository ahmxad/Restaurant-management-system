<?php

use App\Actions\ChangeOrderStatus;
use App\Enums\OrderStatus;
use App\Models\MenuItem;
use App\Models\OpeningHour;
use App\Models\Order;
use App\Models\RestaurantSettings;
use App\Models\User;
use App\Services\Cart;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    RestaurantSettings::factory()->create(['timezone' => 'Asia/Karachi', 'currency_symbol' => 'Rs']);
    $this->token = (string) Str::uuid();
});

test('a guest gets a tracking link whose token is stored only as a hash', function () {
    OpeningHour::factory()->count(7)->sequence(fn ($sequence) => ['weekday' => $sequence->index])->create(['starts_at' => '00:00', 'ends_at' => '00:00']);
    app(Cart::class)->add(MenuItem::factory()->priced()->create()->variants()->sole()->id, [], 1);
    $token = app(Cart::class)->key();

    Livewire::test('pages::checkout')->set('customer_name', 'Sana')->set('customer_phone', '0300 1234567')->call('place')->assertHasNoErrors();

    $order = Order::query()->sole();
    expect(json_encode($order->getAttributes()))->not->toContain($token)
        ->and($order->token_hash)->toBe(hash('sha256', $token));

    $this->get(route('order.placed'))->assertSee(route('order.track', $token));
    $this->get(route('order.track', $token))->assertOk()->assertSee($order->number());
});

test('the tracking page never shows private details', function () {
    $order = Order::factory()->delivery()->create([
        'token_hash' => Order::hashToken($this->token),
        'customer_name' => 'Sana Khan',
        'customer_phone' => '0300 1234567',
        'note' => 'The key is under the mat',
    ]);
    $staff = User::factory()->create(['name' => 'Zahid Qureshi']);
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled, $staff, 'Guest was rude');

    $this->get(route('order.track', $this->token))->assertOk()
        ->assertSee(['Cancelled', 'Clifton', 'ending in 567'])
        ->assertDontSee(['Sana', '1234567', 'Ember Road', 'under the mat', 'Zahid', 'rude'])
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertHeader('Referrer-Policy', 'no-referrer');
});

test('the tracking page shows finished and coming steps', function () {
    $order = Order::factory()->delivery()->create(['token_hash' => Order::hashToken($this->token), 'created_at' => '2026-12-28 10:00']);
    $this->travelTo('2026-12-28 10:05');
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Preparing, User::factory()->create());

    $this->get(route('order.track', $this->token))
        ->assertSeeInOrder(['Placed', 'Monday 28 December, 3 pm', 'aria-current="step"', 'Preparing', '3:05 pm', 'Ready', 'Not yet', 'Out for delivery', 'Not yet', 'Completed', 'Not yet', 'Check again'], escape: false);
});

test('only the exact token opens an order', function () {
    $order = Order::factory()->create(['token_hash' => Order::hashToken($this->token)]);

    foreach ([(string) Str::uuid(), $order->id, $order->number(), $order->token_hash] as $guess) {
        $this->get("/track/{$guess}")->assertNotFound();
    }
});

test('tracking is rate limited for each address', function () {
    foreach (range(1, 30) as $ignored) {
        $this->get(route('order.track', $this->token))->assertNotFound();
    }

    $this->get(route('order.track', $this->token))->assertTooManyRequests();
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])->get(route('order.track', $this->token))->assertNotFound();
});
