<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Automatic Retry for Temporarily Failed AI Messages (every 2 minutes)
Schedule::command('farm:retry-pending-ai')
    ->everyTwoMinutes()
    ->withoutOverlapping();

// Automated Mealworm Farm Schedulers (Asia/Tehran)
Schedule::command('farm:morning-brief')
    ->dailyAt('08:00')
    ->timezone('Asia/Tehran')
    ->withoutOverlapping();

Schedule::command('farm:crm-follow-up')
    ->dailyAt('11:00')
    ->timezone('Asia/Tehran')
    ->withoutOverlapping();

Schedule::command('farm:shift-evening-reminder')
    ->dailyAt('21:00')
    ->timezone('Asia/Tehran')
    ->withoutOverlapping();

Schedule::command('farm:missing-report-reminder')
    ->dailyAt('23:59')
    ->timezone('Asia/Tehran')
    ->withoutOverlapping();

Schedule::command('farm:weekly-investor-report')
    ->fridays()
    ->at('20:00')
    ->timezone('Asia/Tehran')
    ->withoutOverlapping();

// Customer Follow-Up SMS (15 days after purchase)
Schedule::command('dreamworm:send-follow-up-sms')
    ->dailyAt('10:00')
    ->timezone('Asia/Tehran');

// Daily Encrypted Database Backups
Schedule::command('backup:clean')
    ->dailyAt('01:00')
    ->timezone('Asia/Tehran');

Schedule::command('backup:run --only-db')
    ->dailyAt('01:30')
    ->timezone('Asia/Tehran');
