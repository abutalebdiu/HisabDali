<?php

namespace App\Modules\AccountSecurity\Database\Seeders;

use App\Models\Business;
use App\Models\User;
use App\Modules\AccountSecurity\Models\DeletionRequest;
use App\Modules\AccountSecurity\Models\UserDevice;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * M01.05 Sample devices and one account deletion request (local only).
 *
 *  - The owner of the first business gets three devices: an Android phone
 *    in use, a browser at the upazila office, and an old phone signed out
 *    after it was lost (রহিম's "M3XR" story of M01.05).
 *  - "জামাল হোসেন" (01911000031, password hisab1234) asked to delete the
 *    account 5 days ago; it waits 30 days (shows on /admin/data-requests,
 *    tab "অ্যাকাউন্ট মুছে ফেলা").
 * Needs a business first (run after PortalDemoSeeder). Running it again
 * adds nothing.
 */
class AccountSecuritySeeder extends Seeder
{
    public function run(): void
    {
        $owner = Business::query()->orderBy('created_at')->first()?->owner;

        if ($owner !== null && ! UserDevice::query()->where('user_id', $owner->getKey())->exists()) {
            // model, platform, system, app build, IP area, signed in (days ago), last seen (hours ago), revoked
            $rows = [
                ['Samsung Galaxy A15', 'android', 'Android 14', 27, '103.112.x.x', 20, 2, null],
                ['Chrome · Windows', 'web', null, null, '27.147.x.x', 6, 30, null],
                ['Walton Primo H9', 'android', 'Android 11', 25, '103.67.x.x', 90, 24 * 15, 'user'],
            ];

            foreach ($rows as [$model, $platform, $os, $build, $ip, $signedIn, $seen, $revoked]) {
                $device = new UserDevice(['model' => $model, 'platform' => $platform, 'os_version' => $os, 'app_build' => $build, 'ip_area' => $ip]);
                $device->forceFill([
                    'user_id' => $owner->getKey(),
                    'device_uuid' => (string) Str::uuid(),
                    'device_code' => UserDevice::newCode(),
                    'signed_in_at' => now()->subDays($signedIn),
                    'last_seen_at' => now()->subHours($seen),
                    'revoked_at' => $revoked ? now()->subDays(14) : null,
                    'revoke_reason' => $revoked,
                ])->save();
            }
        }

        $leaving = User::query()->firstOrCreate(['mobile' => '+8801911000031'], [
            'name' => 'জামাল হোসেন',
            'password' => 'hisab1234',
            'district' => 'rajshahi',
            'upazila' => 'পবা',
        ]);

        if (! DeletionRequest::query()->where('user_id', $leaving->getKey())->exists()) {
            $request = new DeletionRequest(['reason' => 'other_app']);
            $request->forceFill([
                'user_id' => $leaving->getKey(),
                'channel' => 'web',
                'status' => DeletionRequest::REQUESTED,
                'requested_at' => now()->subDays(5),
                'effective_at' => now()->subDays(5)->addDays((int) config('hisabdali.account_security.deletion_grace_days', 30)),
                'notice_mobile_enc' => $leaving->mobile,
            ])->save();
        }
    }
}
