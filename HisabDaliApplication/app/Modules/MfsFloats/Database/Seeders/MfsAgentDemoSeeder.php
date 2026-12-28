<?php

namespace App\Modules\MfsFloats\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\MfsCommissions\Database\Seeders\MfsCommissionDemo;
use App\Modules\MfsDays\Support\Days;
use App\Modules\MfsEntries\Support\Entries;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\MfsFloats\Support\Drawer;
use App\Modules\MfsFloats\Support\FloatBook;
use App\Modules\MfsFloats\Support\Floats;
use App\Modules\MfsRecharges\Database\Seeders\MfsRechargeDemo;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M65: "নমুনা মোবাইল ব্যাংকিং পয়েন্ট" of রহিম উদ্দিন: three
 * floats, two recharge balances and the drawer, the total of yesterday, which
 * is matched with ৳20 short in the drawer, and a morning of entries today with
 * one float below its limit. Every figure is invented and every float is
 * marked নমুনা. Safe to run again. Added by hand (batch 39).
 */
class MfsAgentDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা মোবাইল ব্যাংকিং পয়েন্ট';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'mfs_agent', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'নমুনা ঠিকানা, মাওনা বাজার']);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M65'], ['enabled' => true]);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            DB::transaction(fn () => self::fill($business, (string) $owner->getKey()));

            // Commission (M65.03) and recharge (M65.04); each fills once.
            foreach ([MfsCommissionDemo::class, MfsRechargeDemo::class] as $more) {
                class_exists($more) && DB::transaction(fn () => $more::fill($business, (string) $owner->getKey()));
            }
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo counter, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    private static function fill(Business $agent, string $by): void
    {
        // Its vouchers may be there from an earlier run whose tables were rolled back: then they are left as they are.
        if (Floats::started($agent) || Voucher::query()->withoutGlobalScope('business')->where('business_id', $agent->getKey())->exists()) {
            return;
        }

        $of = fn (string $kind, string $provider, string $name, int $now, ?int $low) => ['kind' => $kind, 'provider' => $provider, 'name' => $name.' (নমুনা)', 'now' => $now * 100, 'low' => $low === null ? null : $low * 100];
        Floats::start($agent, [
            $of('agent', 'bkash', 'bKash এজেন্ট', 45000, 10000), $of('agent', 'nagad', 'Nagad এজেন্ট', 25000, 8000), $of('agent', 'rocket', 'রকেট এজেন্ট', 12000, 5000),
            $of('recharge', 'gp', 'গ্রামীণফোন রিচার্জ', 4000, 1000), $of('recharge', 'robi', 'রবি রিচার্জ', 2500, 500),
        ], 3000000, $by);
        Floats::setDrawer($agent, (string) Drawer::of($agent)->account_id, 500000);
        [$bkash, $nagad, $rocket, $gp, $robi] = MfsFloat::query()->withoutGlobalScope('business')->where('business_id', $agent->getKey())->inUse()->get()->all();
        $write = fn (MfsFloat $f, string $kind, int $taka, int $n = 1, ?string $day = null) => Entries::write($agent, $f, $kind, $taka * 100, $n, ['key' => (string) Str::uuid(), 'day' => $day], $by);

        $yesterday = Carbon::parse(LedgerReport::today())->subDay()->toDateString();
        foreach ([[$bkash, 'in', 38000, 31], [$bkash, 'out', 29500, 17], [$nagad, 'in', 12000, 11], [$nagad, 'out', 15500, 9], [$rocket, 'in', 4000, 3], [$gp, 'recharge', 1250, 22], [$robi, 'recharge', 640, 12]] as [$f, $kind, $taka, $n]) {
            $write($f, $kind, $taka, $n, $yesterday);
        }
        $should = array_column(FloatBook::day($agent, $yesterday), 'balance', 'id');
        Days::close($agent, $yesterday, ['drawer' => $should['drawer'] - 2000] + $should, $should, [], [], 'নমুনা: ড্রয়ারে ৳২০ কম', (string) Str::uuid(), $by);

        foreach ([[$bkash, 'in', 5000], [$bkash, 'in', 2000], [$nagad, 'out', 3000], [$bkash, 'out', 1000], [$rocket, 'in', 4500], [$nagad, 'in', 500], [$gp, 'recharge', 50], [$robi, 'recharge', 20]] as [$f, $kind, $taka]) {
            $write($f, $kind, $taka);
        }
    }
}
