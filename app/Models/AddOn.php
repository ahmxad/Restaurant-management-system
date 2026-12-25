<?php

namespace App\Models;

use Database\Factories\AddOnFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $add_on_group_id
 * @property string $name
 * @property int $price
 * @property bool $is_available
 * @property int $position
 */
#[Fillable(['add_on_group_id', 'name', 'price', 'is_available', 'position'])]
class AddOn extends Model
{
    /** @use HasFactory<AddOnFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<AddOnGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(AddOnGroup::class, 'add_on_group_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_available' => 'boolean'];
    }
}
