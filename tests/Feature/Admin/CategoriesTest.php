<?php

use App\Enums\Role;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->create(['role' => Role::Manager]));
});

test('a new category goes to the end of the menu with its own address', function () {
    MenuCategory::factory()->create(['slug' => 'bbq', 'position' => 4]);

    Livewire::test('pages::admin.categories')
        ->call('create')
        ->set('name', '  BBQ ')
        ->set('description', '   ')
        ->set('image', UploadedFile::fake()->image('coals.jpg', 800, 600))
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showForm', false);

    $category = MenuCategory::query()->where('slug', 'bbq-2')->sole();

    expect($category)->name->toBe('BBQ')->description->toBeNull()->position->toBe(5);
    Storage::disk('public')->assertExists($category->image_path);
});

test('renaming a category keeps its address and photo', function () {
    $category = MenuCategory::factory()->create(['slug' => 'karahi', 'image_path' => 'menu/chicken-karahi.webp']);

    Livewire::test('pages::admin.categories')
        ->call('edit', $category->id)
        ->set('name', 'Iron pan')
        ->set('is_active', false)
        ->call('save')
        ->assertHasNoErrors();

    expect($category->fresh())
        ->name->toBe('Iron pan')
        ->slug->toBe('karahi')
        ->image_path->toBe('menu/chicken-karahi.webp')
        ->is_active->toBeFalse();
});

test('a category needs a name', function () {
    Livewire::test('pages::admin.categories')->call('create')->set('name', '   ')->call('save')->assertHasErrors(['name' => 'required']);

    expect(MenuCategory::count())->toBe(0);
});

test('a category with dishes cannot be deleted', function () {
    $item = MenuItem::factory()->create();
    $empty = MenuCategory::factory()->create();

    Livewire::test('pages::admin.categories')
        ->call('delete', $item->menu_category_id)
        ->call('delete', $empty->id);

    expect(MenuCategory::query()->pluck('id')->all())->toBe([$item->menu_category_id]);
});

test('categories move one place and stay put at the ends', function () {
    // Equal positions, as older rows may have, must still sort out.
    [$a, $b, $c] = MenuCategory::factory()->count(3)->sequence(['name' => 'A'], ['name' => 'B'], ['name' => 'C'])->create()->all();
    $order = fn () => MenuCategory::query()->orderBy('position')->orderBy('name')->pluck('name')->implode('');

    $page = Livewire::test('pages::admin.categories')->call('move', $c->id, true);
    expect($order())->toBe('ACB');

    $page->call('move', $a->id, true)->call('move', $b->id, false);
    expect($order())->toBe('ACB');

    $page->call('move', $a->id, false);
    expect($order())->toBe('CAB');
});
