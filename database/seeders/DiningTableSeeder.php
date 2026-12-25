<?php

namespace Database\Seeders;

use App\Models\DiningTable;
use Illuminate\Database\Seeder;

class DiningTableSeeder extends Seeder
{
    /**
     * Seed the fictional dining room, unless some tables already exist.
     */
    public function run(): void
    {
        if (DiningTable::query()->exists()) {
            return;
        }

        foreach ([2, 2, 4, 4, 4, 6, 6, 10] as $index => $seats) {
            DiningTable::query()->create(['name' => 'Table '.($index + 1), 'seats' => $seats, 'position' => $index]);
        }
    }
}
