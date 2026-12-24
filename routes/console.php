<?php

use Illuminate\Support\Facades\Schedule;

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('wasser:schedule-crawls')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('wasser:discovery')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('wasser:documents')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('wasser:check-price-alerts')->hourly()->withoutOverlapping();
Schedule::command('wasser:missing-data')->dailyAt('09:00')->timezone('Europe/Berlin')->withoutOverlapping();
Schedule::command('model:prune', ['--model' => [\App\Models\LinkCheck::class]])->daily();
Schedule::call(fn () => \App\Models\LinkCheck::whereNotNull('ip_hash')->where('created_at', '<', now()->subWeek())->update(['ip_hash' => null]))->daily()->name('link-checks-privacy');
Schedule::command('wasser:outreach')->dailyAt('09:30')->timezone('Europe/Berlin')->withoutOverlapping();
