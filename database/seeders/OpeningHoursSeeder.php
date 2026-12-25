<?php

namespace Database\Seeders;

use App\Models\OpeningHour;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;

class OpeningHoursSeeder extends Seeder
{
    /**
     * Seed fictional weekly hours, unless some are already set.
     */
    public function run(): void
    {
        if (OpeningHour::query()->exists()) {
            return;
        }

        for ($weekday = CarbonInterface::SUNDAY; $weekday <= CarbonInterface::SATURDAY; $weekday++) {
            $late = in_array($weekday, [CarbonInterface::FRIDAY, CarbonInterface::SATURDAY], true);

            OpeningHour::query()->create([
                'weekday' => $weekday,
                'starts_at' => $weekday === CarbonInterface::FRIDAY ? '14:30' : '13:00',
                'ends_at' => $late ? '01:30' : '00:00',
            ]);
        }
    }
}
