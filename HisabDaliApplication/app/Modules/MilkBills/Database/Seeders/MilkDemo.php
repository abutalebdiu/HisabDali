<?php

namespace App\Modules\MilkBills\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\DairyMilk\Support\MilkFigures;
use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\MilkBills\Support\MilkBills;
use App\Modules\MilkCustomers\Models\MilkCustomer;
use App\Modules\MilkCustomers\Support\Customers;
use App\Modules\MilkCustomers\Support\Prices;
use App\Modules\MilkRounds\Support\Deliveries;
use App\Modules\MilkRounds\Support\RoundSheet;
use App\Modules\Sales\Support\SalesService;
use Illuminate\Support\Str;

/** M58.05 Local demo only: five daily customers, twenty days of milk and one bill paid in part; everything invented. Called by DairyDemoSeeder with the business open, after the treatment. Twice does nothing. When only the tables of the customers were made anew, the old bill stands in the books: the milk starts after it and no second bill is made. Added by hand (batch 36). */
final class MilkDemo
{
    /** The customer who gets the bill. */
    private const SHOP = 'নমুনা মিষ্টি ঘর';

    public static function fill(Business $business, string $userId): void
    {
        $day = fn (int $n) => now('Asia/Dhaka')->subDays($n)->toDateString();

        if (MilkCustomer::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $billed = LivestockTrade::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('kind', LivestockTrade::SALE)->whereNull('undone_at')->whereHas('party', fn ($q) => $q->where('name', self::SHOP))->max('done_on');
        $first = 20;

        while ($billed !== null && $first > 0 && $day($first) <= substr((string) $billed, 0, 10)) {
            $first--;
        }

        Prices::set($business, null, 8000, $day($first), $userId);

        foreach ([['নমুনা রফিক সাহেব', 'house', 1, null, null], ['নমুনা সালমা আপা', 'house', 1, 0.5, null], ['নমুনা মাস্টার বাড়ি', 'house', 1.5, null, null], [self::SHOP, 'shop', 2, null, 7500], ['নমুনা সংগ্রহকারী', 'collector', 0.5, 1.5, 6800]] as [$name, $kind, $morning, $evening, $price]) {
            Customers::add($business, ['party_name' => $name, 'kind' => $kind, 'morning_litre' => $morning, 'evening_litre' => $evening, 'starts_on' => $day($first), 'price_paisa' => $price, 'note' => 'নমুনা তথ্য'], $userId);
        }

        $all = Customers::all($business);
        $first < 9 || Customers::pause($business, $all[0], $day(9), $day(8), $userId);

        for ($n = $first; $n >= 1; $n--) {
            foreach (MilkFigures::TIMES as $time) {
                $rows = RoundSheet::of($business, $day($n), $time, false)['rows'];
                Deliveries::write($business, $day($n), $time, array_map(fn (array $r) => $r['start'], $rows), [], null, [], ['answer' => 'kept', 'reason' => null], $userId);
            }
        }

        if ($billed !== null) {
            return;
        }

        // The sweet shop pays every two weeks: one bill, a part of it paid.
        $shop = $all[3];
        $sum = MilkBills::preview($business, $day(20), $day(7), (string) $shop->getKey())[(string) $shop->getKey()]['paisa'] ?? 0;
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');

        if ($sum > 0 && $cash !== '') {
            $bill = MilkBills::one($business, $shop, $day(20), $day(7), ['seen' => $sum, 'less' => 0, 'note' => null], (string) Str::uuid(), $userId);
            SalesService::createCollection($business, ['party_id' => (string) $shop->party_id, 'voucher_date' => $day(5), 'payments' => [['account_id' => $cash, 'amount' => Money::toTaka(intdiv($bill->total_paisa, 200) * 100)]], 'notes' => 'নমুনা'], $userId);
        }
    }
}
