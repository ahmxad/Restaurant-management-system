<?php

namespace App\Actions;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Services\TableAvailability;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves a reservation to its next status, or to another table.
 */
class ChangeReservation
{
    public function __construct(private readonly TableAvailability $availability) {}

    /**
     * @throws ValidationException
     */
    public function status(Reservation $reservation, ReservationStatus $status): Reservation
    {
        return DB::transaction(function () use ($reservation, $status): Reservation {
            $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if (! in_array($status, $locked->status->next(), true)) {
                throw ValidationException::withMessages([
                    'reservation' => "Nothing was changed. This reservation is \"{$locked->status->label()}\" and cannot become \"{$status->label()}\".",
                ]);
            }

            $locked->status = $status;
            $locked->save();

            return $locked;
        });
    }

    /**
     * @throws ValidationException
     */
    public function table(Reservation $reservation, int $tableId): Reservation
    {
        return DB::transaction(function () use ($reservation, $tableId): Reservation {
            $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            $table = $this->availability->lockFreeTables($locked->party_size, $locked->starts_at, $locked->ends_at, except: $locked)->find($tableId);

            if ($table === null || ! in_array($locked->status, ReservationStatus::holding(), true)) {
                throw ValidationException::withMessages(['reservation' => 'Nothing was changed. That table is not free for the whole visit, or it is too small.']);
            }

            $locked->update(['dining_table_id' => $table->id]);

            return $locked;
        });
    }
}
