<?php

use App\Enums\DietaryLabel;
use App\Enums\SpiceLevel;
use App\Models\AddOn;
use App\Models\AddOnGroup;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\MenuItemSchedule;
use App\Models\MenuItemVariant;
use App\Models\RestaurantSettings;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

test('the menu shows visible items with their starting price', function () {
    RestaurantSettings::factory()->create(['currency_symbol' => 'Rs']);
    $category = MenuCategory::factory()->create(['name' => 'Tandoor breads']);
    $item = MenuItem::factory()->for($category, 'category')->create(['name' => 'Kulcha']);
    MenuItemVariant::factory()->for($item, 'item')->create(['price' => 125000]);
    MenuItemVariant::factory()->for($item, 'item')->create(['price' => 250000]);
    MenuItem::factory()->for($category, 'category')->priced()->create(['name' => 'Secret roti', 'is_active' => false]);

    $this->get(route('menu'))
        ->assertOk()
        ->assertSee('Tandoor breads')
        ->assertSee('Kulcha')
        ->assertSeeInOrder(['From', 'Rs 1,250'])
        ->assertDontSee('Secret roti');
});

test('a category page shows only that category', function () {
    [$first, $second] = MenuItem::factory()->priced()->count(2)->create();

    $this->get(route('menu.category', $first->category))->assertSee($first->name)->assertDontSee($second->name);
});

test('hidden and empty categories are not found', function () {
    $hidden = MenuCategory::factory()->create(['is_active' => false]);
    $hiddenItem = MenuItem::factory()->priced()->for($hidden, 'category')->create();
    $empty = MenuCategory::factory()->create();

    $this->get(route('menu.category', $hidden))->assertNotFound();
    $this->get(route('menu.category', $empty))->assertNotFound();
    $this->get(route('menu.item', [$hidden, $hiddenItem]))->assertNotFound();
});

test('search matches every word across name, description and category', function (string $search, bool $found) {
    $category = MenuCategory::factory()->create(['name' => 'Karahi']);
    MenuItem::factory()->priced()->for($category, 'category')->create(['name' => 'Desi murgh', 'description' => 'With green chilli']);

    $component = Livewire::test('pages::menu')->set('search', $search);

    $found ? $component->assertSee('Desi murgh') : $component->assertDontSee('Desi murgh')->assertSee('Nothing matches');
})->with([
    'name, any case' => ['MURGH', true],
    'description' => ['chilli', true],
    'category' => ['karahi', true],
    'words from different fields' => ['karahi chilli', true],
    'one word missing' => ['murgh biryani', false],
    'wildcards are literal' => ['%', false],
    'underscore is literal' => ['m_rgh', false],
    'backslash is literal' => ['\\', false],
]);

test('filters narrow the menu and can be cleared', function () {
    $vegan = MenuItem::factory()->priced()->create(['name' => 'Bhindi fry', 'dietary_labels' => [DietaryLabel::Vegan], 'spice_level' => SpiceLevel::Hot]);
    $vegetarian = MenuItem::factory()->priced()->create(['name' => 'Paneer tikka', 'dietary_labels' => [DietaryLabel::Vegetarian], 'spice_level' => SpiceLevel::Mild]);
    $meat = MenuItem::factory()->priced()->create(['name' => 'Lamb chops', 'is_sold_out' => true]);

    Livewire::test('pages::menu')
        ->set('diet', 'vegetarian')
        ->assertSee([$vegan->name, $vegetarian->name])->assertDontSee($meat->name)
        ->set('diet', 'vegan')
        ->assertSee($vegan->name)->assertDontSee($vegetarian->name)
        ->set('diet', '')->set('spice', '1')
        ->assertSee($vegetarian->name)->assertDontSee($vegan->name)
        ->set('spice', '')->set('availableOnly', true)
        ->assertSee([$vegan->name, $vegetarian->name])->assertDontSee($meat->name)
        ->call('clearFilters')
        ->assertSee([$vegan->name, $vegetarian->name, $meat->name]);
});

test('unknown filter values in the address are ignored', function () {
    $item = MenuItem::factory()->priced()->create();

    $this->get(route('menu', ['diet' => 'carnivore', 'spice' => '99', 'q' => ['array']]))->assertOk()->assertSee($item->name);
});

test('the number of menu queries does not grow with the menu', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('menu'))->assertOk();
        $this->app->forgetScopedInstances();

        return count(DB::getQueryLog());
    };
    MenuItem::factory()->priced()->create();
    $before = $count();
    MenuItem::factory()->priced()->count(6)->create();

    expect($count())->toBe($before);
});

test('an item page shows sizes, add-ons, rules and allergens', function () {
    RestaurantSettings::factory()->create(['currency_symbol' => 'Rs', 'phone' => '+92 311 0000000']);
    $item = MenuItem::factory()->create(['allergens' => ['dairy', 'nuts'], 'preparation_minutes' => 25]);
    MenuItemVariant::factory()->for($item, 'item')->create(['name' => 'Half kg', 'price' => 135000]);
    MenuItemVariant::factory()->for($item, 'item')->create(['name' => 'One kg', 'price' => 250000, 'is_available' => false, 'position' => 1]);
    $group = AddOnGroup::factory()->create(['name' => 'Pick a side', 'min_selections' => 1, 'max_selections' => 2]);
    AddOn::factory()->for($group, 'group')->create(['name' => 'Raita', 'price' => 12000]);
    AddOn::factory()->for($group, 'group')->create(['name' => 'Salad', 'price' => 0, 'position' => 1]);
    $item->addOnGroups()->attach($group);

    $this->get(route('menu.item', [$item->category, $item]))
        ->assertOk()
        ->assertSeeInOrder(['Half kg', 'Rs 1,350', 'One kg', 'Sold out', 'Rs 2,500'])
        ->assertSee('Call to order')
        ->assertSeeInOrder(['Pick a side', 'Choose 1 to 2', 'Raita', '+ Rs 120', 'Salad', 'No extra charge'])
        ->assertSee('Contains dairy and nuts.')
        ->assertSee('About 25 minutes');
});

test('an unavailable item is marked and offers no way to order', function () {
    RestaurantSettings::factory()->create(['timezone' => 'Asia/Karachi', 'phone' => '+92 311 0000000']);
    $soldOut = MenuItem::factory()->priced()->create(['is_sold_out' => true]);
    $lunch = MenuItem::factory()->priced()
        ->has(MenuItemSchedule::factory()->count(2)->sequence(['weekday' => 0], ['weekday' => 1]), 'schedules')
        ->create();
    $this->travelTo('2026-12-28 15:00'); // Monday, 8 pm in Karachi

    $this->get(route('menu.item', [$soldOut->category, $soldOut]))->assertSee('Sold out')->assertDontSee('Call to order');
    $this->get(route('menu.item', [$lunch->category, $lunch]))
        ->assertSee('Not served right now')
        ->assertSee('Monday and Sunday, noon to 3 pm')
        ->assertDontSee('Call to order');
});

test('an item is not found under another category', function () {
    $item = MenuItem::factory()->priced()->create();

    $this->get(route('menu.item', [MenuItem::factory()->priced()->create()->category, $item]))->assertNotFound();
});
