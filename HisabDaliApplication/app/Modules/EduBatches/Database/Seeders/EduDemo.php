<?php

namespace App\Modules\EduBatches\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Local only: what the demo seeders of a school and of a coaching centre have in common. Everything is invented. Added by hand (batch 43). */
final class EduDemo
{
    private const OWNER = '+8801711000001';

    /** One of the demo houses, or null before its seeder ran. */
    public static function business(string $name): ?Business
    {
        return Business::query()->where('name', $name)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', self::OWNER)->select('id'))->first();
    }

    /**
     * Makes the business when it is not there and fills it once. When its
     * classes, students or vouchers are there already (also vouchers of an
     * earlier run whose tables were rolled back) nothing is written.
     *
     * @param  Closure(Business, string): void  $fill  business, user id
     */
    public static function once(string $name, string $type, string $module, Closure $fill): void
    {
        $owner = User::query()->where('mobile', self::OWNER)->first();

        if ($owner === null) {
            return;
        }

        $business = self::business($name) ?? BusinessSetup::create($owner, ['name' => $name, 'type' => $type, 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'নমুনা রোড']);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => $module], ['enabled' => true]);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            $there = Groups::query($business, $type)->exists() || Students::query($business, $type)->exists() || Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists();
            $there || DB::transaction(function () use ($business, $owner, $fill) {
                BusinessBooks::setUp($business);
                $fill($business, (string) $owner->getKey());
            });
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /**
     * Somebody is admitted with the consent of the guardian on paper.
     *
     * @param  array{0: string, 1: string, 2: string, 3: string}  $who  name, relation, guardian, mobile
     * @param  list<string>  $groups
     * @param  array<string, mixed>  $more
     */
    public static function admit(Business $b, string $house, array $who, array $groups, string $on, bool $sms, string $by, array $more = []): void
    {
        [$name, $relation, $guardian, $mobile] = $who;
        Students::admit($b, $house, $more + ['name' => $name, 'relation' => $relation, 'guardian_name' => $guardian, 'guardian_mobile' => $mobile, 'groups' => $groups, 'on' => $on, 'consent' => ['how' => 'paper', 'sms' => $sms], 'form_key' => (string) Str::uuid()], $by);
    }
}
