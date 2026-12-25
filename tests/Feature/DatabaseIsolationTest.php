<?php

use Illuminate\Support\Facades\DB;

test('the suite runs on the dedicated PostgreSQL test database', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql')
        ->and(DB::connection()->getDatabaseName())->toBe('angaar_test');
});
