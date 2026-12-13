<?php

namespace App\Modules\Sync\Support;

use App\Modules\Sync\Middleware\IdempotentRequest;

/**
 * M25.02 / M25.03 / M25.04 Daily clean-up of the sync tables. Added by hand.
 * routes/console.php (SHARED CHANGES):
 *
 *     Schedule::call(fn () => \App\Modules\Sync\Support\SyncHousekeeping::run())->dailyAt('03:15')->timezone('Asia/Dhaka')->name('sync-purge')->withoutOverlapping();
 *     Schedule::call(fn () => \App\Modules\Sync\Support\SyncConflicts::remind())->hourly()->name('sync-conflict-reminders')->withoutOverlapping();
 *
 *  - op answers older than receipt_days (30, FR-M25.03-02);
 *  - web Idempotency-Key answers past their 24 hours (FR-ID-04);
 *  - settled conflicts and closed failures older than closed_keep_days (180).
 */
final class SyncHousekeeping
{
    /** @return array<string, int> rows deleted per table */
    public static function run(): array
    {
        return [
            'sync_receipts' => Idempotency::purge(),
            'idempotency_keys' => IdempotentRequest::purge(),
            ...SyncConflicts::purge(),
        ];
    }
}
