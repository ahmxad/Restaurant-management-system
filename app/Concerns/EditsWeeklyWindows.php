<?php

namespace App\Concerns;

use App\Models\MenuItemSchedule;
use App\Models\OpeningHour;
use Illuminate\Validation\ValidationException;

/**
 * A form list of weekly times, each for one or more days. Saved as one record per day.
 */
trait EditsWeeklyWindows
{
    use EditsLists;

    /** @var list<array{days: list<string>, starts_at: string, ends_at: string}> */
    public array $windows = [];

    public function addWindow(): void
    {
        $this->windows[] = ['days' => [], 'starts_at' => '', 'ends_at' => ''];
    }

    /**
     * Fill the form, with days that share the same hours on one row.
     *
     * @param  iterable<OpeningHour|MenuItemSchedule>  $records
     */
    protected function fillWindows(iterable $records): void
    {
        $windows = [];

        foreach ($records as $record) {
            [$start, $end] = [substr($record->starts_at, 0, 5), substr($record->ends_at, 0, 5)];

            $windows["{$start}-{$end}"] ??= ['days' => [], 'starts_at' => $start, 'ends_at' => $end];
            $windows["{$start}-{$end}"]['days'][] = (string) $record->weekday;
        }

        $this->windows = array_values($windows);
    }

    /**
     * @return array<string, list<string>>
     */
    protected function windowRules(): array
    {
        return [
            'windows' => ['array', 'max:21'],
            'windows.*.days' => ['required', 'array', 'max:7'],
            'windows.*.days.*' => ['integer', 'between:0,6'],
            'windows.*.starts_at' => ['required', 'date_format:H:i'],
            'windows.*.ends_at' => ['required', 'date_format:H:i'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function windowMessages(): array
    {
        return [
            'windows.*.days.required' => 'Choose at least one day.',
            'windows.*.starts_at' => 'Enter a start time.',
            'windows.*.ends_at' => 'Enter an end time.',
        ];
    }

    /**
     * Turn validated windows into one record per day, and refuse times that overlap.
     *
     * @param  array<int, array{days: list<string>, starts_at: string, ends_at: string}>  $windows
     * @return list<array{weekday: int, starts_at: string, ends_at: string}>
     *
     * @throws ValidationException
     */
    protected function windowRecords(array $windows): array
    {
        $day = 24 * 60;
        $records = [];
        $spans = [];

        foreach ($windows as $window) {
            [$start, $end] = array_map(
                fn (string $time): int => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3),
                [$window['starts_at'], $window['ends_at']],
            );

            foreach (array_unique(array_map(intval(...), $window['days'])) as $weekday) {
                $records[] = ['weekday' => $weekday, 'starts_at' => $window['starts_at'], 'ends_at' => $window['ends_at']];

                // Minutes since Sunday midnight. An end at or before the start is on the next day.
                $spans[] = [$weekday * $day + $start, $weekday * $day + $end + ($end <= $start ? $day : 0)];
            }
        }

        sort($spans);

        foreach ($spans as $index => [, $end]) {
            // The last window of the week is followed by the first one of the next week.
            $next = $spans[$index + 1][0] ?? $spans[0][0] + 7 * $day;

            if ($end > $next) {
                throw ValidationException::withMessages(['windows' => 'Two of these times overlap. Change one of them.']);
            }
        }

        return $records;
    }
}
