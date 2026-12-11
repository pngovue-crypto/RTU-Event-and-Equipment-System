<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('accounts:mark-inactive')->everyFifteenMinutes()->withoutOverlapping(15);
Schedule::command('equipment:expire-reservations')->everyMinute()->withoutOverlapping();
Schedule::command('equipment:process-overdue-returns')->everyMinute()->withoutOverlapping();
Schedule::command('app:create-system-backup --scheduled')->everyMinute()->withoutOverlapping(10);
