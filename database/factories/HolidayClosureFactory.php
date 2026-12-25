<?php

namespace Database\Factories;

use App\Models\HolidayClosure;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HolidayClosure>
 */
class HolidayClosureFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reason' => fake()->words(2, true),
            'starts_on' => now()->addWeek(),
            'ends_on' => now()->addWeek(),
        ];
    }
}
