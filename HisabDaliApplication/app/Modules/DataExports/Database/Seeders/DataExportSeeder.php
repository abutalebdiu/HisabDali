<?php

namespace App\Modules\DataExports\Database\Seeders;

use App\Models\Business;
use App\Modules\DataExports\Models\DataExport;
use App\Modules\DataExports\Support\DataExports;
use App\Modules\DataExports\Support\ExportBuilder;
use Illuminate\Database\Seeder;

/**
 * M26.07 Sample data exports (local only). Written by hand. Running it again
 * adds nothing. Run after PortalDemoSeeder (it needs the first business and
 * its owner).
 *
 *  - The first business's owner: a personal copy and a whole-business Excel
 *    copy, built now on the private disk (ready, 7 days, 5 downloads), so
 *    "আমার তথ্য" and /panel/data-exports show files to download;
 *  - an older personal copy whose time ran out (expired, reason time) and an
 *    older business copy that failed (EXPORT_CHECK_FAILED), so the admin
 *    list (/admin/data-exports) has every tab filled.
 */
class DataExportSeeder extends Seeder
{
    public function run(): void
    {
        $business = Business::query()->orderBy('created_at')->first();
        $owner = $business?->owner;

        if ($business === null || $owner === null || DataExport::query()->where('user_id', $owner->getKey())->exists()) {
            return;
        }

        DataExport::query()->forceCreate([
            'user_id' => $owner->getKey(),
            'scope' => 'personal',
            'format' => 'full',
            'language' => 'bn',
            'status' => 'expired',
            'channel' => 'app',
            'requested_at' => now()->subDays(20),
            'started_at' => now()->subDays(20),
            'ready_at' => now()->subDays(20),
            'expires_at' => now()->subDays(13),
            'expired_at' => now()->subDays(13),
            'expired_reason' => 'time',
            'file_name' => 'my-data_'.now()->subDays(20)->timezone('Asia/Dhaka')->format('Ymd-Hi').'.zip',
            'parts' => [],
        ]);

        DataExport::query()->forceCreate([
            'user_id' => $owner->getKey(),
            'business_id' => $business->getKey(),
            'scope' => 'business',
            'format' => 'xlsx',
            'language' => 'bn',
            'status' => 'failed',
            'channel' => 'web',
            'requested_at' => now()->subDays(9),
            'started_at' => now()->subDays(9),
            'failed_at' => now()->subDays(9),
            'error_code' => 'EXPORT_CHECK_FAILED',
            'parts' => [],
        ]);

        // Built now (the queue may not run while seeding, so build here if it is still queued).
        foreach ([['personal', null, []], ['business', $business, ['format' => 'xlsx']]] as [$scope, $for, $options]) {
            [$export] = DataExports::request($owner, $scope, $for, $options + ['language' => 'bn'], 'web');

            if ($export->fresh()?->status === 'queued') {
                ExportBuilder::run((string) $export->getKey());
            }
        }
    }
}
