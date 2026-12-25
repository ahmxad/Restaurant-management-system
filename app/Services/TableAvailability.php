<?php

namespace App\Services;

use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\RestaurantSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds free tables for reservations. One party gets one table; larger parties have to call.
 */
class TableAvailability
{
    public const int DAYS_AHEAD = 60;

    public function __construct(private readonly OpeningSchedule $schedule, private readonly RestaurantSettings $settings) {}

    /**
     * List the times on a date when a table for this party is free.
     *
     * @return array<int, CarbonImmutable> Keyed by Unix time
     */
    public function times(CarbonImmutable $date, int $partySize): array
    {
        $times = $this->schedule->reservationTimes($date, $this->settings->reservation_minutes);

        if ($times === [] || $date->greaterThan($this->schedule->now()->addDays(self::DAYS_AHEAD))) {
            return [];
        }

        $tables = $this->tablesFor($partySize)->modelKeys();
        $held = Reservation::query()->holdingBetween(min($times), $this->end(max($times)))->get();

        return array_filter($times, function (CarbonImmutable $start) use ($tables, $held): bool {
            $taken = $held->filter(fn (Reservation $other) => $other->starts_at->lessThan($this->end($start)) && $other->ends_at->greaterThan($start));

            return array_diff($tables, $taken->pluck('dining_table_id')->all()) !== [];
        });
    }

    /**
     * Get the tables that are free for the whole visit, the smallest first. Call it in a transaction:
     * the tables are locked first, so two bookings cannot both see the same table as free.
     *
     * @return Collection<int, DiningTable>
     */
    public function lockFreeTables(int $partySize, CarbonImmutable $start, CarbonImmutable $end, ?Reservation $except = null): Collection
    {
        $tables = $this->tablesFor($partySize, lock: true);
        $taken = Reservation::query()
            ->holdingBetween($start, $end)
            ->when($except, fn ($query, Reservation $own) => $query->whereKeyNot($own->id))
            ->pluck('dining_table_id');

        return $tables->whereNotIn('id', $taken)->values();
    }

    public function largestParty(): int
    {
        return (int) DiningTable::query()->where('is_active', true)->max('seats');
    }

    public function end(CarbonImmutable $start): CarbonImmutable
    {
        return $start->addMinutes($this->settings->reservation_minutes);
    }

    /**
     * @return Collection<int, DiningTable>
     */
    private function tablesFor(int $partySize, bool $lock = false): Collection
    {
        return DiningTable::query()
            ->where('is_active', true)
            ->where('seats', '>=', $partySize)
            ->orderBy('seats')
            ->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get();
    }
}
