<?php

namespace App\Models;

use Database\Factories\MenuItemVariantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A size or serving of a menu item. Every price lives here, even for items with one size.
 *
 * @property int $id
 * @property int $menu_item_id
 * @property string $name
 * @property int $price
 * @property bool $is_available
 * @property int $position
 */
#[Fillable(['menu_item_id', 'name', 'price', 'is_available', 'position'])]
class MenuItemVariant extends Model
{
    /** @use HasFactory<MenuItemVariantFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<MenuItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'menu_item_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_available' => 'boolean'];
    }
}
