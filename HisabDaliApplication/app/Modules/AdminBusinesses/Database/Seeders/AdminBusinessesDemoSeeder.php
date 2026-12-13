<?php

namespace App\Modules\AdminBusinesses\Database\Seeders;

use App\Models\Business;
use App\Models\User;
use App\Support\Audit\Audit;
use App\Support\Business\BusinessSetup;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\Seeder;

/**
 * M24.02 Sample businesses for the admin's "ব্যবসা" page (local only): a
 * poultry farm whose free month is over, a feed shop still in its trial,
 * and a dairy farm suspended by operations with its reason and audit
 * entry. Owners come from AdminUsersDemoSeeder (run that first); a missing
 * owner is made here. Running it again changes nothing that is already there.
 */
class AdminBusinessesDemoSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            // owner mobile, owner name, business, type, district, upazila, days since opened
            ['01911000021', 'আব্দুল করিম', 'করিম পোল্ট্রি ফার্ম', 'poultry', 'bogura', 'শিবগঞ্জ', 40],
            ['01911000022', 'রোকসানা আক্তার', 'রোকসানা ফিড হাউস', 'feed', 'rangpur', 'পীরগঞ্জ', 10],
            ['01911000024', 'শাহানা পারভীন', 'শাহানা ডেইরি', 'dairy', 'sylhet', 'বিশ্বনাথ', 6],
        ];

        foreach ($rows as [$mobile, $ownerName, $name, $type, $district, $upazila, $days]) {
            $owner = User::query()->firstOrCreate(['mobile' => '+88'.$mobile], [
                'name' => $ownerName, 'password' => 'hisab1234', 'district' => $district, 'upazila' => $upazila,
            ]);

            if (Business::query()->where('owner_id', $owner->getKey())->where('name', $name)->exists()) {
                continue;
            }

            $business = BusinessSetup::create($owner, ['name' => $name, 'type' => $type, 'district' => $district, 'upazila' => $upazila]);
            $business->forceFill([
                'created_at' => now()->subDays($days),
                'trial_ends_on' => now('Asia/Dhaka')->subDays($days)->addDays(config('hisabdali.business.trial_days', 30))->toDateString(),
            ])->save();
        }

        CurrentBusiness::clear();

        // One business suspended by operations after a complaint.
        $dairy = Business::query()->where('name', 'শাহানা ডেইরি')->first();

        if ($dairy && $dairy->status === 'active') {
            $reason = 'ভুয়া নম্বরে অনেক SMS আমন্ত্রণ পাঠানোর অভিযোগ, তদন্ত চলছে';
            $dairy->forceFill(['status' => 'suspended', 'suspended_at' => now()->subDay(), 'suspended_reason' => $reason])->save();

            $admin = User::query()->where('mobile', '+8801711000009')->first();
            Audit::record('admin.business.suspended', $dairy,
                summary: $dairy->name.' হিসাবডালি থেকে স্থগিত করা হয়েছে',
                changes: ['status' => ['active', 'suspended']],
                meta: ['reason' => $reason],
                business: $dairy,
                actor: $admin,
                actorType: $admin ? 'admin' : 'system');
        }
    }
}
