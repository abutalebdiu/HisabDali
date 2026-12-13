<?php

namespace App\Modules\AppVersions\Database\Seeders;

use App\Modules\AppVersions\Models\AppRelease;
use App\Modules\AppVersions\Models\AppVersion;
use Illuminate\Database\Seeder;

/**
 * M25.07 Starting rows: thresholds for Android and the web panel (SRS edge
 * case "No app_versions row": the deployment seeder makes it) and a few
 * sample releases. Runs again safely: rows that exist are left as the admin
 * set them. No iOS row: an iOS app is not planned for R1 (OI-10), so every
 * iOS build is answered "current" until one is set up.
 * The store link's package id is a stand-in until the Play listing exists.
 */
class AppVersionSeeder extends Seeder
{
    public const STORE_URL = 'https://play.google.com/store/apps/details?id=bd.hisabdali.app';

    public function run(): void
    {
        $this->thresholds('android', 100, 102, 104, self::STORE_URL);
        $this->thresholds('web', 1, 1, 2, null);

        $releases = [
            ['android', '1.0.0', 100, 1, false, '2026-11-20', 'live', 'প্রথম সংস্করণ: খরচ, বাকি আর স্টকের খাতা, ইন্টারনেট ছাড়াও এন্ট্রি।', 'First version: expenses, dues and stock, entries without internet.'],
            ['android', '1.0.2', 102, 1, true, '2026-11-28', 'live', 'সিঙ্কের একটি ভুল ঠিক করা হয়েছে। সবাইকে আপডেট করতে হবে।', 'Fixes a sync bug. Everyone must update.'],
            ['android', '1.0.4', 104, 2, false, '2026-12-10', 'live', 'ফসলের তালিকা আর গ্রামের প্রস্তাব যোগ হয়েছে; ফোনের ডাটাবেস নতুন সংস্করণে যাবে।', 'Adds the crop list and village proposals; the phone database moves to a new version.'],
            ['android', '1.1.0', 105, 2, false, '2026-12-20', 'draft', 'পার্টির বাকির মনে করিয়ে দেওয়া SMS।', 'SMS reminders for party dues.'],
            ['web', '1.0.0', 1, 1, false, '2026-11-20', 'live', 'ওয়েব প্যানেলের প্রথম সংস্করণ।', 'First version of the web panel.'],
            ['web', '1.0.1', 2, 1, false, '2026-12-11', 'live', 'ওয়েব প্যানেল দ্রুত লোড হয়।', 'The web panel loads faster.'],
        ];

        foreach ($releases as [$platform, $name, $build, $schema, $force, $date, $status, $bn, $en]) {
            AppRelease::query()->firstOrCreate(
                ['platform' => $platform, 'build' => $build],
                [
                    'version_name' => $name,
                    'local_schema_version' => $schema,
                    'force_update' => $force,
                    'released_on' => $date,
                    'status' => $status,
                    'notes_bn' => $bn,
                    'notes_en' => $en,
                ],
            );
        }
    }

    private function thresholds(string $platform, int $push, int $min, int $latest, ?string $store): void
    {
        if (AppVersion::query()->where('platform', $platform)->exists()) {
            return;
        }

        $row = new AppVersion([
            'min_push_build' => $push,
            'min_supported_build' => $min,
            'latest_build' => $latest,
            'message_bn' => 'app-এর এই সংস্করণ আর চলবে না। আপডেট করুন। আপনার এন্ট্রি হারাবে না।',
            'message_en' => 'This version of the app no longer works. Please update. Your entries will not be lost.',
            'store_url' => $store,
        ]);
        $row->platform = $platform;
        $row->save();
    }
}
