<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Account delete after the 30-day wait (M01.05) and number change holds and approvals (M01.06).
Schedule::call(fn () => \App\Modules\AccountSecurity\Support\AccountDeletion::runDue())
    ->dailyAt('03:00')->timezone('Asia/Dhaka')->name('account-deletions')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\NumberChange\Support\MobileChange::applyDue())
    ->everyFifteenMinutes()->name('mobile-change-holds')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\NumberChange\Support\MobileChange::expireApprovals())
    ->dailyAt('03:30')->timezone('Asia/Dhaka')->name('recovery-approvals-expire');
