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

// Batch 3: crop calendar tasks and reminders (M41.02), and the nightly stock-value check (M13.07).
Schedule::call(fn () => \App\Modules\Operations\Support\ScheduleJob::run())
    ->dailyAt('01:30')->timezone('Asia/Dhaka')->name('schedule-occurrences')->withoutOverlapping();
Schedule::call(fn () => \App\Modules\Operations\Support\ReminderJob::run())
    ->dailyAt('07:00')->timezone('Asia/Dhaka')->name('schedule-reminders')->withoutOverlapping();
Schedule::call(function () {
    \App\Models\Business::query()->where('type', 'farm')->each(function ($business) {
        $differences = \App\Modules\Stock\Support\Costing::reconcile($business);
        if ($differences !== []) {
            \Illuminate\Support\Facades\Log::warning('Stock value differs from the ledger', ['business_id' => $business->id, 'accounts' => $differences]);
        }
    });
})->dailyAt('02:30')->timezone('Asia/Dhaka')->name('stock-value-reconcile')->withoutOverlapping();
