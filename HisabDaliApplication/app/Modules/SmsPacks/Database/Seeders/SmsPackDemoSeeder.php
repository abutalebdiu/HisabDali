<?php

namespace App\Modules\SmsPacks\Database\Seeders;

use App\Models\Business;
use App\Models\User;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\SmsPacks\Models\SmsGrant;
use App\Modules\SmsPacks\Models\SmsSenderId;
use Illuminate\Database\Seeder;

/**
 * Local demo for the SMS admin pages (M24.12): a pilot grant of 50 SMS to
 * "রহিম ট্রেডার্স" (added to its balance through SmsWallet::credit) and one
 * sender ID application "RAHIM TRD" waiting in /admin/sms_sender_ids (no
 * papers on the demo row). Needs PortalDemoSeeder and SmsPackSeeder first;
 * does nothing when the shop is missing. Running it again adds nothing.
 */
class SmsPackDemoSeeder extends Seeder
{
    public function run(): void
    {
        $shop = Business::query()->where('name', 'রহিম ট্রেডার্স')->where('status', 'active')->first();

        if ($shop === null) {
            $this->command?->warn('SmsPackDemoSeeder: রহিম ট্রেডার্স is missing or not active; no demo grant.');

            return;
        }

        $admin = User::query()->where('mobile', '+8801711000009')->first();

        if (! SmsGrant::query()->where('business_id', $shop->id)->exists()) {
            $grant = new SmsGrant(['business_id' => $shop->id, 'sms_count' => 50, 'reason' => 'পাইলটে যোগ দেওয়ার জন্য বিনা মূল্যে']);
            $grant->forceFill(['created_by' => $admin?->id])->save();

            if (class_exists(SmsWallet::class)) {
                $balance = SmsWallet::credit($shop, 50, 'grant', $grant, $admin?->id, $grant->reason);
                $grant->forceFill(['balance_after' => $balance])->save();
            } else {
                $this->command?->warn('SmsPackDemoSeeder: the Sms module is missing; the grant row is saved without a balance.');
            }
        }

        if (! SmsSenderId::query()->where('business_id', $shop->id)->exists()) {
            $application = new SmsSenderId(['sender_id' => 'RAHIM TRD']);
            $application->forceFill([
                'business_id' => $shop->id,
                'applied_by' => $shop->owner_id,
                'status' => SmsSenderId::PENDING,
                'documents' => [],
            ])->save();
        }
    }
}
