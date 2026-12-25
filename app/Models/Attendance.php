<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One time at work. A person has at most one that has not ended.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $user_name
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 */
#[Fillable(['user_id', 'user_name', 'started_at', 'ended_at'])]
class Attendance extends Model
{
    public $timestamps = false;

    /**
     * Write the length, such as "7h 30m".
     */
    public function length(): string
    {
        $minutes = (int) $this->started_at->diffInMinutes($this->ended_at ?? now());

        return intdiv($minutes, 60).'h '.($minutes % 60).'m';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['started_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }
}
