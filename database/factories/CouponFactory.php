<?php

namespace Database\Factories;

use App\Enums\CouponKind;
use App\Models\Coupon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Coupon>
 */
class CouponFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['code' => fake()->unique()->bothify('CODE####'), 'kind' => CouponKind::Percent, 'value' => 10];
    }
}
