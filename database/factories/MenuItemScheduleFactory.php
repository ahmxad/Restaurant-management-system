<?php

namespace Database\Factories;

use App\Models\MenuItem;
use App\Models\MenuItemSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MenuItemSchedule>
 */
class MenuItemScheduleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'menu_item_id' => MenuItem::factory(),
            'weekday' => fake()->numberBetween(0, 6),
            'starts_at' => '12:00',
            'ends_at' => '15:00',
        ];
    }
}
