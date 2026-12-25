<?php

use App\Models\AddOn;
use App\Models\AddOnGroup;
use App\Models\MenuItem;
use App\Models\MenuItemSchedule;
use App\Models\MenuItemVariant;
use App\Models\RestaurantSettings;
use App\Services\Cart;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * A dish at Rs 500 with one required choice and up to two optional sides at Rs 100 each.
 */
function dishWithExtras(): MenuItem
{
    $item = MenuItem::factory()->priced(50000)->create(['name' => 'Seekh kebab']);
    $heat = AddOnGroup::factory()->create(['name' => 'Heat', 'min_selections' => 1, 'max_selections' => 1]);
    $sides = AddOnGroup::factory()->create(['name' => 'Sides', 'max_selections' => 2]);
    AddOn::factory()->for($heat, 'group')->count(2)->sequence(['name' => 'Mild'], ['name' => 'Hot'])->create(['price' => 0]);
    AddOn::factory()->for($sides, 'group')->count(3)->sequence(['name' => 'Raita'], ['name' => 'Salad'], ['name' => 'Naan'])->create(['price' => 10000]);
    $item->addOnGroups()->attach([$heat->id => ['position' => 0], $sides->id => ['position' => 1]]);

    return $item->load(['category', 'variants', 'schedules', 'addOnGroups.addOns']);
}

$extra = fn (string $name): int => AddOn::query()->where('name', $name)->sole()->id;

test('a guest adds a dish with extras and sees the price', function () use ($extra) {
    $item = dishWithExtras();
    [$heat, $sides] = $item->addOnGroups->modelKeys();

    Livewire::test('add-to-cart', ['item' => $item])
        ->assertSee('Add to order, Rs 500')
        ->set("choices.{$heat}", (string) $extra('Hot'))
        ->set("choices.{$sides}", [(string) $extra('Raita'), (string) $extra('Naan')])
        ->call('changeQuantity', 1)
        ->assertSee('Add to order, Rs 1,400')
        ->call('add')
        ->assertHasNoErrors()
        ->assertDispatched('cart-updated', count: 2)
        ->assertSee('See your order');

    $this->get(route('cart'))->assertOk()->assertSeeInOrder(['Rs 1,400', 'Hot, Naan, Raita', 'Go to checkout']);
});

test('choices that break the rules are refused', function (Closure $addOns, int $quantity, string $message) {
    $item = dishWithExtras();

    expect(fn () => app(Cart::class)->add($item->variants->first()->id, $addOns(), $quantity))
        ->toThrow($message);
    expect(app(Cart::class)->count())->toBe(0);
})->with([
    'a missing required choice' => [fn () => [], 1, 'choose 1'],
    'two choices where one is allowed' => [fn () => [$extra('Mild'), $extra('Hot')], 1, 'choose 1'],
    'too many optional extras' => [fn () => [$extra('Mild'), $extra('Raita'), $extra('Salad'), $extra('Naan')], 1, 'up to 2'],
    'an extra from another dish' => [fn () => [$extra('Mild'), AddOn::factory()->create()->id], 1, 'no longer available'],
    'an extra that ran out' => [function () use ($extra) {
        AddOn::query()->where('name', 'Raita')->update(['is_available' => false]);

        return [$extra('Mild'), $extra('Raita')];
    }, 1, 'no longer available'],
    'too many of one dish' => [fn () => [$extra('Mild')], 21, 'up to 20'],
]);

test('sold out, hidden and deleted dishes cannot be added', function (Closure $change, string $message) {
    $item = MenuItem::factory()->priced()->create();
    $variant = $item->variants()->sole();
    $change($item, $variant);

    expect(fn () => app(Cart::class)->add($variant->id, [], 1))->toThrow($message);
})->with([
    'sold out dish' => [fn (MenuItem $item) => $item->update(['is_sold_out' => true]), 'sold out'],
    'sold out size' => [fn (MenuItem $item, MenuItemVariant $variant) => $variant->update(['is_available' => false]), 'sold out'],
    'hidden dish' => [fn (MenuItem $item) => $item->update(['is_active' => false]), 'no longer on the menu'],
    'hidden category' => [fn (MenuItem $item) => $item->category()->update(['is_active' => false]), 'no longer on the menu'],
    'deleted dish' => [fn (MenuItem $item) => $item->delete(), 'no longer on the menu'],
]);

test('a size of another dish cannot be ordered from this page', function () {
    $item = MenuItem::factory()->priced()->create()->load(['variants', 'addOnGroups']);

    Livewire::test('add-to-cart', ['item' => $item])
        ->set('variantId', (string) MenuItemVariant::factory()->create()->id)
        ->call('add')
        ->assertNotFound();
});

test('the same choice joins its line and a different one starts a new line', function () use ($extra) {
    $variant = dishWithExtras()->variants->first()->id;
    $cart = app(Cart::class);

    $cart->add($variant, [$extra('Mild'), $extra('Raita')], 1);
    $cart->add($variant, [$extra('Raita'), $extra('Mild')], 2);
    $cart->add($variant, [$extra('Hot')], 1);

    expect($cart->lines()->map->quantity->values()->all())->toBe([3, 1]);
});

test('quantities change within limits and zero removes the line', function () {
    $cart = app(Cart::class);
    $cart->add(MenuItem::factory()->priced()->create()->variants()->sole()->id, [], 1);
    $id = $cart->lines()->keys()->sole();

    $page = Livewire::test('pages::cart')->call('setQuantity', $id, 5)->assertDispatched('cart-updated', count: 5);
    $page->call('setQuantity', $id, 500);
    expect($cart->count())->toBe(20);

    $page->call('setQuantity', 'unknown', 3)->call('setQuantity', $id, -1)->assertSee('Nothing here yet');
    expect($cart->count())->toBe(0);
});

test('the cart follows menu changes and blocks checkout for a dish that ran out', function () {
    $item = MenuItem::factory()->priced(50000)->create();
    app(Cart::class)->add($item->variants()->sole()->id, [], 2);

    $item->variants()->update(['price' => 60000]);
    $this->get(route('cart'))->assertSee('Rs 1,200')->assertSee('Go to checkout');

    $item->update(['is_sold_out' => true]);
    $this->get(route('cart'))->assertSee('is sold out')->assertDontSee('Go to checkout');

    $item->delete();
    $this->get(route('cart'))->assertSee('Nothing here yet');
    expect(app(Cart::class)->count())->toBe(0);
});

test('a dish outside its serving times can be ordered for later', function () {
    RestaurantSettings::factory()->create(['timezone' => 'Asia/Karachi']);
    $item = MenuItem::factory()->priced()->has(MenuItemSchedule::factory()->state(['weekday' => 1]), 'schedules')->create();
    $this->travelTo('2026-12-28 15:00'); // Monday, 8 pm in Karachi

    $this->get(route('menu.item', [$item->category, $item]))->assertSee('Not served right now')->assertSee('Add to order');
});

test('the number of cart queries does not grow with the cart', function () {
    $count = function (): int {
        app()->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('cart'))->assertOk();

        return count(DB::getQueryLog());
    };
    $add = fn () => app(Cart::class)->add(MenuItem::factory()->priced()->create()->variants()->sole()->id, [], 1);

    $add();
    $before = $count();
    $add();
    $add();

    expect($count())->toBe($before);
});
