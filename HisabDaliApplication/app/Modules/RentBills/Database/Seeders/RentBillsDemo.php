<?php

namespace App\Modules\RentBills\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Meters\Models\Meter;
use App\Modules\Meters\Support\MeterReadings;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentBills\Models\RentBill;
use App\Modules\RentBills\Support\Proposal;
use App\Modules\RentBills\Support\RentBills;
use App\Modules\RentBills\Support\Taking;
use App\Modules\RentCharges\Support\ChargeBook;
use App\Modules\RentCharges\Support\Charges;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Tenants\Support\Tenancies;
use Carbon\CarbonImmutable;

/**
 * Local demo for M55.03 and M55.04, called from RentDemoSeeder: water and
 * garbage for every unit that is let, two sub-meters, the bills of three
 * months; the second tenant is behind, the third paid ahead. Safe to run
 * again. Added by hand (batch 34).
 */
final class RentBillsDemo
{
    public static function fill(Business $business, string $userId): void
    {
        if (RentBill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $first = CarbonImmutable::parse(RentSettings::today())->startOfMonth();
        $months = [$first->subMonths(2), $first->subMonth(), $first];
        $from = $first->subMonths(2)->format('Y-m');
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');
        $tenants = Tenancies::now($business)->filter(fn (RentTenancy $t) => $t->from_on->toDateString() <= $months[0]->toDateString())->values();
        $meters = [];

        // The flats and the shop first: a shared room has no meter of its own.
        foreach ($tenants->unique('unit_id')->sortBy(fn (RentTenancy $t) => $t->unit->shared ? 1 : 0)->values() as $i => $t) {
            Charges::add($t->unit, ['kind' => 'water', 'way' => 'fixed', 'sum' => 300_00, 'from_month' => $from], $userId);
            Charges::add($t->unit, ['kind' => 'garbage', 'way' => 'fixed', 'sum' => 100_00, 'from_month' => $from], $userId);

            if ($i < 2) {
                $name = $t->unit->fullLabel().', বিদ্যুৎ';

                // The meters of an earlier demo stay when only the bills are gone (a migration taken back).
                if (Meter::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
                    continue;
                }

                $meter = Charges::meter($t->unit, 'power', ['name' => $name, 'unit_price' => '8.00'], $userId);
                Charges::add($t->unit, ['kind' => 'power', 'way' => 'meter', 'meter_id' => (string) $meter->getKey(), 'from_month' => $months[1]->format('Y-m')], $userId);
                MeterReadings::record($business, $meter, ['reading_on' => $months[0]->addDays(27)->toDateString(), 'reading_value' => (1200 + 300 * $i) * 1000], $userId);
                $meters[] = $meter;
            }
        }

        foreach ($months as $n => $month) {
            foreach ($n === 0 ? [] : $meters as $i => $meter) {
                MeterReadings::record($business, $meter, ['reading_on' => $month->toDateString(), 'reading_value' => (1200 + 300 * $i + $n * (110 + 15 * $i)) * 1000], $userId);
            }

            foreach ($tenants as $i => $t) {
                $p = Proposal::for($t, $month->format('Y-m'), new ChargeBook($business, $month->format('Y-m'), [(string) $t->unit_id]));
                $lines = Proposal::ready($p);
                $lines === [] || RentBills::make($t, $month->format('Y-m'), ['lines' => $lines, 'due_on' => $p['due_on'], 'day' => $month->toDateString()], $userId);
                // The second one is behind since last month, the others pay; this month only the third has.
                $due = RentBills::account($t)['due'];

                if ($due > 0 && ($n === 0 || ($n === 1 && $i !== 1) || $i === 2)) {
                    Taking::take($t, $due + ($n === 2 ? 2000_00 : 0), ['day' => min($month->addDays(5)->toDateString(), RentSettings::today()), 'account_id' => $cash], $userId);
                }
            }
        }
    }
}
