<?php

namespace Database\Seeders;

use App\Models\DeliveryZone;
use Illuminate\Database\Seeder;

class DeliveryZoneSeeder extends Seeder
{
    /**
     * Seed fictional delivery fees and minimum orders, unless some zones already exist.
     */
    public function run(): void
    {
        if (DeliveryZone::query()->exists()) {
            return;
        }

        foreach ([['Clifton', 15000, 80000], ['Defence', 20000, 120000], ['Saddar', 25000, 150000]] as $position => [$name, $fee, $minimum]) {
            DeliveryZone::query()->create(['name' => $name, 'fee' => $fee, 'minimum_order' => $minimum, 'position' => $position]);
        }
    }
}
