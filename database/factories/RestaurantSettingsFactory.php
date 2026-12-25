<?php

namespace Database\Factories;

use App\Models\RestaurantSettings;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RestaurantSettings>
 */
class RestaurantSettingsFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'tagline' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'address_line' => fake()->streetName(),
            'city' => fake()->city(),
            'phone' => '+92 300 0000000',
            'email' => fake()->safeEmail(),
        ];
    }
}
