<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use Database\Factories\DiningTableFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property int $seats
 * @property bool $is_active
 * @property int $position
 * @property string|null $qr_token Not fillable. Null means that the table has no working code.
 * @property-read Collection<int, Order> $openOrders
 * @property-read Collection<int, Reservation> $reservations
 */
#[Fillable(['name', 'seats', 'is_active', 'position'])]
class DiningTable extends Model
{
    /** @use HasFactory<DiningTableFactory> */
    use HasFactory;

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('position')->orderBy('name');
    }

    /**
     * Orders at this table that are not finished. They make the table occupied.
     *
     * @return HasMany<Order, $this>
     */
    public function openOrders(): HasMany
    {
        return $this->hasMany(Order::class)->whereNotIn('status', OrderStatus::finals())->orderBy('id');
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class)->orderBy('starts_at');
    }

    /**
     * Occupancy is never stored, so it cannot disagree with the orders and reservations.
     */
    public function isOccupied(): bool
    {
        return $this->openOrders->isNotEmpty() || $this->reservations->contains('status', ReservationStatus::Arrived);
    }

    /**
     * Find the table a guest's code belongs to. Codes of closed tables do not work.
     */
    public static function forCode(?string $token): ?self
    {
        return $token === null ? null : self::query()->where('is_active', true)->where('qr_token', $token)->first();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
