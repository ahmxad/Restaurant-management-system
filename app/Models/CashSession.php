<?php

namespace App\Models;

use App\Enums\Tender;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * The till from the moment it is opened until it is counted. Only one is open at a time.
 *
 * @property int $id
 * @property int $opening_float
 * @property string $opened_by_name
 * @property CarbonImmutable $opened_at
 * @property int|null $expected What the records say at closing
 * @property int|null $counted What was in the till
 * @property string|null $closed_by_name
 * @property CarbonImmutable|null $closed_at
 * @property string|null $note
 */
#[Fillable(['opening_float', 'opened_by_id', 'opened_by_name', 'opened_at', 'expected', 'counted', 'closed_by_id', 'closed_by_name', 'closed_at', 'note'])]
class CashSession extends Model
{
    public $timestamps = false;

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->where('tender', Tender::Cash);
    }

    /**
     * @return HasMany<CashMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class)->orderBy('id');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNull('closed_at');
    }

    public function cashFromOrders(): int
    {
        return (int) $this->payments()->sum(DB::raw(Payment::signedSql()));
    }

    /**
     * Get what should be in the till now.
     */
    public function balance(): int
    {
        return $this->opening_float + $this->cashFromOrders() + (int) $this->movements()->sum('amount');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['opened_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime'];
    }
}
