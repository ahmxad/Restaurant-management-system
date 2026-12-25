<?php

use App\Models\AddOnGroup;
use Illuminate\Database\QueryException;

test('the selection rule is described for guests', function (int $min, ?int $max, string $rule) {
    expect(AddOnGroup::factory()->create(['min_selections' => $min, 'max_selections' => $max])->rule())->toBe($rule);
})->with([
    [1, 1, 'Choose 1'],
    [1, 3, 'Choose 1 to 3'],
    [2, null, 'Choose at least 2'],
    [0, 3, 'Optional, up to 3'],
    [0, null, 'Optional'],
]);

test('the database rejects a maximum below the minimum', function () {
    AddOnGroup::factory()->create(['min_selections' => 3, 'max_selections' => 2]);
})->throws(QueryException::class);
