<?php

namespace Database\Factories;

use App\Models\AddOnGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AddOnGroup>
 */
class AddOnGroupFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
        ];
    }
}
