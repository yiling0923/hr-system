<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Moves people whose last working day has passed to Exited (also run whenever the dashboard opens).
Illuminate\Support\Facades\Schedule::command('hr:process-exits')->dailyAt('00:10');

// A safety copy of the database and uploaded files every night (needs the scheduler running, see docs/BACKUP.md).
Illuminate\Support\Facades\Schedule::command('hr:backup')->dailyAt('02:00');
