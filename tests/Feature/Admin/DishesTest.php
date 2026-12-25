<?php

use App\Enums\Allergen;
use App\Enums\DietaryLabel;
use App\Enums\Role;
use App\Enums\SpiceLevel;
use App\Models\AddOnGroup;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\MenuItemSchedule;
use App\Models\MenuItemVariant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->create(['role' => Role::Manager]));
});

$row = fn (string $name, string $price, ?int $id = null, bool $available = true) => [
    'id' => $id, 'name' => $name, 'price' => $price, 'is_available' => $available,
];

test('a dish saved with everything appears on the website', function () use ($row) {
    $category = MenuCategory::factory()->create(['slug' => 'bbq']);
    MenuItem::factory()->for($category, 'category')->create(['position' => 7]);
    [$heat, $sides] = AddOnGroup::factory()->count(2)->create()->all();

    Livewire::test('pages::admin.dish-form')
        ->set('name', 'Lamb chops')
        ->set('menu_category_id', (string) $category->id)
        ->set('description', 'Charred at the edges.')
        ->set('spice_level', '3')
        ->set('preparation_minutes', '25')
        ->set('dietary_labels', ['vegan'])
        ->set('allergens', ['dairy', 'nuts'])
        ->set('image', UploadedFile::fake()->image('chops.png', 900, 600))
        ->set('rows', [$row('Half', '1250.50'), $row('Full', '2400', available: false)])
        ->set('groupToAdd', (string) $sides->id)
        ->set('groupToAdd', (string) $heat->id)
        ->set('windows', [['days' => ['5', '6'], 'starts_at' => '18:00', 'ends_at' => '01:00']])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.dishes', ['category' => $category->id]));

    $item = MenuItem::query()->where('slug', 'lamb-chops')->sole();

    expect($item)
        ->position->toBe(8)
        ->spice_level->toBe(SpiceLevel::Hot)
        ->preparation_minutes->toBe(25)
        ->and($item->dietary_labels->all())->toBe([DietaryLabel::Vegan])
        ->and($item->allergens->all())->toBe([Allergen::Dairy, Allergen::Nuts])
        ->and($item->variants()->get()->map->only(['name', 'price', 'is_available'])->all())->toBe([
            ['name' => 'Half', 'price' => 125050, 'is_available' => true],
            ['name' => 'Full', 'price' => 240000, 'is_available' => false],
        ])
        ->and($item->addOnGroups()->pluck('add_on_groups.id')->all())->toBe([$sides->id, $heat->id])
        ->and($item->schedules()->get()->map->only(['weekday', 'starts_at', 'ends_at'])->all())->toBe([
            ['weekday' => 5, 'starts_at' => '18:00:00', 'ends_at' => '01:00:00'],
            ['weekday' => 6, 'starts_at' => '18:00:00', 'ends_at' => '01:00:00'],
        ]);

    $this->get(route('menu.item', ['bbq', 'lamb-chops']))
        ->assertOk()
        ->assertSee('Rs 1,250.50')
        ->assertSee('Charred at the edges.')
        ->assertSee($item->imageUrl());
});

test('opening and saving a dish without edits changes nothing', function () {
    $item = MenuItem::factory()
        ->has(MenuItemVariant::factory()->count(2)->sequence(['name' => 'Half', 'price' => 69005, 'position' => 0], ['name' => 'Full', 'position' => 1, 'is_available' => false]), 'variants')
        ->has(MenuItemSchedule::factory()->count(2)->sequence(['weekday' => 0], ['weekday' => 3, 'starts_at' => '20:00', 'ends_at' => '02:00']), 'schedules')
        ->hasAttached(AddOnGroup::factory()->state(['name' => 'A']), ['position' => 1], 'addOnGroups')
        ->hasAttached(AddOnGroup::factory()->state(['name' => 'Z']), ['position' => 0], 'addOnGroups')
        ->create(['spice_level' => SpiceLevel::Mild, 'allergens' => [Allergen::Egg], 'position' => 3, 'image_path' => 'menu/demo.webp']);

    $snapshot = function () use ($item): array {
        $fresh = MenuItem::query()->with(['variants', 'schedules', 'addOnGroups'])->findOrFail($item->id);

        return [
            collect($fresh->getAttributes())->except('updated_at')->all(),
            $fresh->variants->map->only(['id', 'name', 'price', 'is_available', 'position'])->all(),
            $fresh->schedules->map->only(['weekday', 'starts_at', 'ends_at'])->all(),
            $fresh->addOnGroups->pluck('name')->all(),
        ];
    };
    $before = $snapshot();

    Livewire::test('pages::admin.dish-form', ['item' => $item->fresh()])->call('save')->assertHasNoErrors();

    expect($snapshot())->toBe($before);
});

test('sizes keep their identity when renamed, swapped, reordered and removed', function () use ($row) {
    $item = MenuItem::factory()->create();
    [$half, $full, $family] = MenuItemVariant::factory()->for($item, 'item')->count(3)
        ->sequence(['name' => 'Half'], ['name' => 'Full'], ['name' => 'Family'])->create()->all();

    Livewire::test('pages::admin.dish-form', ['item' => $item->fresh()])
        ->set('rows', [$row('Half', '900', $full->id), $row('Full', '1700', $half->id), $row('Single', '500')])
        ->call('moveRowUp', 'rows', 2)
        ->call('save')
        ->assertHasNoErrors();

    expect($item->variants()->pluck('id', 'name')->all())->toMatchArray(['Half' => $full->id, 'Full' => $half->id])
        ->and($item->variants()->pluck('name')->all())->toBe(['Half', 'Single', 'Full'])
        ->and(MenuItemVariant::query()->find($family->id))->toBeNull();
});

test('a size that belongs to another dish cannot be changed', function () use ($row) {
    $other = MenuItemVariant::factory()->create(['name' => 'Theirs', 'price' => 100]);
    $item = MenuItem::factory()->priced()->create();

    Livewire::test('pages::admin.dish-form', ['item' => $item->fresh()])
        ->set('rows', [$row('Mine', '5', $other->id)])
        ->call('save');

    expect($other->fresh())->name->toBe('Theirs')->price->toBe(100)->menu_item_id->toBe($other->menu_item_id)
        ->and($item->variants()->pluck('name')->all())->toBe(['Mine']);
});

test('invalid dishes are refused and nothing is saved', function (string $field, mixed $value, string $error) use ($row) {
    $category = MenuCategory::factory()->create();

    Livewire::test('pages::admin.dish-form')
        ->set('name', 'Lamb chops')
        ->set('menu_category_id', (string) $category->id)
        ->set('rows', [$row('Half', '500')])
        ->set($field, $value)
        ->call('save')
        ->assertHasErrors($error);

    expect(MenuItem::count())->toBe(0);
})->with([
    'no name' => ['name', ' ', 'name'],
    'a long name' => ['name', str_repeat('a', 101), 'name'],
    'no category' => ['menu_category_id', '', 'menu_category_id'],
    'an unknown category' => ['menu_category_id', '999999', 'menu_category_id'],
    'an unknown spice level' => ['spice_level', '9', 'spice_level'],
    'no preparation time' => ['preparation_minutes', '0', 'preparation_minutes'],
    'an unknown allergen' => ['allergens', ['soap'], 'allergens.0'],
    'an unknown group' => ['groupIds', [999999], 'groupIds.0'],
    'no sizes' => ['rows', [], 'rows'],
    'a negative price' => ['rows', [$row('Half', '-5')], 'rows.0.price'],
    'a price in words' => ['rows', [$row('Half', 'free')], 'rows.0.price'],
    'three decimals' => ['rows', [$row('Half', '1.255')], 'rows.0.price'],
    'no price' => ['rows', [$row('Half', '')], 'rows.0.price'],
    'the same size twice' => ['rows', [$row('Half', '5'), $row(' half ', '6')], 'rows.1.name'],
    'hours without a day' => ['windows', [['days' => [], 'starts_at' => '10:00', 'ends_at' => '12:00']], 'windows.0.days'],
    'hours without an end' => ['windows', [['days' => ['1'], 'starts_at' => '10:00', 'ends_at' => '']], 'windows.0.ends_at'],
]);

test('uploads that are not small pictures are refused', function (Closure $file) {
    Livewire::test('pages::admin.dish-form')
        ->set('image', $file())
        ->assertHasErrors('image');

    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'a document' => fn () => UploadedFile::fake()->create('menu.pdf', 100, 'application/pdf'),
    'a vector image' => fn () => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
    'an animated format' => fn () => UploadedFile::fake()->image('dish.gif', 400, 400),
    'too heavy' => fn () => UploadedFile::fake()->image('dish.jpg', 400, 400)->size(2049),
    'too narrow' => fn () => UploadedFile::fake()->image('dish.jpg', 199, 400),
    'too many pixels' => fn () => UploadedFile::fake()->image('dish.png', 4097, 10),
]);

test('a replaced or removed photo is deleted from the disk', function () {
    $item = MenuItem::factory()->priced()->create();
    $upload = fn () => UploadedFile::fake()->image('dish.jpg', 600, 400);

    Livewire::test('pages::admin.dish-form', ['item' => $item->fresh()])->set('image', $upload())->call('save')->assertHasNoErrors();
    $first = $item->refresh()->image_path;

    Livewire::test('pages::admin.dish-form', ['item' => $item->fresh()])->set('image', $upload())->call('save')->assertHasNoErrors();
    expect($item->refresh()->image_path)->not->toBe($first)
        ->and(Storage::disk('public')->allFiles())->toHaveCount(2);

    Livewire::test('pages::admin.dish-form', ['item' => $item->fresh()])->set('removeImage', true)->call('save')->assertHasNoErrors();
    expect($item->refresh()->image_path)->toBeNull()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('a dish that changes category goes to the end of the new one', function () {
    $item = MenuItem::factory()->priced()->create(['position' => 0]);
    $target = MenuItem::factory()->create(['position' => 5]);

    Livewire::test('pages::admin.dish-form', ['item' => $item->fresh()])
        ->set('menu_category_id', (string) $target->menu_category_id)
        ->call('save')
        ->assertHasNoErrors();

    expect($item->fresh())->menu_category_id->toBe($target->menu_category_id)->position->toBe(6);
});

test('deleting a dish removes its sizes and its page', function () {
    $item = MenuItem::factory()->priced()->create();
    $url = route('menu.item', [$item->category, $item]);
    $this->get($url)->assertOk();

    Livewire::test('pages::admin.dish-form', ['item' => $item->fresh()])->call('delete')->assertRedirect(route('admin.dishes'));

    $this->get($url)->assertNotFound();
    expect(MenuItemVariant::count())->toBe(0);
});

test('marking a dish sold out shows on the website at once', function () {
    $item = MenuItem::factory()->priced()->create();
    $page = Livewire::test('pages::admin.dishes')->call('setSoldOut', $item->id, true);

    $this->get(route('menu'))->assertSee('Sold out');

    $page->call('setSoldOut', $item->id, false);
    $this->get(route('menu'))->assertDontSee('Sold out');
});

test('the list filters by words and category, and moves dishes inside their category', function () {
    $grill = MenuCategory::factory()->create();
    [$first, $second] = MenuItem::factory()->for($grill, 'category')->count(2)
        ->sequence(['name' => 'Seekh kebab', 'position' => 0], ['name' => 'Boti', 'position' => 1])->create()->all();
    $other = MenuItem::factory()->create(['name' => 'Kheer', 'position' => 0]);

    Livewire::test('pages::admin.dishes')
        ->assertSee(['Seekh kebab', 'Boti', 'Kheer'])
        ->set('search', 'kebab')->assertSee('Seekh kebab')->assertDontSee('Boti')
        ->set('search', '')->set('category', (string) $grill->id)->assertSee('Boti')->assertDontSee('Kheer')
        ->call('move', $second->id, true)
        ->assertSeeInOrder(['Boti', 'Seekh kebab']);

    expect($other->fresh()->position)->toBe(0);
});
