<?php

use App\Models\Faq;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;

test('the demo data can be seeded twice without duplicates or overwritten edits', function () {
    Storage::fake('public');
    $this->seed(DatabaseSeeder::class);

    $counts = [MenuCategory::count(), MenuItem::count(), Faq::count()];
    MenuItem::query()->where('slug', 'seekh-kebab')->update(['name' => 'House kebab']);

    $this->seed(DatabaseSeeder::class);

    expect([MenuCategory::count(), MenuItem::count(), Faq::count()])->toBe($counts)
        ->and(MenuItem::query()->where('slug', 'seekh-kebab')->value('name'))->toBe('House kebab')
        ->and(MenuItem::query()->visible()->count())->toBe($counts[1])
        ->and(User::count())->toBe(0);

    MenuItem::query()->whereNotNull('image_path')->pluck('image_path')
        ->each(fn (string $path) => Storage::disk('public')->assertExists($path));
});
