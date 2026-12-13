<?php

namespace App\Modules\AccountSecurity\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Modules\AccountSecurity\Models\DeviceBusinessWipe;
use App\Modules\AccountSecurity\Models\UserDevice;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * M25.06 Sample device protection data (local only). Added by hand (batch 8).
 *
 *  - The first staff member (not the owner) of the first business gets two
 *    app phones: "Symphony Z60" in daily use, and "Itel A70" that last sent
 *    data 3 days ago (MSG-M25.06-05). The owner cut "Itel A70" off from the
 *    business ("ফোন বাজারে হারিয়ে গেছে"); it has not called since.
 *  - The owner's own "Samsung Galaxy A15" (AccountSecuritySeeder) reported a
 *    rooted-phone verdict once, so the warning shows on ফোনের সুরক্ষা.
 * Run after AccountSecuritySeeder and PortalDemoSeeder. Running it again adds nothing.
 */
class DeviceProtectionSeeder extends Seeder
{
    public function run(): void
    {
        $business = Business::query()->orderBy('created_at')->first();

        if ($business === null) {
            return;
        }

        $owner = $business->owner;
        $staff = Membership::withoutGlobalScopes()->where('business_id', $business->getKey())->where('status', Membership::ACTIVE)
            ->whereNotNull('user_id')->when($owner, fn ($q) => $q->where('user_id', '!=', $owner->getKey()))
            ->orderBy('created_at')->first();

        if ($staff !== null && ! UserDevice::query()->where('user_id', $staff->user_id)->where('platform', 'android')->exists()) {
            // model, system, build, last seen (hours ago), last push (hours ago)
            $rows = [
                ['Symphony Z60', 'Android 13', 27, 1, 1],
                ['Itel A70', 'Android 12', 26, 72, 72],
            ];
            $lost = null;

            foreach ($rows as [$model, $os, $build, $seen, $push]) {
                $device = new UserDevice(['model' => $model, 'platform' => 'android', 'os_version' => $os, 'app_build' => $build, 'ip_area' => '103.112.x.x']);
                $device->forceFill([
                    'user_id' => $staff->user_id,
                    'device_uuid' => (string) Str::uuid(),
                    'device_code' => UserDevice::newCode(),
                    'signed_in_at' => now()->subDays(30),
                    'last_seen_at' => now()->subHours($seen),
                    'last_push_at' => now()->subHours($push),
                    'last_pull_at' => now()->subHours($push),
                    'integrity_verdict' => 'ok',
                    'integrity_checked_at' => now()->subDays(30),
                ])->save();
                $lost = $device;
            }

            if ($lost !== null) {
                $wipe = new DeviceBusinessWipe(['reason' => 'owner', 'note' => 'ফোন বাজারে হারিয়ে গেছে']);
                $wipe->forceFill([
                    'device_id' => $lost->getKey(),
                    'business_id' => $business->getKey(),
                    'user_id' => $staff->user_id,
                    'blocks_access' => true,
                    'status' => 'pending',
                    'requested_by' => $owner?->getKey(),
                    'created_at' => now()->subHours(20),
                    'updated_at' => now()->subHours(20),
                ])->save();

                $lost->forceFill(['wipe_business_ids' => [(string) $business->getKey()]])->save();
            }
        }

        if ($owner !== null) {
            UserDevice::query()->where('user_id', $owner->getKey())->where('platform', 'android')->whereNull('revoked_at')
                ->whereNull('integrity_verdict')->limit(1)->get()
                ->each(fn (UserDevice $d) => $d->forceFill(['integrity_verdict' => 'rooted', 'integrity_checked_at' => now()->subDays(2)])->save());
        }
    }
}
