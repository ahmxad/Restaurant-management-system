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
            'dine_in_note' => 'Walk in at any time during opening hours. The grill is in the room, so ask for a seat beside it.',
            'pickup_note' => 'Order at the counter and wait by the coals. Most dishes take 20 to 40 minutes.',
            'delivery_note' => 'Delivery is planned for Clifton and nearby areas. It is not available yet.',
        ]);
    }
}
