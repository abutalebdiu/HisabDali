<?php

namespace App\Modules\FatCattle\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\FatCattle\Support\FatBuys;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatWeights\Support\Weighings;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Local demo for M59: "নমুনা গরু মোটাতাজাকরণ" of রহিম উদ্দিন with one lot of
 * five bulls bought at a haat and three weighings; feed, sales and bookings
 * come from the other parts. All of it is invented and marked নমুনা. Safe to
 * run again. Added by hand (batch 36).
 */
class FatDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা গরু মোটাতাজাকরণ';

    /** Name, colour, teeth, price in taka, kilos when bought, kilos grown in a month. */
    private const BULLS = [['নমুনা কালু', 'কালো', 'দুই দাঁত', 78000, 210, 21], ['নমুনা লালু', 'লাল', 'দুই দাঁত', 82000, 222, 19], ['নমুনা ধলু', 'সাদা', 'চার দাঁত', 96000, 254, 22], ['নমুনা বাদশা', 'কালো-সাদা', 'দুই দাঁত', 88500, 236, 8], ['নমুনা রাজা', 'বাদামি', 'চার দাঁত', 104000, 271, 24]];

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'cattle', 'district' => 'pabna', 'upazila' => 'ঈশ্বরদী', 'address' => 'নমুনা গ্রাম']);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            $by = (string) $owner->getKey();
            LivestockUnit::query()->exists() || $this->fill($business, $by);

            // Feed, treatment and labour (M59.02), then sales and bookings (M59.04) of the other parts.
            foreach (['App\\Modules\\FatCosts\\Database\\Seeders\\FatCostsDemo', 'App\\Modules\\FatSales\\Database\\Seeders\\FatSalesDemo'] as $more) {
                class_exists($more) && $more::fill($business, $by);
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

    private function fill(Business $business, string $by): void
    {
        $today = CarbonImmutable::parse(LivestockSettings::today());
        $ago = fn (int $days) => $today->subDays($days)->toDateString();
        BusinessBooks::setUp($business);
        $cash = (string) SystemAccounts::ensure($business, '1010')->getKey();

        // Money to buy with, so that the demo cash is not below zero.
        Vouchers::create($business, 'opening_balance', ['voucher_date' => $ago(95), 'notes' => 'নমুনা: শুরুর টাকা'], [['line_kind' => 'account', 'side' => 'debit', 'account_id' => $cash, 'amount_paisa' => 90000000]], $by);

        FatBuys::write($business, [
            'form_key' => (string) Str::uuid(), 'done_on' => $ago(92), 'place' => 'haat', 'place_name' => 'নমুনা হাট', 'lot_name' => 'কোরবানি (নমুনা)', 'party_name' => 'নমুনা বেপারী', 'pay' => 'part', 'paid_paisa' => 40000000, 'payment_account_id' => $cash,
            'toll_paisa' => 1250000, 'broker_paisa' => 300000, 'transport_paisa' => 650000, 'shared' => 'price', 'note' => 'নমুনা তথ্য',
            'rows' => array_map(fn (array $b, int $i) => ['name' => $b[0], 'tag' => 'M-0'.($i + 1), 'kind' => 'cow', 'sort' => 'bull', 'breed' => 'দেশি', 'colour' => $b[1], 'teeth' => $b[2], 'born_on' => $ago(92 + 700 + 30 * $i), 'price_paisa' => $b[3] * 100, 'kg' => $b[4], 'how' => 'scale'], self::BULLS, array_keys(self::BULLS)),
        ], $by);

        $units = FatCattle::all($business)->keyBy(fn (LivestockUnit $u) => $u->asset->name);

        foreach ([62, 32, 2] as $i => $days) {
            $rows = [];

            foreach (self::BULLS as $b) {
                $rows[(string) $units[$b[0]]->getKey()] = ['kg' => (float) ($b[4] + $b[5] * ($i + 1)), 'how' => 'scale', 'girth' => null, 'length' => null];
            }

            Weighings::write($business, $ago($days), $rows, [], $by);
        }
    }
}
