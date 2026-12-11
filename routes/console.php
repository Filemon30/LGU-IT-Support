<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('staff:purge-expired', function () {
    $deleted = User::purgeExpiredStaff();
    $this->info("Permanently deleted {$deleted} expired staff account(s).");
})->purpose('Permanently delete staff whose 30-day recycle-bin retention has expired');

Schedule::command('staff:purge-expired')->everyMinute()->withoutOverlapping();
