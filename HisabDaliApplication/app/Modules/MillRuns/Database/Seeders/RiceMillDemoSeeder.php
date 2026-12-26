<?php

namespace App\Modules\MillRuns\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Modules\MillRuns\Models\MillGood;
use App\Modules\MillRuns\Support\MillGoods;
use App\Modules\MillRuns\Support\Runs;
use App\Modules\PaddyBuys\Support\PaddyBuys;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M61: "নমুনা রাইস মিল ও হিমাগার" of রহিম উদ্দিন: goods, three
 * purchases of paddy, one drying and two millings; then the costs, the cold
 * storage and the page of advances from their own demos. Every name and
 * number is invented and marked নমুনা. Safe to run again. Added by hand
 * (batch 37).
 */
class RiceMillDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা রাইস মিল ও হিমাগার';

    private const MORE = ['App\\Modules\\MillCosts\\Database\\Seeders\\MillCostsDemo', 'App\\Modules\\ColdLots\\Database\\Seeders\\ColdStorageDemo', 'App\\Modules\\SackAdvances\\Database\\Seeders\\SackAdvanceDemo'];

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'ricemill', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'মাওনা বাজার']);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M61'], ['enabled' => true]);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            $by = (string) $owner->getKey();
            DB::transaction(fn () => self::fill($business, $by));

            foreach (self::MORE as $more) {
                class_exists($more) && $more::fill($business, $by);
            }
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo mill, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    /** Goods first; purchases and runs only when the mill has none. */
    private static function fill(Business $mill, string $by): void
    {
        MillGoods::start($mill, MillGoods::START, '50', $by);

        if (PaddyBuys::query($mill)->exists() || Runs::query($mill)->exists() || PaddyBuys::vouchers($mill, null, null)->exists()) {
            return;
        }

        $item = MillGoods::all($mill)->mapWithKeys(fn (MillGood $g) => [$g->kind => (string) $g->item_id])->all();
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $mill->getKey())->where('code', '1010')->value('id');
        // Money to pay with, so that the demo cash is not below zero.
        Vouchers::create($mill, 'opening_balance', ['voucher_date' => $day(40), 'notes' => 'নমুনা: শুরুর টাকা'], [['line_kind' => 'account', 'side' => 'debit', 'account_id' => $cash, 'amount_paisa' => 60000000]], $by);

        // days ago, whose, which paddy, sacks, maunds, off a maund, price of a maund, how paid, taka paid, moisture
        foreach ([[30, 'করিম মিয়া (নমুনা কৃষক)', 'wet_paddy', 62, 80, '1.5', 1150, 'full', 0, '19'], [18, 'সালাম বেপারি (নমুনা)', 'paddy', 100, 150, '1', 1320, 'part', 120000, null], [6, 'হাসান আলী (নমুনা কৃষক)', 'paddy', 40, 60, '0.5', 1340, 'none', 0, null]] as [$ago, $who, $kind, $sacks, $maunds, $off, $price, $pay, $paid, $wet]) {
            PaddyBuys::write($mill, [
                'form_key' => (string) Str::uuid(), 'day' => $day($ago), 'item_id' => $item[$kind], 'sacks' => $sacks, 'gross' => $maunds * 40000, 'off' => Num::parse($off, Num::QTY), 'off_how' => 'maund', 'maund_price_paisa' => $price * 100, 'carriage_paisa' => $maunds * 1000, 'labour_paisa' => $sacks * 800,
                'moisture' => $wet, 'party_name' => $who, 'pay' => $pay, 'paid_paisa' => $paid * 100, 'account_id' => $cash, 'note' => 'নমুনা',
            ], $by);
        }

        $run = fn (string $kind, int $ago, string $in, int $kg, string $out, int $got, array $more) => Runs::write($mill, $more + ['form_key' => (string) Str::uuid(), 'kind' => $kind, 'day' => $day($ago), 'item_id' => $item[$in], 'qty' => $kg * 1000, 'out_item_id' => $item[$out], 'out_qty' => $got * 1000, 'note' => 'নমুনা'], $by);
        // Kilos and taka of a kilo of what came out beside the rice; all invented.
        $beside = fn (int $bran, int $broken, int $husk) => ['beside' => [['item_id' => $item['bran'], 'qty' => $bran * 1000, 'price_paisa' => 1600], ['item_id' => $item['broken'], 'qty' => $broken * 1000, 'price_paisa' => 2800], ['item_id' => $item['husk'], 'qty' => $husk * 1000, 'price_paisa' => 300]], 'way' => 'parboiled'];
        $run('dry', 26, 'wet_paddy', 3000, 'paddy', 2800, ['days' => 3, 'moisture_from' => '19', 'moisture_to' => '13', 'way' => 'sun']);
        $run('mill', 14, 'paddy', 4000, 'rice', 2560, $beside(300, 140, 820));
        $run('mill', 4, 'paddy', 3200, 'rice', 2090, $beside(235, 105, 650));
    }
}
