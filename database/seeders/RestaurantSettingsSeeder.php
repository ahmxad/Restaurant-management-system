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
            'loyalty_spend_per_point' => 10000,
            'loyalty_point_value' => 100,
            'dine_in_note' => 'Walk in at any time during opening hours. The grill is in the room, so ask for a seat beside it.',
            'pickup_note' => 'Order online or at the counter, then collect it beside the coals. Most dishes take 20 to 40 minutes.',
            'delivery_note' => 'We deliver to Clifton, Defence and Saddar. The fee and the smallest order depend on the area.',
        ]);
    }
}
