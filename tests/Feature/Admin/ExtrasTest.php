<?php

use App\Enums\Role;
use App\Models\AddOn;
use App\Models\AddOnGroup;
use App\Models\MenuItem;
use App\Models\User;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->create(['role' => Role::Manager])));

$row = fn (string $name, string $price, bool $available = true) => ['id' => null, 'name' => $name, 'price' => $price, 'is_available' => $available];

test('a group is saved with its rule, prices and order', function () use ($row) {
    Livewire::test('pages::admin.extras')
        ->call('create')
        ->set('name', 'On the side')
        ->set('min_selections', '1')
        ->set('max_selections', '')
        ->set('rows', [$row('Raita', '120.50'), $row('Chutney', '0')])
        ->call('save')
        ->assertHasNoErrors();

    $group = AddOnGroup::query()->sole();

    expect($group)->min_selections->toBe(1)->max_selections->toBeNull()
        ->and($group->addOns()->pluck('price', 'name')->all())->toBe(['Raita' => 12050, 'Chutney' => 0]);
});

test('editing a group changes the dishes that use it', function () {
    $group = AddOnGroup::factory()->has(AddOn::factory()->state(['name' => 'Raita', 'price' => 12000]))->create();
    $item = MenuItem::factory()->priced()->hasAttached($group, relationship: 'addOnGroups')->create();

    Livewire::test('pages::admin.extras')
        ->call('edit', $group->id)
        ->assertSet('rows.0.price', '120')
        ->set('rows.0.price', '135')
        ->call('save')
        ->assertHasNoErrors();

    $this->get(route('menu.item', [$item->category, $item]))->assertSee('Rs 135')->assertDontSee('Rs 120');
});

test('a rule guests could not follow is refused', function (string $min, string $max, string $error) use ($row) {
    Livewire::test('pages::admin.extras')
        ->call('create')
        ->set('name', 'Heat')
        ->set('min_selections', $min)
        ->set('max_selections', $max)
        ->set('rows', [$row('Mild', '0'), $row('Hot', '0', available: false)])
        ->call('save')
        ->assertHasErrors($error);

    expect(AddOnGroup::count())->toBe(0);
})->with([
    'most below fewest' => ['2', '1', 'max_selections'],
    'most of zero' => ['0', '0', 'max_selections'],
    'more than are available' => ['2', '2', 'min_selections'],
]);

test('deleting a group leaves its dishes on the menu', function () {
    $group = AddOnGroup::factory()->has(AddOn::factory())->create();
    $item = MenuItem::factory()->priced()->hasAttached($group, relationship: 'addOnGroups')->create();

    Livewire::test('pages::admin.extras')->call('delete', $group->id);

    expect(AddOn::count())->toBe(0);
    $this->get(route('menu.item', [$item->category, $item]))->assertOk();
});
