<?php

namespace App\Models;

use App\Concerns\HasWeeklyWindow;
use Database\Factories\MenuItemScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A weekly time when a menu item is served.
 */
#[Fillable(['menu_item_id', 'weekday', 'starts_at', 'ends_at'])]
class MenuItemSchedule extends Model
{
    /** @use HasFactory<MenuItemScheduleFactory> */
    use HasFactory, HasWeeklyWindow;
}
