<?php

use App\Enums\Role;
use App\Models\Faq;
use App\Models\HolidayClosure;
use App\Models\OpeningHour;
use App\Models\RestaurantSettings;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->create(['role' => Role::Owner])));

$window = fn (array $days, string $from, string $until) => ['days' => $days, 'starts_at' => $from, 'ends_at' => $until];

test('saving hours replaces the week and updates the website', function () use ($window) {
    OpeningHour::factory()->create(['weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '10:00']);

    Livewire::test('pages::admin.hours')
        ->assertSet('windows', [$window(['1'], '09:00', '10:00')])
        ->set('windows', [$window(['1', '2'], '12:00', '15:00'), $window(['1'], '18:00', '02:00')])
        ->call('save')
        ->assertHasNoErrors();

    expect(OpeningHour::query()->orderBy('weekday')->orderBy('starts_at')->get()->map->only(['weekday', 'starts_at', 'ends_at'])->all())->toBe([
        ['weekday' => 1, 'starts_at' => '12:00:00', 'ends_at' => '15:00:00'],
        ['weekday' => 1, 'starts_at' => '18:00:00', 'ends_at' => '02:00:00'],
        ['weekday' => 2, 'starts_at' => '12:00:00', 'ends_at' => '15:00:00'],
    ]);
    $this->get(route('contact'))->assertSee('noon to 3 pm')->assertSee('6 pm to 2 am');
});

test('hours that overlap are refused and the old ones stay', function (array $windows) {
    OpeningHour::factory()->create();

    Livewire::test('pages::admin.hours')->set('windows', $windows)->call('save')->assertHasErrors('windows');

    expect(OpeningHour::count())->toBe(1);
})->with([
    'the same day' => [[$window(['1'], '12:00', '15:00'), $window(['1'], '14:00', '18:00')]],
    'the same start' => [[$window(['1'], '12:00', '15:00'), $window(['1'], '12:00', '13:00')]],
    'past midnight' => [[$window(['1'], '18:00', '03:00'), $window(['2'], '02:00', '04:00')]],
    'Saturday into Sunday' => [[$window(['6'], '18:00', '03:00'), $window(['0'], '02:00', '04:00')]],
]);

test('hours that only touch are accepted', function () use ($window) {
    Livewire::test('pages::admin.hours')
        ->set('windows', [$window(['6'], '18:00', '02:00'), $window(['0'], '02:00', '04:00'), $window(['3'], '00:00', '00:00')])
        ->call('save')
        ->assertHasNoErrors();

    expect(OpeningHour::count())->toBe(3);
});

test('closures are added, edited and deleted', function () {
    $page = Livewire::test('pages::admin.closures')
        ->call('create')
        ->set('reason', 'Eid holiday')->set('starts_on', '2027-03-10')->set('ends_on', '2027-03-09')
        ->call('save')
        ->assertHasErrors('ends_on')
        ->set('ends_on', '2027-03-12')
        ->call('save')
        ->assertHasNoErrors();

    $closure = HolidayClosure::query()->sole();
    $page->call('edit', $closure->id)->assertSet('ends_on', '2027-03-12')->set('reason', 'Eid')->call('save')->assertHasNoErrors();

    expect(HolidayClosure::query()->sole())->id->toBe($closure->id)->reason->toBe('Eid');

    $page->call('delete', $closure->id);
    expect(HolidayClosure::count())->toBe(0);
});

test('questions are added, hidden, ordered and deleted', function () {
    $first = Faq::factory()->create(['question' => 'First?', 'position' => 0]);

    $page = Livewire::test('pages::admin.questions')
        ->call('create')
        ->set('question', 'Second?')->set('answer', '')
        ->call('save')->assertHasErrors('answer')
        ->set('answer', 'Yes.')
        ->call('save')->assertHasNoErrors();
    $second = Faq::query()->where('question', 'Second?')->sole();

    $page->call('move', $second->id, true);
    $this->get(route('faq'))->assertSeeInOrder(['Second?', 'First?']);

    $page->call('edit', $second->id)->set('is_published', false)->call('save')->assertHasNoErrors();
    $page->call('delete', $first->id);
    $this->get(route('faq'))->assertDontSee('Second?')->assertDontSee('First?');
});

test('restaurant details and the logo are saved and shown', function () {
    Storage::fake('public');

    Livewire::test('pages::admin.settings')
        ->set('details.name', ' Koyla House ')
        ->set('details.tagline', '')
        ->set('details.timezone', 'Asia/Dubai')
        ->set('details.currency', 'AED')
        ->set('image', UploadedFile::fake()->image('logo.png', 400, 200))
        ->call('save')
        ->assertHasNoErrors();

    app()->forgetScopedInstances();
    $settings = RestaurantSettings::query()->sole();

    expect($settings)->name->toBe('Koyla House')->tagline->toBeNull()->timezone->toBe('Asia/Dubai')->currency->toBe('AED');
    $this->get(route('home'))->assertSee('Koyla House')->assertSee($settings->logoUrl());
});

test('invalid restaurant details are refused', function (string $field, string $value) {
    RestaurantSettings::factory()->create(['name' => 'Koyla House']);

    Livewire::test('pages::admin.settings')
        ->set("details.{$field}", $value)
        ->call('save')
        ->assertHasErrors("details.{$field}");
})->with([
    ['name', ''], ['email', 'nope'], ['phone', 'call me'], ['currency', 'rupees'], ['currency_symbol', ''], ['timezone', 'Mars/Base'],
]);

test('fields outside the form cannot be changed through it', function () {
    RestaurantSettings::factory()->create(['currency_decimals' => 2]);

    Livewire::test('pages::admin.settings')
        ->set('details.currency_decimals', '0')
        ->set('details.logo_path', '../secret')
        ->call('save')
        ->assertHasNoErrors();

    expect(RestaurantSettings::query()->sole())->currency_decimals->toBe(2)->logo_path->toBeNull();
});
