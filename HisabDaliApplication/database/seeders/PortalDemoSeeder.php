<?php

namespace Database\Seeders;

use App\Models\Membership;
use App\Models\Party;
use App\Models\PlatformAdmin;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Sample people for trying the panel and the admin panel on a local
 * computer. Every account's password is "hisab1234". Never run this on a
 * live server: DatabaseSeeder calls it only in "local".
 *
 *   01711000001  রহিম উদ্দিন   owner of "রহিম ট্রেডার্স" (retail shop)
 *   01711000002  করিম মিয়া     staff, Manager
 *   01711000003  সালমা বেগম    staff, Data entry
 *   01711000004  জামাল হোসেন   staff, stopped
 *   01711000005  নাসির আহমেদ   invited, not joined yet (no account)
 *   01711000009  প্রধান অ্যাডমিন   admin, Super admin (links the authenticator at first sign-in)
 *   01711000010  দ্বিতীয় অ্যাডমিন  admin, Super admin (sample; the real second super admin is still to be named)
 *   01711000011  সাপোর্ট অ্যাডমিন   admin, Support
 */
class PortalDemoSeeder extends Seeder
{
    public const PASSWORD = 'hisab1234';

    public function run(): void
    {
        $owner = $this->person('01711000001', 'রহিম উদ্দিন');

        $business = BusinessSetup::create($owner, [
            'name' => 'রহিম ট্রেডার্স',
            'type' => 'retail',
            'district' => 'dhaka',
            'upazila' => 'সাভার',
            'address' => 'বাজার রোড, সাভার',
        ]);

        $roles = Role::withoutGlobalScope('business')->where('business_id', $business->getKey())->pluck('id', 'key');
        CurrentBusiness::set($business, Membership::withoutGlobalScope('business')->where('user_id', $owner->getKey())->first());

        $this->staff('01711000002', 'করিম মিয়া', $roles['manager'], Membership::ACTIVE, $owner);
        $this->staff('01711000003', 'সালমা বেগম', $roles['data_entry'], Membership::ACTIVE, $owner);
        $this->staff('01711000004', 'জামাল হোসেন', $roles['viewer'], Membership::REMOVED, $owner, 'দোকানের কাজ ছেড়ে দিয়েছেন');
        $this->staff('01711000005', 'নাসির আহমেদ', $roles['data_entry'], Membership::INVITED, $owner);

        // M10.01 sample parties with earlier balances (BN-09).
        foreach ([
            ['নাসির পাইকার', '01811000101', 'সাভার বাজার', ['customer'], 'receive', 3000, 'নাসির স্টোর'],
            ['সোহেল রানা', '01811000102', 'হেমায়েতপুর', ['customer'], 'receive', 1250.50, null],
            ['মিনা বেগম', null, 'আশুলিয়া', ['customer'], null, 0, null],
            ['জামাল হক', '01811000104', 'সাভার', ['customer', 'supplier'], 'receive', 600, 'জামাল বীজ ভান্ডার'],
            ['বাদল এন্টারপ্রাইজ', '01811000105', 'কারওয়ান বাজার', ['supplier'], 'pay', 12500, 'বাদল এন্টারপ্রাইজ'],
            ['হারুন ট্রেডার্স', '01811000106', 'মিরপুর', ['supplier'], 'pay', 4800, null],
            ['গ্রাম সমিতি', null, 'সাভার', ['lender'], 'pay', 20000, null],
            ['মতিন মিয়া', '01811000108', 'ধামরাই', ['borrower'], 'receive', 5000, null],
        ] as [$name, $mobile, $village, $partyRoles, $side, $amount, $trade]) {
            $party = new Party(['name' => $name, 'mobile' => $mobile ? '+88'.$mobile : null, 'village' => $village, 'trade_name' => $trade]);
            if ($amount > 0) {
                $party->forceFill(['opening_side' => $side, 'opening_amount' => $amount, 'opening_date' => '2026-12-01', 'opening_note' => 'পুরনো খাতা থেকে']);
            }
            $party->save();
            $party->roles()->createMany(array_map(fn ($r) => ['role_key' => $r], $partyRoles));
        }

        CurrentBusiness::clear();

        $first = $this->admin('01711000009', 'প্রধান অ্যাডমিন', ['super'], null);
        $this->admin('01711000010', 'দ্বিতীয় অ্যাডমিন', ['super'], $first);
        $this->admin('01711000011', 'সাপোর্ট অ্যাডমিন', ['support'], $first);
    }

    private function person(string $mobile, string $name): User
    {
        $user = User::query()->firstOrCreate(['mobile' => '+88'.$mobile], [
            'name' => $name,
            'password' => Hash::make(self::PASSWORD),
            'district' => 'dhaka',
            'upazila' => 'সাভার',
        ]);

        // The sign-in code is a sample for now, so mark the number as proved.
        $user->forceFill(['mobile_verified_at' => now()])->save();

        return $user;
    }

    private function staff(string $mobile, string $name, string $roleId, string $status, User $owner, ?string $reason = null): void
    {
        $user = $status === Membership::INVITED ? null : $this->person($mobile, $name);

        $membership = new Membership(['name' => $name, 'mobile' => '+88'.$mobile, 'role_id' => $roleId]);
        $membership->forceFill([
            'user_id' => $user?->getKey(),
            'status' => $status,
            'invited_by' => $owner->getKey(),
            'invite_expires_at' => $status === Membership::INVITED ? now()->addDays(Membership::INVITE_DAYS) : null,
            'joined_at' => $status === Membership::INVITED ? null : now()->subDays(20),
            'removed_at' => $status === Membership::REMOVED ? now()->subDays(3) : null,
            'removed_reason' => $reason,
        ])->save();
    }

    private function admin(string $mobile, string $name, array $roles, ?User $grantedBy): User
    {
        $user = $this->person($mobile, $name);

        $admin = new PlatformAdmin(['mobile' => $user->mobile, 'roles' => $roles, 'reason' => 'নমুনা অ্যাডমিন, শুধু নিজের কম্পিউটারে পরীক্ষার জন্য']);
        $admin->forceFill([
            'user_id' => $user->getKey(),
            'name' => $name,
            'status' => PlatformAdmin::ACTIVE,
            'granted_by' => $grantedBy?->getKey(),
        ])->save();

        return $user;
    }
}
