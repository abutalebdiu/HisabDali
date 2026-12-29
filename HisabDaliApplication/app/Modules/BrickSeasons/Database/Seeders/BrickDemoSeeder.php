<?php

namespace App\Modules\BrickSeasons\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\BrickCosts\Support\Costs;
use App\Modules\BrickDadons\Database\Seeders\BrickDadonDemo;
use App\Modules\BrickGoods\Database\Seeders\BrickGoodsDemo;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\Kiln;
use App\Modules\BrickSeasons\Support\KilnWork;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Database\Seeders\WorkWagesDemo;
use App\Modules\WorkWages\Support\Trades;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M72: "নমুনা ইটভাটা" of রহিম উদ্দিন, without HR and purchases
 * (classes, stock and trucks sold: BrickGoodsDemo, batch 43): the season before, closed; the one that runs with three weeks of
 * raw bricks, some lost in the rain, a round that was taken out and one in the
 * fire, coal, soil, a truck and power; then sardars with money ahead and
 * wages. Every name, number and sum is invented and marked নমুনা: nobody
 * should reckon a kiln by it. Safe to run again. Added by hand (batch 42).
 */
class BrickDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা ইটভাটা';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'brick', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'নমুনা মাঠ']);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M72'], ['enabled' => true]);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            // Its vouchers may be there from an earlier run whose tables were rolled back: then they are left as they are.
            $there = Seasons::query($business)->exists() || Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists();
            $there || DB::transaction(fn () => self::fill($business, (string) $owner->getKey()));
            class_exists(BrickGoodsDemo::class) && BrickGoodsDemo::fill($business, (string) $owner->getKey()); // batch 43 (M72.04)
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo kiln, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    private static function fill(Business $b, string $by): void
    {
        BusinessBooks::setUp($b);
        $today = CarbonImmutable::now('Asia/Dhaka');
        $day = fn (int $ago) => $today->subDays($ago)->toDateString();
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('code', '1010')->value('id');
        // Money to pay with, so that the demo cash is not below zero.
        Vouchers::create($b, 'opening_balance', ['voucher_date' => $day(401), 'notes' => 'নমুনা: শুরুর টাকা'], [['line_kind' => 'account', 'side' => 'debit', 'account_id' => $cash, 'amount_paisa' => 90000000]], $by);

        $form = fn (int $ago, array $more) => $more + ['form_key' => (string) Str::uuid(), 'day' => $day($ago), 'words' => 'নমুনা'];
        $cost = fn (BrickSeason $s, int $ago, string $kind, int $taka, array $more = []) => Costs::write($b, $s, $form($ago, $more + ['kind' => $kind, 'paisa' => $taka * 100, 'pay' => 'now', 'account_id' => $cash]), $by);
        $season = fn (string $name, int $start, int $end) => Seasons::create($b, ['form_key' => (string) Str::uuid(), 'name' => $name, 'starts_on' => $day($start), 'ends_on' => $day($end), 'note' => 'নমুনা'], $by);

        // The season before: all is over.
        $old = $season('নমুনা আগের মৌসুম', 400, 220);

        foreach ([390 => 60000, 360 => 80000, 330 => 60000] as $ago => $n) {
            KilnWork::made($old, $form($ago, ['qty' => $n]), $by);
        }

        KilnWork::lost($old, $form(325, ['qty' => 5000, 'why' => 'rain']), $by);
        $round = KilnWork::load($old, $form(320, ['qty' => 195000, 'fire_on' => $day(318), 'out_on' => $day(295)]), $by);
        KilnWork::out($round, $form(290, ['good' => 95000, 'broken' => 3000]), $by);
        KilnWork::out($round, $form(280, ['good' => 91000, 'broken' => 6000]), $by);
        $cost($old, 380, 'soil', 60000, ['qty' => '60', 'unit' => 'truck']);
        $cost($old, 322, 'coal', 240000, ['qty' => '20', 'unit' => 'ton', 'lot' => (string) $round->getKey()]);
        $cost($old, 321, 'truck', 18000);
        Seasons::close($old, null);
        // As if it had been closed on its day.
        $old->refresh()->forceFill(['closed_on' => $day(220)])->save();
        $old->operation->forceFill(['ends_on' => $day(220)])->save();

        // This season.
        $now = $season('নমুনা চলতি মৌসুম', 30, -120);
        [$maker, $loader, $taker] = array_map(fn ($s) => (string) $s->party_id, BrickDadonDemo::sardars($b));

        for ($ago = 24; $ago >= 1; $ago--) {
            $ago === 14 || KilnWork::made($now, $form($ago, ['qty' => 9000 + ($ago % 4) * 500, 'party_id' => $maker]), $by);
        }

        KilnWork::lost($now, $form(14, ['qty' => 4000, 'why' => 'rain']), $by);
        KilnWork::counted($now, $form(0, ['counted' => Kiln::now($now)['field'] - 700, 'words' => 'নমুনা: মাঠে গোনা হয়েছে']), $by);
        $first = KilnWork::load($now, $form(13, ['qty' => 85000, 'party_id' => $loader, 'fire_on' => $day(12), 'out_on' => $day(6)]), $by);
        KilnWork::out($first, $form(4, ['good' => 41000, 'broken' => 1800, 'party_id' => $taker]), $by);
        KilnWork::out($first, $form(2, ['good' => 36500, 'broken' => 2200, 'party_id' => $taker]), $by);
        $second = KilnWork::load($now, $form(3, ['qty' => 70000, 'party_id' => $loader, 'fire_on' => $day(1)]), $by);
        $cost($now, 28, 'land', 40000);
        $cost($now, 27, 'soil', 35000, ['qty' => '32', 'unit' => 'truck']);
        $cost($now, 15, 'coal', 132000, ['qty' => '10', 'unit' => 'ton', 'lot' => (string) $first->getKey(), 'pay' => 'owed', 'who' => 'নমুনা কয়লা ঘর', 'account_id' => null]);
        $cost($now, 5, 'coal', 105000, ['qty' => '8', 'unit' => 'ton', 'lot' => (string) $second->getKey()]);
        $cost($now, 5, 'truck', 9000);
        $cost($now, 2, 'power', 6500);

        BrickDadonDemo::fill($b, $by);
        class_exists(WorkWagesDemo::class) && WorkWagesDemo::fill($b, Trades::BRICK, $by);
    }
}
