<?php

namespace App\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Makes the variants of a dish, or the extras of a group, match a submitted list. Call it inside a transaction.
 */
class SyncPricedRows
{
    /**
     * @template TChild of Model
     * @template TParent of Model
     *
     * @param  HasMany<TChild, TParent>  $children
     * @param  list<array{id: int|null, name: string, price: int, is_available: bool}>  $rows
     */
    public function handle(HasMany $children, array $rows): void
    {
        (clone $children)->whereNotIn('id', array_filter(array_column($rows, 'id')))->delete();

        // Frees every name first, so two rows can swap names without breaking the unique index.
        (clone $children)->update(['name' => DB::raw("'~' || id")]);

        $existing = (clone $children)->get()->keyBy('id');

        foreach ($rows as $position => $row) {
            // Looking the row up among the children means an ID from another dish cannot be changed.
            ($existing->get($row['id']) ?? $children->make())
                ->fill([
                    'name' => $row['name'],
                    'price' => $row['price'],
                    'is_available' => $row['is_available'],
                    'position' => $position,
                ])
                ->save();
        }
    }
}
