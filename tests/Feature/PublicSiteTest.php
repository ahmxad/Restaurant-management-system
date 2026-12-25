<?php

use App\Models\RestaurantSettings;
use Illuminate\Support\Facades\DB;

test('the home page shows the restaurant details from settings', function () {
    RestaurantSettings::factory()->create([
        'name' => 'Koyla House',
        'city' => 'Lahore',
        'address_line' => 'Ember Road',
        'phone' => '+92 311 0000000',
        'email' => 'table@koyla.example',
    ]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Koyla House')
        ->assertSee('Find the grill in Lahore')
        ->assertSee('Ember Road, Lahore')
        ->assertSee('href="tel:+923110000000"', escape: false)
        ->assertSee('mailto:table@koyla.example', escape: false);
});

test('the home page leaves out contact details that are not set', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee(config('app.name'))
        ->assertDontSee('href="tel:', escape: false)
        ->assertDontSee('mailto:', escape: false);
});

test('settings are escaped in the page', function () {
    RestaurantSettings::factory()->create(['name' => '<script>alert(1)</script>']);

    $this->get(route('home'))->assertDontSee('<script>alert(1)</script>', escape: false);
});

test('the footer discloses that the restaurant is fictional', function () {
    RestaurantSettings::factory()->create(['name' => 'Koyla House']);

    $this->get(route('home'))->assertSee('Koyla House is a fictional restaurant.');
});

test('every link on the home page leads somewhere', function () {
    RestaurantSettings::factory()->create();
    $html = $this->get(route('home'))->getContent();

    preg_match_all('/<a[^>]+href="([^"]+)"/', $html, $matches);
    $links = collect($matches[1])->unique()->reject(fn (string $url) => str($url)->startsWith(['tel:', 'mailto:']));

    expect($links)->not->toBeEmpty();

    foreach ($links as $url) {
        $fragment = parse_url($url, PHP_URL_FRAGMENT);

        if (! str_starts_with($url, '#')) {
            $this->get(strtok($url, '#'))->assertOk();
        }

        if ($fragment) {
            expect($html)->toContain('id="'.$fragment.'"');
        }
    }
});

test('every photo on the home page exists in the repository', function () {
    preg_match_all('#/(images/site/[\w-]+\.webp)#', $this->get(route('home'))->getContent(), $matches);

    expect($matches[1])->not->toBeEmpty()
        ->each(fn ($path) => $path->and(public_path($path->value))->toBeFile());
});

test('the page reads settings from the database once', function () {
    RestaurantSettings::factory()->create();
    DB::enableQueryLog();

    $this->get(route('home'))->assertOk();

    expect(collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'restaurant_settings')))
        ->toHaveCount(1);
});

test('the design system page is closed in production', function () {
    $this->get(route('design-system'))->assertOk();

    $this->app->detectEnvironment(fn () => 'production');

    $this->get(route('design-system'))->assertNotFound();
});

test('the sign-in page carries the restaurant name', function () {
    RestaurantSettings::factory()->create(['name' => 'Koyla House']);

    $this->get(route('login'))->assertOk()->assertSee('Koyla House');
});
