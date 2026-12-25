<?php

namespace App\Actions;

use App\Models\MenuItem;
use Illuminate\Support\Facades\DB;

class SaveMenuItem
{
    public function __construct(private readonly SyncPricedRows $syncPricedRows) {}

    /**
     * Create or update a dish with its variants, add-on groups and serving times, or change nothing.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array{id: int|null, name: string, price: int, is_available: bool}>  $variants
     * @param  list<int>  $addOnGroupIds  In the order guests see them
     * @param  list<array{weekday: int, starts_at: string, ends_at: string}>  $schedules
     */
    public function handle(MenuItem $item, array $attributes, array $variants, array $addOnGroupIds, array $schedules): MenuItem
    {
        return DB::transaction(function () use ($item, $attributes, $variants, $addOnGroupIds, $schedules): MenuItem {
            if ($item->exists) {
                MenuItem::query()->lockForUpdate()->findOrFail($item->id);
            }

            $item->fill($attributes);

            if (! $item->exists) {
                $item->slug = MenuItem::uniqueSlug($item->name);
            }

            // A new dish, or one that changed category, goes to the end of its category.
            if ($item->isDirty('menu_category_id')) {
                $item->position = (int) MenuItem::query()->where('menu_category_id', $item->menu_category_id)->max('position') + 1;
            }

            $item->save();

            $this->syncPricedRows->handle($item->variants(), $variants);

            $item->addOnGroups()->sync(
                collect($addOnGroupIds)->mapWithKeys(fn (int $id, int $position) => [$id => ['position' => $position]]),
            );

            $item->schedules()->delete();
            $item->schedules()->createMany($schedules);

            return $item;
        });
    }
}
