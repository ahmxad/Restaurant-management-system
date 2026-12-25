<?php

namespace App\Actions;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;
use App\Services\TableAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Keeps a table for a party. A request from the website waits for staff; a booking by staff is confirmed at once.
 */
class BookTable
{
    public function __construct(private readonly TableAvailability $availability) {}

    /**
     * @param  array{name: string, phone: string, party_size: int, note: string|null}  $details
     * @param  CarbonImmutable  $date  The day the opening window begins, so half past midnight belongs to the evening before
     * @param  int  $time  One of the times on that day, as Unix time
     *
     * @throws ValidationException
     */
    public function handle(array $details, CarbonImmutable $date, int $time, ?User $staff = null): Reservation
    {
        $largest = $this->availability->largestParty();

        if ($details['party_size'] > $largest) {
            throw ValidationException::withMessages(['party_size' => $largest === 0 ? 'No tables can be booked at the moment.' : "Our largest table has {$largest} seats. Call us for a larger party."]);
        }

        $start = $this->availability->times($date, $details['party_size'])[$time] ?? $this->refuseTime();

        return DB::transaction(function () use ($details, $start, $staff): Reservation {
            $end = $this->availability->end($start);
            $table = $this->availability->lockFreeTables($details['party_size'], $start, $end)->first() ?? $this->refuseTime();

            $reservation = new Reservation([
                ...$details,
                'dining_table_id' => $table->id,
                'starts_at' => $start->utc(),
                'ends_at' => $end->utc(),
                'created_by_id' => $staff?->id,
            ]);
            $reservation->status = $staff === null ? ReservationStatus::Pending : ReservationStatus::Confirmed;
            $reservation->save();

            return $reservation;
        });
    }

    private function refuseTime(): never
    {
        throw ValidationException::withMessages(['time' => 'This time is no longer free. Choose another one.']);
    }
}
