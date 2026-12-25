<?php

namespace Database\Factories;

use App\Enums\Tender;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'expense_category_id' => fn () => ExpenseCategory::query()->firstOrCreate(['name' => 'Repairs'])->id,
            'spent_on' => now()->toDateString(),
            'amount' => 100000,
            'tender' => Tender::Cash,
            'description' => fake()->sentence(3),
            'user_name' => fake()->name(),
        ];
    }
}
