<?php

use App\Enums\DietaryLabel;
use App\Enums\ItemAvailability;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\MenuItemSchedule;
use App\Models\MenuItemVariant;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

$noon = fn () => CarbonImmutable::parse('2026-12-28 12:00', 'Asia/Karachi'); // Monday

test('an item without schedules is always available', function () use ($noon) {
    expect(MenuItem::factory()->priced()->create()->availabilityAt($noon()))->toBe(ItemAvailability::Available);
});

test('an item is sold out when marked so or when no variant is available', function () use ($noon) {
    $marked = MenuItem::factory()->priced()->create(['is_sold_out' => true]);
    $empty = MenuItem::factory()->has(MenuItemVariant::factory()->state(['is_available' => false]), 'variants')->create();

    expect($marked->availabilityAt($noon()))->toBe(ItemAvailability::SoldOut)
        ->and($empty->availabilityAt($noon()))->toBe(ItemAvailability::SoldOut);
});

test('a scheduled item is available only inside its window', function (string $time, ItemAvailability $expected) {
    $item = MenuItem::factory()->priced()
        ->has(MenuItemSchedule::factory()->state(['weekday' => 1, 'starts_at' => '22:00', 'ends_at' => '02:00']), 'schedules')
        ->create();

    expect($item->availabilityAt(CarbonImmutable::parse($time, 'Asia/Karachi')))->toBe($expected);
})->with([
    'before it starts' => ['2026-12-28 21:59', ItemAvailability::OutsideSchedule],
    'at the start' => ['2026-12-28 22:00', ItemAvailability::Available],
    'after midnight' => ['2026-12-29 01:59', ItemAvailability::Available],
    'at the end' => ['2026-12-29 02:00', ItemAvailability::OutsideSchedule],
    'same hours on another day' => ['2026-12-30 23:00', ItemAvailability::OutsideSchedule],
]);

test('the starting price ignores unavailable variants while others can be bought', function () {
    $item = MenuItem::factory()->create();
    $half = MenuItemVariant::factory()->for($item, 'item')->create(['price' => 50000, 'is_available' => false]);
    MenuItemVariant::factory()->for($item, 'item')->create(['price' => 90000]);

    expect($item->fresh()->startingPrice())->toBe(90000);

    $item->variants()->update(['is_available' => false]);

    expect($item->fresh()->startingPrice())->toBe($half->price);
});

test('guests only see active, priced items in active categories', function () {
    $shown = MenuItem::factory()->priced()->create();
    MenuItem::factory()->priced()->create(['is_active' => false]);
    MenuItem::factory()->create();
    MenuItem::factory()->priced()->for(MenuCategory::factory()->state(['is_active' => false]), 'category')->create();

    expect(MenuItem::query()->visible()->pluck('id')->all())->toBe([$shown->id])
        ->and(MenuCategory::query()->visible()->pluck('id')->all())->toBe([$shown->menu_category_id]);
});

test('dietary labels are stored as enums', function () {
    $item = MenuItem::factory()->create(['dietary_labels' => [DietaryLabel::Vegan]]);

    expect($item->fresh()->dietary_labels->all())->toBe([DietaryLabel::Vegan]);
});

test('the database rejects a negative price', function () {
    MenuItemVariant::factory()->create(['price' => -1]);
})->throws(QueryException::class);
