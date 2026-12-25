<?php

namespace App\Modules\Tenants\Tests;

use App\Modules\Properties\Support\Units;
use App\Modules\RentBills\Tests\RentBillSetup;
use App\Modules\RentCharges\Models\RentCharge;
use App\Modules\RentCharges\Support\Charges;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\RentRepairs\Support\Costs;
use App\Modules\RentRepairs\Support\Repairs;
use App\Modules\RentTaxes\Support\Taxes;
use App\Modules\Tenants\Support\Tenancies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M55 The lists of a landlord with many flats ask the database no more often than with a few. Added by hand (batch 34). */
class RentManyTest extends TestCase
{
    use RefreshDatabase;
    use RentBillSetup;

    private const PAGES = ['rent_houses', 'rent_units', 'rent_tenants', 'rent_tenants/print', 'rent_agreements', 'rent_agreements/print', 'rent_advances', 'rent_advances/print', 'rent_bills', 'rent_bills?month=2026-11', 'rent_bills/receipts', 'rent_bills/report?by=tenant', 'rent_bills/take', 'rent_dues', 'rent_dues/print',
        'rent_charges', 'rent_charges/meters', 'rent_charges/many', 'rent_repairs', 'rent_costs?month=2026-12', 'rent_costs/create', 'rent_profit', 'rent_taxes', 'rent_repairs/create', 'rent_agreements/create'];

    private function fill(int $from, int $until): void
    {
        $by = $this->rentUserId;

        for ($i = $from; $i <= $until; $i++) {
            $unit = Units::add($this->house, ['number' => 'C'.$i, 'kind' => 'flat', 'floor' => 2], $by);
            $t = Tenancies::moveIn($unit, ['name' => 'নাম '.$i, 'mobile' => sprintf('+88017110%05d', $i), 'from' => '2026-06-01'], $by);
            $this->agree($t, 9000_00, '2026-06-01', ['ends_on' => '2027-01-20', 'advance' => 20000_00, 'rise_kind' => 'percent', 'rise' => 10.0, 'rise_every' => 6]);
            RentEntries::advance($t, 9000_00, ['day' => '2026-11-02', 'account_id' => $this->cash()], $by);
            Charges::add($unit, ['kind' => 'water', 'way' => RentCharge::FIXED, 'sum' => 417_00, 'from_month' => '2026-11'], $by);
            $this->billFor('2026-11', $t);
            $this->pay(1000_00, '2026-12-05', $t);
            $repair = Repairs::add($this->rent, ['place' => (string) $unit->getKey(), 'kind' => 'water', 'words' => 'কলের কাজ', 'asked_on' => '2026-12-20', 'state' => 'done', 'payer' => 'tenant', 'tenant_paisa' => 503_00, 'form_key' => (string) Str::uuid()], $by);
            Costs::write($this->rent, ['kind' => 'repair', 'paisa' => 611_00, 'day' => '2026-12-21', 'account_id' => $this->cash(), 'form_key' => (string) Str::uuid()], $by, null, $repair);
            Taxes::add($this->rent, ['house_id' => (string) $this->house->getKey(), 'kind' => ['holding', 'land', 'licence', 'insurance', 'other'][$i % 5], 'year' => (string) (2000 + $i), 'form_key' => (string) Str::uuid(), 'parts' => [1 => ['due_on' => '2026-12-28', 'paisa' => 919_00]]], $by);
        }
    }

    /** @return array<string, int> */
    private function asked(): array
    {
        $out = [];

        foreach (self::PAGES as $page) {
            $this->freshAccess();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $status = $this->get('/panel/'.$page)->getStatusCode();
            $out[$page] = $status === 200 ? count(DB::getQueryLog()) : -$status;
            DB::disableQueryLog();
        }

        return $out;
    }

    public function test_the_lists_do_not_ask_once_for_each_flat(): void
    {
        $this->setUpRent();
        $this->fill(1, 3);
        $few = $this->asked();
        $this->fill(4, 18);
        $many = $this->asked();
        $this->assertSame([], array_filter($few, fn (int $n) => $n < 0));
        $more = [];

        foreach ($many as $page => $n) {
            $n - $few[$page] >= 8 && $more[$page] = $few[$page].' > '.$n;
        }

        $this->assertSame([], $more);
    }
}
