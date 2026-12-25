<?php

namespace App\Actions;

use App\Models\AddOnGroup;
use Illuminate\Support\Facades\DB;

class SaveAddOnGroup
{
    public function __construct(private readonly SyncPricedRows $syncPricedRows) {}

    /**
     * Create or update a group with its extras, or change nothing.
     *
     * @param  array{name: string, min_selections: int, max_selections: int|null}  $attributes
     * @param  list<array{id: int|null, name: string, price: int, is_available: bool}>  $addOns
     */
    public function handle(AddOnGroup $group, array $attributes, array $addOns): AddOnGroup
    {
        return DB::transaction(function () use ($group, $attributes, $addOns): AddOnGroup {
            if ($group->exists) {
                AddOnGroup::query()->lockForUpdate()->findOrFail($group->id);
            }

            $group->fill($attributes)->save();
            $this->syncPricedRows->handle($group->addOns(), $addOns);

            return $group;
        });
    }
}
