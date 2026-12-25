<?php

namespace App\Models;

use App\Enums\Tender;
use Carbon\CarbonImmutable;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money the restaurant spent on something other than ingredients. It is never edited, only voided.
 *
 * @property int $id
 * @property int $expense_category_id
 * @property CarbonImmutable $spent_on
 * @property int $amount
 * @property Tender $tender
 * @property string $description
 * @property string $user_name
 * @property CarbonImmutable|null $voided_at
 * @property string|null $voided_by_name
 * @property string|null $void_reason
 * @property-read ExpenseCategory $category
 */
#[Fillable(['expense_category_id', 'spent_on', 'amount', 'tender', 'description', 'user_id', 'user_name', 'voided_at', 'voided_by_name', 'void_reason'])]
class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<ExpenseCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['spent_on' => 'immutable_date', 'tender' => Tender::class, 'voided_at' => 'immutable_datetime'];
    }
}
