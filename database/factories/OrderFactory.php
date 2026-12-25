<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state: a pickup order that was just placed.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'token_hash' => Order::hashToken((string) Str::uuid()),
            'type' => OrderType::Pickup,
            'payment_method' => PaymentMethod::CashAtRestaurant,
            'customer_name' => fake()->name(),
            'customer_phone' => fake()->numerify('03## #######'),
            'subtotal' => 100000,
            'total' => 100000,
        ];
    }

    public function delivery(): static
    {
        return $this->state([
            'type' => OrderType::Delivery,
            'payment_method' => PaymentMethod::CashOnDelivery,
            'delivery_zone_name' => 'Clifton',
            'delivery_address' => 'House 1, Ember Road',
            'delivery_fee' => 15000,
            'total' => 115000,
        ]);
    }

    public function dineIn(): static
    {
        return $this->state(['type' => OrderType::DineIn, 'dining_table_name' => 'Table 4']);
    }

    public function status(OrderStatus $status): static
    {
        return $this->state(['status' => $status]);
    }
}
