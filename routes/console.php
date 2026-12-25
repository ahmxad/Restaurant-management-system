<?php

use App\Actions\ManageLoyalty;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('loyalty:expire', function (ManageLoyalty $loyalty) {
    $this->info("Expired entries: {$loyalty->expire()}");
})->purpose('Remove loyalty points whose time is over');

Schedule::command('loyalty:expire')->daily();
