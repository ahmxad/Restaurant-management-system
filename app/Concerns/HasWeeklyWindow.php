<?php

namespace App\Concerns;

use Carbon\CarbonImmutable;

/**
 * A weekly time window. When it ends at or before its start time, it runs into the next day.
 *
 * @property int $weekday
 * @property string $starts_at
 * @property string $ends_at
 */
trait HasWeeklyWindow
{
    /**
     * Get the start and end of this window on the given date.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public function windowOn(CarbonImmutable $date): array
    {
        $start = $date->setTimeFromTimeString($this->starts_at);
        $end = $date->setTimeFromTimeString($this->ends_at);

        return [$start, $end->lessThanOrEqualTo($start) ? $end->addDay() : $end];
    }

    /**
     * Get the window that is running at the given moment, including one that began the day before.
     *
     * @return array{CarbonImmutable, CarbonImmutable}|null
     */
    public function windowAt(CarbonImmutable $moment): ?array
    {
        foreach ([$moment, $moment->subDay()] as $date) {
            if ($date->dayOfWeek !== $this->weekday) {
                continue;
            }

            [$start, $end] = $this->windowOn($date);

            if ($moment->greaterThanOrEqualTo($start) && $moment->lessThan($end)) {
                return [$start, $end];
            }
        }

        return null;
    }
}
