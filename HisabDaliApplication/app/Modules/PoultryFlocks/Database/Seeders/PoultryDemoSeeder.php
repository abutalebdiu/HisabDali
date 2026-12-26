<?php

namespace App\Modules\PoultryFlocks\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Support\Records;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M57: "নমুনা পোল্ট্রি খামার" of রহিম উদ্দিন with a broiler
 * flock of 1,000 on day 24, a layer flock of 500 of 30 weeks, and a broiler
 * flock that is sold. Every number and name is invented and marked নমুনা: no
 * advice on feed or weight. Safe to run again. Added by hand (batch 35).
 */
class PoultryDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা পোল্ট্রি খামার';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'poultry', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'মাওনা চৌরাস্তা']);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M57'], ['enabled' => true]);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            $by = (string) $owner->getKey();
            Flocks::all($business)->isNotEmpty() || DB::transaction(fn () => self::fill($business, $by));

            foreach (['App\\Modules\\CarePlans\\Database\\Seeders\\CarePlansDemo' => 'poultry', 'App\\Modules\\PoultryEggs\\Database\\Seeders\\PoultrySalesDemo' => 'fill', 'App\\Modules\\FeedDealers\\Database\\Seeders\\FeedDealersDemo' => 'fill'] as $more => $do) {
                class_exists($more) && $more::$do($business, $by);
            }
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo farm, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    private static function fill(Business $farm, string $by): void
    {
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $farm->getKey())->where('code', '1010')->value('id');
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $money = ['pay' => 'now', 'payment_account_id' => $cash];
        $start = fn (array $data): LivestockBatch => Flocks::start($farm, $data + $money + ['form_key' => (string) Str::uuid(), 'plan_id' => 'none', 'note' => 'নমুনা তথ্য'], $by);
        $write = fn (LivestockBatch $b, string $kind, int $ago, array $data) => Records::write($b->unit, $b, $kind, $data + ['form_key' => (string) Str::uuid(), 'done_on' => $day($ago)], $by);
        // Feed of several days bought at once: one voucher a week is enough for a demo.
        $feed = fn (LivestockBatch $b, int $ago, float $kg, int $taka) => $write($b, 'feed', $ago, ['name' => 'মুরগির ফিড (নমুনা)', 'qty' => $kg, 'unit' => 'kg', 'source' => 'bought', 'cost_paisa' => $taka * 100] + $money);

        // Sold and finished three weeks ago.
        $done = $start(['shed' => 'দক্ষিণ শেড (নমুনা)', 'use' => 'broiler', 'title' => 'ব্রয়লার, আগের ব্যাচ (নমুনা)', 'starts_on' => $day(56), 'age_days' => 1, 'bought' => 800, 'free' => 16, 'dead' => 4, 'amount_paisa' => 3600000, 'party_name' => 'হ্যাচারি (নমুনা)', 'breed' => 'Cobb 500', 'target_days' => 33]);
        foreach ([[50, 160.0, 10700], [43, 480.0, 31900], [36, 850.0, 56100], [28, 820.0, 54100]] as [$ago, $kg, $taka]) {
            $feed($done, $ago, $kg, $taka);
        }
        $write($done, 'death', 45, ['heads' => 9, 'cause' => 'জানা নেই']);
        $write($done, 'weight', 30, ['qty' => 1.4, 'sample' => 20]);
        $write($done, 'weight', 24, ['qty' => 1.75, 'sample' => 20]);
        Trades::write($farm, $done, ['form_key' => (string) Str::uuid(), 'kind' => LivestockTrade::SALE, 'what' => 'heads', 'done_on' => $day(23), 'lines' => [['heads' => 800, 'qty' => '1410', 'amount_paisa' => 23265000]], 'party_name' => 'পাইকার (নমুনা)', 'note' => 'নমুনা'] + $money, $by);
        Flocks::finish($farm, $done, $day(22), ['home' => 3], $by);

        // Day 24 of 1,000 broilers.
        $new = $start(['shed' => 'উত্তর শেড (নমুনা)', 'use' => 'broiler', 'title' => 'ব্রয়লার, এই ব্যাচ (নমুনা)', 'starts_on' => $day(23), 'age_days' => 1, 'bought' => 1000, 'free' => 20, 'dead' => 6, 'amount_paisa' => 4400000, 'party_name' => 'হ্যাচারি (নমুনা)', 'breed' => 'Ross 308', 'target_days' => 32]);
        foreach (range(22, 0) as $ago) {
            $n = 23 - $ago;
            $write($new, 'feed', $ago, ['qty' => round(12 + 4.6 * $n, 1), 'unit' => 'kg', 'source' => 'none', 'name' => 'মুরগির ফিড (নমুনা)']);
            $write($new, 'drink', $ago, ['qty' => round(26 + 9.4 * $n)]);
            $n % 5 === 0 && $write($new, 'death', $ago, ['heads' => 1 + $n % 3, 'cause' => 'জানা নেই']);
            $n % 7 === 0 && $write($new, 'weight', $ago, ['qty' => [7 => 0.18, 14 => 0.47, 21 => 0.92][$n], 'sample' => 20]);
        }

        // Layers of 30 weeks that were there before HisabDali.
        $layers = $start(['shed' => 'লেয়ার ঘর (নমুনা)', 'use' => 'layer', 'title' => 'লেয়ার ব্যাচ (নমুনা)', 'starts_on' => $day(20), 'age_days' => 190, 'was_there' => true, 'heads' => 500, 'before_paisa' => 38000000, 'breed' => 'Hy-Line']);
        foreach (range(19, 0) as $ago) {
            $write($layers, 'drink', $ago, ['qty' => 100 + $ago % 4]);
            $ago % 7 === 5 ? $feed($layers, $ago, 385, 21200) : null;
        }
        $write($layers, 'death', 9, ['heads' => 1, 'cause' => 'জানা নেই']);
    }
}
