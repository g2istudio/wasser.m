<?php

use Illuminate\Support\Facades\Schedule;

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('wasser:schedule-crawls')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('wasser:check-price-alerts')->hourly()->withoutOverlapping();
