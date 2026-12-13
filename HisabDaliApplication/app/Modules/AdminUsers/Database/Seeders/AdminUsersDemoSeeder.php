<?php

namespace App\Modules\AdminUsers\Database\Seeders;

use App\Models\User;
use App\Support\Audit\Audit;
use Illuminate\Database\Seeder;

/**
 * M24.02 Sample accounts for the admin's "ব্যবহারকারী" page (local only):
 * a few farmers and shop people from different districts, one account
 * locked by support with its reason and audit entry, one that joined today
 * and has not verified the number. Password "hisab1234" like the portal
 * demo. Running it again changes nothing that is already there.
 */
class AdminUsersDemoSeeder extends Seeder
{
    public const PASSWORD = 'hisab1234';

    public function run(): void
    {
        $people = [
            // mobile, name, district, upazila, days since sign-up
            ['01911000021', 'আব্দুল করিম', 'bogura', 'শিবগঞ্জ', 40],
            ['01911000022', 'রোকসানা আক্তার', 'rangpur', 'পীরগঞ্জ', 25],
            ['01911000023', 'মোস্তফা কামাল', 'jashore', 'ঝিকরগাছা', 12],
            ['01911000024', 'শাহানা পারভীন', 'sylhet', 'বিশ্বনাথ', 6],
            ['01911000025', 'হাবিবুর রহমান', 'cumilla', 'চান্দিনা', 0],
        ];

        foreach ($people as [$mobile, $name, $district, $upazila, $days]) {
            $user = User::query()->firstOrCreate(['mobile' => '+88'.$mobile], [
                'name' => $name,
                'password' => self::PASSWORD,
                'district' => $district,
                'upazila' => $upazila,
            ]);

            if ($user->wasRecentlyCreated) {
                $user->forceFill([
                    'mobile_verified_at' => $days > 0 ? now()->subDays($days) : null,
                    'created_at' => now()->subDays($days),
                    'last_login_at' => $days > 0 ? now()->subDays(max(0, $days - 3)) : null,
                ])->save();
            }
        }

        // One account locked by support: many wrong invites sent from it.
        $locked = User::query()->where('mobile', '+8801911000023')->first();

        if ($locked && $locked->status === 'active') {
            $reason = 'অনেকগুলো ভুয়া আমন্ত্রণ পাঠানো হয়েছে, মালিকের অনুরোধে বন্ধ';
            $locked->forceFill(['status' => 'locked', 'locked_at' => now()->subDays(2), 'locked_reason' => $reason])->save();

            $admin = User::query()->where('mobile', '+8801711000009')->first();
            Audit::record('admin.user.locked', $locked,
                summary: $locked->name.'-এর অ্যাকাউন্ট বন্ধ করা হয়েছে',
                changes: ['status' => ['active', 'locked']],
                meta: ['reason' => $reason, 'devices' => 0],
                business: false,
                actor: $admin,
                actorType: $admin ? 'admin' : 'system');
        }
    }
}
