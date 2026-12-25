<?php

namespace App\Services;

use App\Models\HolidayClosure;
use App\Models\OpeningHour;
use App\Models\RestaurantSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Answers when the restaurant is open, from the weekly hours and holiday closures.
 * A closure cancels the windows that begin on its dates, so a late night before it still finishes.
 */
class OpeningSchedule
{
    // shortcut: fixed ordering times, move them to settings when a restaurant needs others.
    private const int SLOT_MINUTES = 30;

    private const int SLOT_LEAD_MINUTES = 30;

    private const int SLOT_DAYS_AHEAD = 2;

    /** @var Collection<int, OpeningHour>|null */
    private ?Collection $hours = null;

    /** @var Collection<int, HolidayClosure>|null */
    private ?Collection $closures = null;

    public function __construct(private readonly RestaurantSettings $settings) {}

    /**
     * Get the current time where the restaurant is.
     */
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now($this->settings->timezone);
    }

    public function isOpenAt(CarbonImmutable $moment): bool
    {
        return $this->windowAt($moment) !== null;
    }

    /**
     * Get the opening window running at the given moment.
     *
     * @return array{CarbonImmutable, CarbonImmutable}|null
     */
    public function windowAt(CarbonImmutable $moment): ?array
    {
        foreach ($this->hours() as $hour) {
            $window = $hour->windowAt($moment);

            if ($window !== null && $this->closureOn($window[0]) === null) {
                return $window;
            }
        }

        return null;
    }

    /**
     * Get the next moment the restaurant opens, looking up to 60 days ahead.
     */
    public function nextOpeningAfter(CarbonImmutable $moment): ?CarbonImmutable
    {
        if ($this->hours()->isEmpty()) {
            return null;
        }

        for ($day = 0; $day <= 60; $day++) {
            $date = $moment->addDays($day);

            if ($this->closureOn($date) !== null) {
                continue;
            }

            $start = $this->hours()
                ->where('weekday', $date->dayOfWeek)
                ->map(fn (OpeningHour $hour) => $hour->windowOn($date)[0])
                ->filter(fn (CarbonImmutable $start) => $start->greaterThan($moment))
                ->min();

            if ($start !== null) {
                return $start;
            }
        }

        return null;
    }

    /**
     * List the times an order can be scheduled for, from soon until two days ahead.
     *
     * @return array<int, CarbonImmutable> Keyed by Unix time
     */
    public function slots(): array
    {
        $slots = [];

        // Yesterday is included because its late window may still be running.
        for ($day = -1; $day <= self::SLOT_DAYS_AHEAD; $day++) {
            $slots += $this->timesOn($this->now()->addDays($day));
        }

        ksort($slots);

        return $slots;
    }

    /**
     * List the times a visit of this length can start in the opening windows of a date.
     *
     * @return array<int, CarbonImmutable> Keyed by Unix time
     */
    public function reservationTimes(CarbonImmutable $date, int $minutes): array
    {
        return $this->timesOn($date, $minutes);
    }

    /**
     * @param  int  $minutes  How long before closing the last time has to be
     * @return array<int, CarbonImmutable>
     */
    private function timesOn(CarbonImmutable $date, int $minutes = 1): array
    {
        if ($this->closureOn($date) !== null) {
            return [];
        }

        $earliest = $this->now()->addMinutes(self::SLOT_LEAD_MINUTES);
        $times = [];

        foreach ($this->hours()->where('weekday', $date->dayOfWeek) as $hour) {
            [$time, $end] = $hour->windowOn($date);

            for (; $time->addMinutes($minutes)->lessThanOrEqualTo($end); $time = $time->addMinutes(self::SLOT_MINUTES)) {
                if ($time->greaterThanOrEqualTo($earliest)) {
                    $times[$time->getTimestamp()] = $time;
                }
            }
        }

        ksort($times);

        return $times;
    }

    /**
     * Describe the current state for guests, or nothing when no hours are set.
     */
    public function status(): ?string
    {
        $now = $this->now();

        if ($window = $this->windowAt($now)) {
            return 'Open now until '.self::formatTime($window[1]);
        }

        $next = $this->nextOpeningAfter($now);

        if ($next === null) {
            return null;
        }

        $day = match (true) {
            $next->isSameDay($now) => 'today',
            $next->isSameDay($now->addDay()) => 'tomorrow',
            $next->lessThan($now->addDays(7)->startOfDay()) => 'on '.$next->format('l'),
            default => 'on '.$next->format('j F'),
        };

        return "Closed now, opens {$day} at ".self::formatTime($next);
    }

    /**
     * List the week from Monday with readable hours for each day.
     *
     * @return list<array{day: string, hours: list<string>, isToday: bool}>
     */
    public function week(): array
    {
        $now = $this->now();
        $week = [];

        for ($offset = 0; $offset < 7; $offset++) {
            $date = $now->startOfWeek(CarbonImmutable::MONDAY)->addDays($offset);

            $week[] = [
                'day' => $date->format('l'),
                'hours' => array_values($this->hours()
                    ->where('weekday', $date->dayOfWeek)
                    ->map(fn (OpeningHour $hour) => $hour->label())
                    ->all()),
                'isToday' => $date->isSameDay($now),
            ];
        }

        return $week;
    }

    /**
     * Get closures that are running or begin within the next 60 days.
     *
     * @return Collection<int, HolidayClosure>
     */
    public function upcomingClosures(): Collection
    {
        $limit = $this->now()->addDays(60)->toDateString();

        return $this->closures()->filter(fn (HolidayClosure $closure) => $closure->starts_on->toDateString() <= $limit);
    }

    private function closureOn(CarbonImmutable $date): ?HolidayClosure
    {
        return $this->closures()->first(fn (HolidayClosure $closure) => $closure->covers($date));
    }

    public static function formatTime(CarbonImmutable $moment): string
    {
        return match ($moment->format('H:i')) {
            '00:00' => 'midnight',
            '12:00' => 'noon',
            default => $moment->format($moment->minute === 0 ? 'g a' : 'g:i a'),
        };
    }

    /**
     * @return Collection<int, OpeningHour>
     */
    private function hours(): Collection
    {
        return $this->hours ??= OpeningHour::query()->orderBy('starts_at')->get();
    }

    /**
     * @return Collection<int, HolidayClosure>
     */
    private function closures(): Collection
    {
        // Yesterday is included because its late window may still be running.
        return $this->closures ??= HolidayClosure::query()
            ->where('ends_on', '>=', $this->now()->subDay()->toDateString())
            ->orderBy('starts_on')
            ->get();
    }
}
