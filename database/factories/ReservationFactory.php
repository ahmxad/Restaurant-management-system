<?php

namespace Database\Factories;

use App\Enums\ReservationStatus;
use App\Models\DiningTable;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'dining_table_id' => DiningTable::factory(),
            'name' => fake()->name(),
            'phone' => fake()->numerify('03## #######'),
            'party_size' => 2,
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addMinutes(90),
        ];
    }

    public function at(CarbonImmutable $start, int $minutes = 90): static
    {
        return $this->state(['starts_at' => $start->utc(), 'ends_at' => $start->utc()->addMinutes($minutes)]);
    }

    public function status(ReservationStatus $status): static
    {
        return $this->state(['status' => $status]);
    }
}
