<?php

namespace App\Models;

use App\Concerns\HasWeeklyWindow;
use Database\Factories\OpeningHourFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A weekly time when the restaurant is open. A weekday without a row is closed.
 */
#[Fillable(['weekday', 'starts_at', 'ends_at'])]
class OpeningHour extends Model
{
    /** @use HasFactory<OpeningHourFactory> */
    use HasFactory, HasWeeklyWindow;
}
