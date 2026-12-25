<?php

namespace Database\Seeders;

use App\Enums\CouponKind;
use App\Enums\Role;
use App\Models\Coupon;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RestaurantSettingsSeeder::class,
            OpeningHoursSeeder::class,
            MenuSeeder::class,
            FaqSeeder::class,
            DeliveryZoneSeeder::class,
            DiningTableSeeder::class,
            InventorySeeder::class,
        ]);

        Coupon::query()->firstOrCreate(['code' => 'WELCOME10'], ['kind' => CouponKind::Percent, 'value' => 10, 'maximum_discount' => 50000, 'customer_limit' => 1]);

        // The factory password is public knowledge, so these accounts must stay local.
        if (app()->isLocal()) {
            $this->seedDemoStaff();
        }
    }

    private function seedDemoStaff(): void
    {
        foreach (Role::cases() as $role) {
            $email = "{$role->value}@angaar.example";

            if (User::query()->where('email', $email)->doesntExist()) {
                User::factory()->create(['name' => "Demo {$role->label()}", 'email' => $email, 'role' => $role]);
            }
        }
    }
}
