<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Every five minutes so hourly subscriptions start and end on time (D-34); the day-based steps
// change nothing on a second run the same day. The lock expires after 10 minutes, so a crashed
// run doesn't block the next ones for a day.
Schedule::command('subscriptions:update-statuses')->everyFiveMinutes()->withoutOverlapping(10);
