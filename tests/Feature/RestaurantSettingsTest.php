<?php

use App\Enums\Role;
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

test('the seeder creates demo staff only in the local environment', function (string $environment, int $accounts) {
    $this->app->detectEnvironment(fn () => $environment);

    $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->run();

    expect(User::count())->toBe($accounts);
})->with([
    'local' => ['local', count(Role::cases())],
    'production' => ['production', 0],
]);

test('the phone link keeps only dialable characters', function () {
    expect((new RestaurantSettings(['phone' => '+92 (300) 000-0000']))->phoneUri())->toBe('tel:+923000000000');
});

test('money is formatted from the smallest unit with the configured currency', function (int $amount, int $decimals, string $expected) {
    $settings = RestaurantSettings::factory()->make(['currency_symbol' => 'Rs', 'currency_decimals' => $decimals]);

    expect($settings->formatMoney($amount))->toBe($expected);
})->with([
    'whole amount' => [125000, 2, 'Rs 1,250'],
    'with a fraction' => [125005, 2, 'Rs 1,250.05'],
    'no decimals' => [1250, 0, 'Rs 1,250'],
    'negative' => [-50, 2, '-Rs 0.50'],
    'zero' => [0, 2, 'Rs 0'],
]);

test('a typed price converts to the smallest unit and back', function (string $typed, int $decimals, int $amount, string $shown) {
    $settings = RestaurantSettings::factory()->make(['currency_decimals' => $decimals]);

    expect($typed)->toMatch($settings->pricePattern())
        ->and($settings->parseMoney($typed))->toBe($amount)
        ->and($settings->moneyInput($amount))->toBe($shown);
})->with([
    'whole' => ['1250', 2, 125000, '1250'],
    'one decimal' => ['1250.5', 2, 125050, '1250.50'],
    'a value floats get wrong' => ['1.15', 2, 115, '1.15'],
    'leading zero in the fraction' => ['0.05', 2, 5, '0.05'],
    'no decimals' => ['1250', 0, 1250, '1250'],
    'three decimals' => ['2.5', 3, 2500, '2.500'],
]);

test('a price that is not a plain positive number is refused', function (string $typed, int $decimals) {
    expect($typed)->not->toMatch(RestaurantSettings::factory()->make(['currency_decimals' => $decimals])->pricePattern());
})->with([
    ['-5', 2], ['1,250', 2], ['1.255', 2], ['1e3', 2], ['.5', 2], ['5.', 2], ['12345678', 2], ["5\n", 2], ['5.0', 0],
]);
