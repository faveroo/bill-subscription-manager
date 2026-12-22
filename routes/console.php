<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Materialize projected occurrences before the reminder pass.
Schedule::command('app:update-next-billing')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

Schedule::command('subscriptions:check-expiring')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);
