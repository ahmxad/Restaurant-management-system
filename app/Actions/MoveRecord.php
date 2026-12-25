<?php

namespace App\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class MoveRecord
{
    /**
     * Move a record one place up or down among its siblings, and number them again from zero.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $siblings  All siblings in the order they are shown
     */
    public function handle(Builder $siblings, int $id, bool $up): void
    {
        DB::transaction(function () use ($siblings, $id, $up): void {
            $records = $siblings->lockForUpdate()->get()->all();
            $from = array_search($id, array_map(fn (Model $record) => $record->getKey(), $records), true);

            $to = (int) $from + ($up ? -1 : 1);

            if ($from === false || ! isset($records[$to])) {
                return;
            }

            [$records[$from], $records[$to]] = [$records[$to], $records[$from]];

            foreach ($records as $position => $record) {
                $record->update(['position' => $position]);
            }
        });
    }
}
