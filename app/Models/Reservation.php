<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A table kept for a party. It has its table from the first moment, so a request can never be promised twice.
 *
 * @property int $id
 * @property int $dining_table_id
 * @property ReservationStatus $status Not fillable. Only BookTable and ChangeReservationStatus set it.
 * @property string $name
 * @property string $phone
 * @property int $party_size
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string|null $note
 * @property int|null $created_by_id
 * @property-read DiningTable $table
 */
#[Fillable(['dining_table_id', 'name', 'phone', 'party_size', 'starts_at', 'ends_at', 'note', 'created_by_id'])]
class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory;

    /** Mirrors the database default. */
    protected $attributes = ['status' => ReservationStatus::Pending->value];

    /**
     * @return BelongsTo<DiningTable, $this>
     */
    public function table(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    /**
     * Limit to reservations that keep a table at some moment of this period.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function holdingBetween(Builder $query, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $query->whereIn('status', ReservationStatus::holding())
            ->where('starts_at', '<', $end->utc())
            ->where('ends_at', '>', $start->utc());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => ReservationStatus::class, 'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime'];
    }
}
