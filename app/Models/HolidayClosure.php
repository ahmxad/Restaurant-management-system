<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\HolidayClosureFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Whole days when the restaurant does not open. Both dates are included.
 *
 * @property int $id
 * @property string $reason
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 */
#[Fillable(['reason', 'starts_on', 'ends_on'])]
class HolidayClosure extends Model
{
    /** @use HasFactory<HolidayClosureFactory> */
    use HasFactory;

    public function covers(CarbonImmutable $date): bool
    {
        $day = $date->toDateString();

        return $day >= $this->starts_on->toDateString() && $day <= $this->ends_on->toDateString();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
        ];
    }
}
