<?php

namespace App\Modules\Billing\Database\Seeders;

use App\Models\Business;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Modules\Billing\Support\BillingSettings;
use Illuminate\Database\Seeder;

/**
 * Local demo for the fee pages (M32.09, M32.10): one row of each status
 * for the demo businesses, so /admin/billing/subscriptions has something
 * to show. The fee system itself stays OFF (pilot default), so nothing is
 * limited and the panel shows "free in the pilot"; switch it on at
 * /admin/billing/settings to see the notices. Needs PortalDemoSeeder and
 * AdminBusinessesDemoSeeder first; a missing business is skipped. Running
 * it again changes nothing. Added by hand.
 */
class BillingDemoSeeder extends Seeder
{
    public function run(): void
    {
        $today = BillingSettings::today();

        // business name => status and dates
        $rows = [
            'রহিম ট্রেডার্স' => [
                'status' => BusinessSubscription::TRIAL,
                'trial_starts_on' => $today->subDays(12), 'trial_ends_on' => $today->addDays(18),
            ],
            'করিম পোল্ট্রি ফার্ম' => [
                'status' => BusinessSubscription::ACTIVE, 'plan' => 'basic',
                'trial_starts_on' => $today->subDays(40), 'trial_ends_on' => $today->subDays(10),
                'paid_until' => $today->addDays(20),
            ],
            'রোকসানা ফিড হাউস' => [
                'status' => BusinessSubscription::GRACE,
                'trial_starts_on' => $today->subDays(33), 'trial_ends_on' => $today->subDays(3),
                'grace_ends_on' => $today->addDays(4),
            ],
            'শাহানা ডেইরি' => [
                'status' => BusinessSubscription::LIMITED,
                'trial_starts_on' => $today->subDays(50), 'trial_ends_on' => $today->subDays(20),
                'grace_ends_on' => $today->subDays(13),
            ],
        ];

        foreach ($rows as $name => $data) {
            $business = Business::query()->where('name', $name)->first();

            if ($business === null) {
                $this->command?->warn("BillingDemoSeeder: {$name} is missing; skipped.");

                continue;
            }

            if (BusinessSubscription::query()->where('business_id', $business->getKey())->exists()) {
                continue;
            }

            $data = array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v, $data);

            (new BusinessSubscription)->forceFill($data + [
                'business_id' => $business->getKey(),
                'trial_used_at' => now()->subDays(30),
                'status_changed_at' => now(),
            ])->save();

            // Keep businesses.trial_ends_on equal to the row (Subscriptions does the same).
            $business->forceFill(['trial_ends_on' => $data['trial_ends_on']])->save();
        }
    }
}
