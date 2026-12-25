<?php

use App\Models\Faq;
use App\Models\HolidayClosure;
use App\Models\MenuItem;
use App\Models\OpeningHour;
use App\Models\RestaurantSettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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

test('every internal link on the public site leads somewhere', function () {
    Storage::fake('public');
    $this->seed(DatabaseSeeder::class);

    $queue = collect([route('home')]);
    $pages = [];
    $fragments = [];

    while ($url = $queue->shift()) {
        $page = strtok($url, '#');

        if (! isset($pages[$page])) {
            $pages[$page] = $this->get($page)->assertOk()->getContent();
            preg_match_all('/<a[^>]+href="([^"]+)"/', $pages[$page], $matches);

            foreach (array_unique($matches[1]) as $link) {
                if (! str_starts_with($link, 'tel:') && ! str_starts_with($link, 'mailto:')) {
                    $queue->push(str_starts_with($link, '#') ? $page.$link : $link);
                }
            }
        }

        if ($fragment = parse_url($url, PHP_URL_FRAGMENT)) {
            $fragments[$url] = [$page, $fragment];
        }
    }

    foreach ($fragments as [$page, $fragment]) {
        expect($pages[$page])->toContain('id="'.$fragment.'"');
    }

    expect($pages)->toHaveKeys([
        route('menu'), route('menu.category', 'bbq'), route('menu.item', ['bbq', 'seekh-kebab']),
        route('about'), route('gallery'), route('contact'), route('faq'), route('privacy'), route('terms'),
    ]);
});

test('public pages work before any content exists', function (string $route) {
    $this->get(route($route))->assertOk();
})->with(['home', 'menu', 'about', 'gallery', 'contact', 'faq', 'privacy', 'terms']);

test('pages carry their own title, description and share image', function () {
    RestaurantSettings::factory()->create(['name' => 'Koyla House', 'tagline' => null]);
    $item = MenuItem::factory()->priced()->create(['name' => 'Test boti', 'description' => 'Charred cubes.', 'image_path' => 'menu/boti.webp']);

    $this->get(route('menu.item', [$item->category, $item]))
        ->assertSee('Test boti | Koyla House')
        ->assertSee('<meta name="description" content="Charred cubes.">', escape: false)
        ->assertSee('<meta property="og:image" content="'.$item->imageUrl().'">', escape: false);
});

test('the contact page shows hours and upcoming closures', function () {
    RestaurantSettings::factory()->create(['timezone' => 'Asia/Karachi', 'pickup_note' => 'Wait by the coals.']);
    OpeningHour::factory()->create(['weekday' => 1, 'starts_at' => '17:00', 'ends_at' => '00:00']);
    HolidayClosure::factory()->create(['reason' => 'Eid holiday', 'starts_on' => '2026-12-29', 'ends_on' => '2026-12-30']);
    HolidayClosure::factory()->create(['reason' => 'Old closure', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-02']);
    $this->travelTo('2026-12-25 12:00');

    $this->get(route('contact'))
        ->assertSee('5 pm to midnight')
        ->assertSeeInOrder(['Eid holiday', '29 December', 'to 30 December'])
        ->assertDontSee('Old closure')
        ->assertSee('Wait by the coals.')
        ->assertDontSee('Delivery');
});

test('unpublished questions stay hidden', function () {
    Faq::factory()->create(['question' => 'Is this shown?']);
    Faq::factory()->create(['question' => 'Is this hidden?', 'is_published' => false]);

    $this->get(route('faq'))->assertSee('Is this shown?')->assertDontSee('Is this hidden?');
});

test('error pages render without touching the database', function (string $code) {
    DB::enableQueryLog();

    expect(view('errors.'.$code)->render())->toContain('Error '.$code)
        ->and(DB::getQueryLog())->toBeEmpty();
})->with(['403', '404', '419', '429', '500', '503']);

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
