<?php

namespace App\Models;

use App\Enums\PurchaseStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $supplier_id
 * @property PurchaseStatus $status Not fillable. Only ManagePurchase changes it.
 * @property string|null $note
 * @property int|null $created_by_id
 * @property CarbonImmutable|null $ordered_at
 * @property CarbonImmutable $created_at
 * @property-read Supplier $supplier
 * @property-read Collection<int, PurchaseOrderLine> $lines
 */
#[Fillable(['supplier_id', 'note', 'created_by_id'])]
class PurchaseOrder extends Model
{
    /** Mirrors the database default. */
    protected $attributes = ['status' => PurchaseStatus::Draft->value];

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return HasMany<PurchaseOrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class)->orderBy('id');
    }

    public function number(): string
    {
        return 'P-'.(100 + $this->id);
    }

    public function total(): int
    {
        return (int) $this->lines->sum(fn (PurchaseOrderLine $line) => Ingredient::cost($line->quantity, $line->cost_per_thousand));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => PurchaseStatus::class, 'ordered_at' => 'immutable_datetime'];
    }
}
