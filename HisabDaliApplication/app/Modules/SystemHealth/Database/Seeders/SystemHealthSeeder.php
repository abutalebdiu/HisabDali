<?php

namespace App\Modules\SystemHealth\Database\Seeders;

use App\Modules\SystemHealth\Models\BackupRun;
use App\Modules\SystemHealth\Models\RestoreTest;
use App\Modules\SystemHealth\Models\SystemAlert;
use App\Modules\SystemHealth\Support\RestoreTests;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * M26.02 / M26.03 sample data for the demo and local pages (SAMPLE, not real
 * hosting reports): the last 7 nightly full backups at 02:00 Dhaka (one file
 * copy failed), a few WAL archives in the last 15 minutes, a passed monthly
 * restore test (hosting, environment destroyed), a passed DR drill that still
 * waits for its sign-off, one firing queue warning and one resolved disk
 * alert. Times are relative to now so the status page looks current.
 * Runs again safely: each part is skipped when its table already has rows.
 * No password, address or connection string anywhere.
 */
class SystemHealthSeeder extends Seeder
{
    public function run(): void
    {
        $now = CarbonImmutable::now();

        if (! BackupRun::query()->exists()) {
            $this->backups($now);
        }
        if (! RestoreTest::query()->exists()) {
            $this->restoreTests($now);
        }
        if (! SystemAlert::query()->exists()) {
            $this->alerts($now);
        }
    }

    private function backups(CarbonImmutable $now): void
    {
        // 02:00 Asia/Dhaka each night = 20:00 UTC the evening before.
        $lastNight = $now->setTimezone('Asia/Dhaka')->startOfDay()->addHours(2);
        if ($lastNight->gt($now)) {
            $lastNight = $lastNight->subDay();
        }

        for ($i = 0; $i < 7; $i++) {
            $start = $lastNight->subDays($i);
            $label = 'base-'.$start->format('Y-m-d-Hi');
            $size = 5_400_000_000 - $i * 12_000_000;
            BackupRun::query()->create([
                'kind' => 'base', 'status' => 'ok', 'backup_label' => $label, 'location_label' => 'প্রধান স্টোরেজ (নমুনা)',
                'size_bytes' => $size, 'checksum' => hash('sha256', $label), 'source' => 'hosting',
                'started_at' => $start->utc(), 'finished_at' => $start->addMinutes(38 + $i)->utc(),
            ]);

            $files = 'files-'.$start->format('Y-m-d');
            $failed = $i === 3;
            BackupRun::query()->create([
                'kind' => 'files', 'status' => $failed ? 'failed' : 'ok', 'backup_label' => $files, 'location_label' => 'দ্বিতীয় অঞ্চল (নমুনা)',
                'size_bytes' => $failed ? null : 820_000_000 + $i * 1_000_000, 'checksum' => $failed ? null : hash('sha256', $files),
                'source' => 'hosting', 'started_at' => $start->addHour()->utc(), 'finished_at' => $start->addHour()->addMinutes(9)->utc(),
                'error_code' => $failed ? 'replication_timeout' : null,
            ]);
        }

        foreach ([14, 9, 4] as $minutesAgo) {
            $at = $now->subMinutes($minutesAgo);
            $label = 'wal-'.$at->format('YmdHi');
            BackupRun::query()->create([
                'kind' => 'wal', 'status' => 'ok', 'backup_label' => $label, 'location_label' => 'প্রধান স্টোরেজ (নমুনা)',
                'size_bytes' => 16_777_216, 'checksum' => hash('sha256', $label), 'source' => 'hosting',
                'started_at' => $at->subSeconds(5), 'finished_at' => $at,
            ]);
        }
    }

    private function restoreTests(CarbonImmutable $now): void
    {
        $pass = array_fill_keys(array_diff(RestoreTests::CHECKS, ['measured_times']), ['result' => 'pass']);

        // Monthly restore test run and recorded by the hosting (sample).
        $start = $now->subDays(10)->setTime(21, 0);
        $test = RestoreTest::query()->create([
            'kind' => 'monthly_auto', 'environment' => 'isolated', 'backup_label' => 'base-'.$start->setTimezone('Asia/Dhaka')->format('Y-m-d').'-0200',
            'restore_point' => $start->subHours(3), 'started_at' => $start, 'data_ready_at' => $start->addMinutes(64),
            'service_ready_at' => $start->addMinutes(96), 'wal_age_at_point_s' => 42,
            'checks' => RestoreTests::normaliseChecks($pass, $start->addMinutes(64), $start->addMinutes(96)),
            'status' => RestoreTest::PASSED, 'finished_at' => $start->addMinutes(96),
            'notes' => 'নমুনা: হোস্টিংয়ের মাসিক রিস্টোর পরীক্ষা। সব যাচাই মিলেছে।',
        ]);
        $test->forceFill(['destroyed_at' => $start->addMinutes(120)])->save();

        // Quarterly DR drill entered by an admin; it waits for the second admin's sign-off.
        $start = $now->subDays(40)->setTime(18, 30);
        RestoreTest::query()->create([
            'kind' => 'dr_drill', 'environment' => 'staging', 'backup_label' => 'base-'.$start->setTimezone('Asia/Dhaka')->format('Y-m-d').'-0200',
            'restore_point' => $start->subHours(2), 'started_at' => $start, 'data_ready_at' => $start->addMinutes(71),
            'service_ready_at' => $start->addMinutes(108), 'wal_age_at_point_s' => 55,
            'checks' => RestoreTests::normaliseChecks($pass, $start->addMinutes(71), $start->addMinutes(108)),
            'status' => RestoreTest::PASSED, 'finished_at' => $start->addMinutes(108),
            'notes' => 'নমুনা: ত্রৈমাসিক DR ড্রিল, স্টেজিং সার্ভারে। ১ ঘণ্টা ৪৮ মিনিটে সেবা চালু।',
        ]);
    }

    private function alerts(CarbonImmutable $now): void
    {
        SystemAlert::query()->create([
            'rule_key' => 'queue.oldest_age', 'scope_key' => 'queue:default', 'severity' => 'warning', 'status' => SystemAlert::FIRING,
            'value' => '312', 'threshold' => '300', 'unit' => 's', 'context' => ['queue' => 'default', 'sample' => true],
            'first_seen_at' => $now->subMinutes(4), 'last_seen_at' => $now->subMinute(), 'occurrences' => 4,
        ]);

        // A resolved row needs resolved_at in the same insert (CHECK on status and resolved_at).
        (new SystemAlert)->forceFill([
            'rule_key' => 'disk.usage', 'scope_key' => 'disk:app', 'severity' => 'critical', 'status' => SystemAlert::RESOLVED,
            'value' => '91.5', 'threshold' => '90', 'unit' => 'pct', 'context' => ['resource' => 'disk:app', 'sample' => true],
            'first_seen_at' => $now->subDays(3), 'last_seen_at' => $now->subDays(3)->addMinutes(50), 'occurrences' => 12,
            'resolved_at' => $now->subDays(3)->addHour(),
            'resolution_note' => 'নমুনা: পুরোনো লগ ফাইল সরিয়ে জায়গা খালি করা হয়েছে।',
            'version' => 2,
        ])->save();
    }
}
