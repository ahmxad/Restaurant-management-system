<?php

use App\Models\RestaurantSettings;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RestaurantSettingsSeeder;
use Illuminate\Database\UniqueConstraintViolationException;

test('settings fall back to the application name when none are saved', function () {
    config(['app.name' => 'Fallback Grill']);

    expect(RestaurantSettings::current())
        ->exists->toBeFalse()
        ->name->toBe('Fallback Grill')
        ->fullAddress()->toBe('');
});

test('the database accepts only one settings row', function () {
    RestaurantSettings::factory()->create();

    RestaurantSettings::factory()->create();
})->throws(UniqueConstraintViolationException::class);

test('seeding again keeps settings that were changed', function () {
    $this->seed(RestaurantSettingsSeeder::class);
    RestaurantSettings::current()->update(['name' => 'Renamed Grill']);

    $this->seed(RestaurantSettingsSeeder::class);

    expect(RestaurantSettings::current()->name)->toBe('Renamed Grill');
});

test('the seeder creates its test account only in the local environment', function (string $environment, int $accounts) {
    $this->app->detectEnvironment(fn () => $environment);

    $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->run();

    expect(User::count())->toBe($accounts);
})->with([
    'local' => ['local', 1],
    'production' => ['production', 0],
]);

test('the phone link keeps only dialable characters', function () {
    expect((new RestaurantSettings(['phone' => '+92 (300) 000-0000']))->phoneUri())->toBe('tel:+923000000000');
});
