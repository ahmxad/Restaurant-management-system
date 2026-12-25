<?php

namespace Database\Factories;

use App\Models\AddOn;
use App\Models\AddOnGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AddOn>
 */
class AddOnFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'add_on_group_id' => AddOnGroup::factory(),
            'name' => fake()->unique()->words(2, true),
            'price' => fake()->numberBetween(0, 500) * 100,
        ];
    }
}
