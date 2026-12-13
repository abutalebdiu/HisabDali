<?php

namespace App\Modules\Meters\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Meters\Models\Meter;
use App\Modules\Meters\Support\MeterReadings;
use App\Modules\Meters\Support\Meters;
use App\Modules\RecurringBills\Models\RecurringBill;
use App\Modules\Stock\Support\Num;
use App\Support\Access\CurrentBusiness;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * Local demo for M13.14 on the demo shop "রহিম ট্রেডার্স" (SRS AC-M13.14-01):
 *
 *  - "দোকানের বিদ্যুৎ মিটার": postpaid, ৳8.5000 a unit, ৳150.00 fixed, linked
 *    to the variable bill "পল্লী বিদ্যুৎ বিল" when RecurringBillDemoSeeder
 *    made it; readings on the 1st of the last three months (12,145 →
 *    12,245 → 12,345 → 12,445 kWh: 100 units a month, estimate ৳1,000.00);
 *  - its sub-meters "গুদামের মিটার" and "উপরের ফ্ল্যাটের মিটার" with readings
 *    on the same days (40 and 35 units a month);
 *  - "বাসার প্রিপেইড মিটার": prepaid, one ৳1,000.00 recharge from cash
 *    (1010) with 120 units and a token number (an EX voucher);
 *  - "পানির মিটার": water, ঘনমিটার, ৳15 a unit, one reading.
 *
 * Added by hand. Guarded: nothing happens without the tables, the shop, its
 * owner or a cash account, and it stops when the shop already has meters,
 * so it is safe to run again. Run it after RecurringBillDemoSeeder.
 */
class MeterDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('meters') || ! Schema::hasTable('vouchers')) {
            return;
        }

        $shop = Business::query()->where('name', 'রহিম ট্রেডার্স')->first();
        $owner = $shop ? User::query()->find($shop->owner_id) : null;

        if (! $shop || $shop->status !== 'active' || ! $owner) {
            $this->command?->warn('MeterDemoSeeder: রহিম ট্রেডার্স or its owner is missing or not active; no demo meters.');

            return;
        }

        if (Meter::withoutGlobalScope('business')->where('business_id', $shop->getKey())->exists()) {
            return;
        }

        $membership = Membership::withoutGlobalScopes()->where('business_id', $shop->getKey())->where('user_id', $owner->getKey())->first();
        $cash = Account::withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('code', '1010')->value('id');

        if (! $membership || ! $cash) {
            $this->command?->warn('MeterDemoSeeder: no owner membership or cash account (1010); run LedgerDemoSeeder first.');

            return;
        }

        CurrentBusiness::set($shop, $membership);
        Auth::setUser($owner);

        try {
            $this->seed($shop, (string) $cash, (string) $owner->getKey());
        } catch (\Throwable $e) {
            $this->command?->warn('MeterDemoSeeder: skipped, '.$e->getMessage());
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    private function seed(Business $shop, string $cash, string $userId): void
    {
        $bill = RecurringBill::withoutGlobalScope('business')->where('business_id', $shop->getKey())
            ->where('bill_kind', 'electricity')->where('amount_kind', 'variable')->where('active', true)->first();

        $base = ['meter_no' => null, 'parent_meter_id' => null, 'unit_price' => null, 'fixed_charge_paisa' => 0, 'vat_percent' => '0.00', 'recurring_bill_id' => null, 'active' => true];

        $main = Meters::save($shop, null, array_replace($base, [
            'name' => 'দোকানের বিদ্যুৎ মিটার', 'utility' => 'electricity', 'meter_no' => 'PBS-104273', 'kind' => 'postpaid', 'unit' => 'kwh',
            'unit_price' => '8.5000', 'fixed_charge_paisa' => 15000, 'recurring_bill_id' => $bill?->getKey(),
        ]), $userId);
        $store = Meters::save($shop, null, array_replace($base, [
            'name' => 'গুদামের মিটার', 'utility' => 'electricity', 'kind' => 'postpaid', 'unit' => 'kwh', 'parent_meter_id' => $main->getKey(), 'unit_price' => '8.5000',
        ]), $userId);
        $flat = Meters::save($shop, null, array_replace($base, [
            'name' => 'উপরের ফ্ল্যাটের মিটার', 'utility' => 'electricity', 'kind' => 'postpaid', 'unit' => 'kwh', 'parent_meter_id' => $main->getKey(), 'unit_price' => '8.5000',
        ]), $userId);
        $prepaid = Meters::save($shop, null, array_replace($base, [
            'name' => 'বাসার প্রিপেইড মিটার', 'utility' => 'electricity', 'meter_no' => '0137-2210-9981', 'kind' => 'prepaid', 'unit' => 'kwh', 'unit_price' => '7.8900',
        ]), $userId);
        $water = Meters::save($shop, null, array_replace($base, [
            'name' => 'পানির মিটার', 'utility' => 'water', 'meter_no' => 'WASA-77/3', 'kind' => 'postpaid', 'unit' => 'm3', 'unit_price' => '15.0000',
        ]), $userId);

        $today = Carbon::now('Asia/Dhaka')->startOfDay();
        $days = [];
        for ($i = 3; $i >= 0; $i--) {
            $days[] = $today->copy()->subMonths($i)->startOfMonth()->toDateString();
        }

        $readings = [
            [$main, 12145, 100],
            [$store, 3120, 40],
            [$flat, 2210, 35],
        ];

        foreach ($readings as [$meter, $start, $step]) {
            foreach ($days as $n => $day) {
                MeterReadings::record($shop, $meter, [
                    'reading_on' => $day, 'reading_value' => Num::parse((string) ($start + $n * $step), Num::QTY), 'meter_reset' => false,
                ], $userId);
            }
        }

        MeterReadings::record($shop, $water, ['reading_on' => $days[3], 'reading_value' => Num::parse('418.5', Num::QTY), 'meter_reset' => false], $userId);

        MeterReadings::recharge($shop, $prepaid, [
            'amount_paisa' => 100000, 'units_added' => Num::parse('120', Num::QTY), 'recharged_on' => $days[3],
            'payment_account_id' => $cash, 'token_no' => '4821-0937-5520-1184',
        ], $userId);
    }
}
