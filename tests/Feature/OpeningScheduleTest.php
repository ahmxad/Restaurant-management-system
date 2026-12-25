<?php

use App\Models\HolidayClosure;
use App\Models\OpeningHour;
use App\Models\RestaurantSettings;
use App\Services\OpeningSchedule;
use Carbon\CarbonImmutable;

/** Monday 28 December 2026 in Karachi, five hours ahead of UTC. */
function karachiTime(string $time): CarbonImmutable
{
    return CarbonImmutable::parse($time, 'Asia/Karachi');
}

beforeEach(function () {
    RestaurantSettings::factory()->create(['timezone' => 'Asia/Karachi']);
    OpeningHour::factory()->create(['weekday' => 1, 'starts_at' => '17:00', 'ends_at' => '01:00']);
    OpeningHour::factory()->create(['weekday' => 3, 'starts_at' => '12:30', 'ends_at' => '23:00']);
});

test('the status follows the opening hours in the restaurant timezone', function (string $time, string $status) {
    $this->travelTo(karachiTime($time));

    expect(app(OpeningSchedule::class)->status())->toBe($status);
})->with([
    'before opening' => ['2026-12-28 16:59', 'Closed now, opens today at 5 pm'],
    'at opening' => ['2026-12-28 17:00', 'Open now until 1 am'],
    'after midnight' => ['2026-12-29 00:30', 'Open now until 1 am'],
    'at closing' => ['2026-12-29 01:00', 'Closed now, opens tomorrow at 12:30 pm'],
    'days ahead' => ['2026-12-31 10:00', 'Closed now, opens on Monday at 5 pm'],
]);

test('a closure cancels the windows that begin on its dates', function () {
    HolidayClosure::factory()->create(['starts_on' => '2026-12-28', 'ends_on' => '2026-12-28']);
    $schedule = app(OpeningSchedule::class);
    $this->travelTo(karachiTime('2026-12-28 18:00'));

    expect($schedule->isOpenAt(karachiTime('2026-12-28 18:00')))->toBeFalse()
        ->and($schedule->isOpenAt(karachiTime('2026-12-29 00:30')))->toBeFalse()
        ->and($schedule->status())->toBe('Closed now, opens on Wednesday at 12:30 pm');
});

test('a late night still finishes when the next day is a closure', function () {
    HolidayClosure::factory()->create(['starts_on' => '2026-12-29', 'ends_on' => '2026-12-29']);
    $this->travelTo(karachiTime('2026-12-29 00:30'));

    expect(app(OpeningSchedule::class)->status())->toBe('Open now until 1 am');
});

test('there is no status when no hours are set', function () {
    OpeningHour::query()->delete();

    expect(app(OpeningSchedule::class)->status())->toBeNull();
});

test('the week starts on Monday and marks closed days', function () {
    $this->travelTo(karachiTime('2026-12-30 10:00'));
    $week = app(OpeningSchedule::class)->week();

    expect($week[0])->toBe(['day' => 'Monday', 'hours' => ['5 pm to 1 am'], 'isToday' => false])
        ->and($week[1]['hours'])->toBe([])
        ->and($week[2]['isToday'])->toBeTrue();
});
