<?php

namespace Database\Seeders;

use App\Models\RestaurantSettings;
use Illuminate\Database\Seeder;

class RestaurantSettingsSeeder extends Seeder
{
    /**
     * Seed the fictional demo restaurant without overwriting saved settings.
     */
    public function run(): void
    {
        RestaurantSettings::query()->firstOrCreate([], [
            'name' => 'Angaar',
            'tagline' => 'Desi Grill House',
            'description' => 'Pakistani barbecue, karahi and tandoor bread cooked over live coals.',
            'address_line' => 'Charcoal Lane, Clifton',
            'city' => 'Karachi',
            'phone' => '+92 300 0000000',
            'email' => 'hello@angaar.example',
        ]);
    }
}
