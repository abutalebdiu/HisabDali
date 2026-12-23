<?php

namespace App\Modules\ChargingGarage\Tests;

use App\Models\Voucher;
use App\Modules\ChargingGarage\Models\ChargingPowerBill;
use App\Modules\ChargingGarage\Support\ChargingSettings;
use App\Modules\ChargingGarage\Support\MonthBills;
use App\Modules\ChargingGarage\Support\MonthSheet;
use App\Modules\ChargingGarage\Support\Power;
use App\Modules\Meters\Models\Meter;
use App\Modules\Meters\Support\MeterReadings;
use App\Modules\Meters\Support\Meters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M40.04 Electricity against income, the month by customer, dues with their age. Added by hand (batch 26). */
class PowerTest extends TestCase
{
    use ChargingSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $more */
    private function meter(array $more = []): Meter
    {
        return Meters::save($this->business, null, $more + ['name' => 'গ্যারেজের মিটার', 'utility' => 'electricity', 'kind' => 'postpaid', 'unit' => 'kwh', 'fixed_charge_paisa' => 0, 'vat_percent' => '0', 'active' => true], (string) $this->user->id);
    }

    private function read(Meter $meter, string $day, int $value): void
    {
        MeterReadings::record($this->business, $meter, ['reading_on' => $day, 'reading_value' => $value * 1000, 'confirm_unusual' => true], (string) $this->user->id);
    }

    /** @return array<string, mixed> */
    private function december(): array
    {
        return Power::months($this->business, '2026-12', '2026-12')[0];
    }

    public function test_units_and_bill_of_the_meter_against_income(): void
    {
        $this->prices();
        $row = $this->december();
        $this->assertSame([null, null, null, 0], [$row['units'], $row['bill'], $row['profit'], $row['income']]);

        $meter = $this->meter(['unit_price' => '10']);
        $sub = $this->meter(['name' => 'সাব-মিটার', 'parent_meter_id' => (string) $meter->id]);
        ChargingSettings::save($this->business, ['meter_id' => (string) $meter->id]);
        $this->read($meter, '2026-11-30', 1000);
        $this->read($sub, '2026-11-30', 100);
        $this->read($sub, '2026-12-21', 118);
        $this->read($meter, '2026-12-22', 1030);
        $this->write($this->garageVehicle('হলুদ', 'unit', 'বাবুল'), ['units' => 10000, 'paid_by' => 'credit']);
        $this->write($this->garageVehicle('সবুজ', 'unit', 'সোহেল'), ['units' => 8000]);
        $this->write($this->ownVehicle(), ['units' => 6000]);

        $row = $this->december();
        $this->assertSame([30000, 30000, 'estimate', 24000, 18000, 6000, true, 3, 0], [$row['units'], $row['bill'], $row['bill_from'], $row['sold'], $row['sub'], $row['gap'], $row['all_read'], $row['charges'], $row['unread']]);
        // 27,000 paisa of income, a bill of 30,000: less than nothing is left, 9 taka a unit against 10.
        $this->assertSame([27000, -3000, 900, 1000, 9000], [$row['income'], $row['profit'], $row['income_unit'], $row['cost_unit'], $row['income_charge']]);
        $this->assertSame(['2026-11-30', '2026-12-22'], [$row['from'], $row['to']]);

        // One nobody measured: what is missing is not called a loss any more. The month's bill is income too.
        $this->write($white = $this->garageVehicle('সাদা', 'month', 'মতিন'));
        MonthBills::many($this->business, '2026-12', '2026-12-22', [(string) $white->id => ['price' => null, 'less' => 0, 'reason' => null]], false, null, (string) $this->user->id);
        $row = $this->december();
        $this->assertSame([false, 1, 327000], [$row['all_read'], $row['unread'], $row['income']]);
        $this->assertSame(-$this->book('4954'), $row['income']);
        $this->get(route('panel.charging.power'))->assertOk()->assertSee('মাপা হয়নি এমন ইউনিট')->assertSee('আসল বিল নয়')->assertSee('গ্যারেজের মিটার');
    }

    public function test_the_paper_bill_counts_before_the_estimate_and_books_nothing(): void
    {
        $meter = $this->meter(['unit_price' => '10']);
        ChargingSettings::save($this->business, ['meter_id' => (string) $meter->id]);
        $this->read($meter, '2026-11-30', 1000);
        $this->read($meter, '2026-12-22', 1030);
        $this->post(route('panel.charging.power.save'), ['month' => '২০২৬-১২', 'bill' => '৪৫০.৫০', 'bill_units' => '৩২'])->assertSessionHasNoErrors();
        $row = $this->december();
        $this->assertSame([32000, 45050, 'typed', 0], [$row['units'], $row['bill'], $row['bill_from'], Voucher::query()->count()]);
        $this->post(route('panel.charging.power.save'), ['month' => '2026-12', 'bill' => '', 'bill_units' => '3'])->assertSessionHasErrors('bill');
        $this->post(route('panel.charging.power.save'), ['month' => '2026-12', 'bill' => ''])->assertSessionHasNoErrors();
        $this->assertSame([0, 'estimate'], [ChargingPowerBill::query()->count(), $this->december()['bill_from']]);
        $this->post(route('panel.charging.power.save'), ['month' => '2027-01', 'bill' => '1'])->assertSessionHasErrors('month');
    }

    public function test_recharges_of_a_prepaid_meter_are_its_bill(): void
    {
        $meter = $this->meter(['kind' => 'prepaid']);
        ChargingSettings::save($this->business, ['meter_id' => (string) $meter->id]);
        MeterReadings::recharge($this->business, $meter, ['amount_paisa' => 100000, 'units_added' => null, 'recharged_on' => '2026-12-10', 'payment_account_id' => $this->account('1010'), 'token_no' => null], (string) $this->user->id);
        $row = $this->december();
        $this->assertSame([100000, 'recharge', -100000], [$row['bill'], $row['bill_from'], $row['profit']]);
    }

    public function test_the_month_by_customer_is_what_the_books_say(): void
    {
        $this->prices();
        $red = $this->garageVehicle();
        $second = $this->garageVehicle('দ্বিতীয়', 'charge', 'x', ['party_id' => (string) $red->party_id, 'customer_name' => null]);
        $this->write($red, ['paid_by' => 'credit']);
        $this->write($second);
        $this->write($red, ['state' => 'absent'], '2026-12-21');
        $this->write(null, ['name' => 'অচেনা', 'kind' => 'auto']);
        $this->write($this->ownVehicle(), ['units' => 5000]);
        ['rows' => $rows, 'sums' => $sums] = MonthSheet::of($this->business, '2026-12');
        $this->assertSame([(string) $red->party_id, MonthSheet::ONCE, MonthSheet::OWN], array_column($rows, 'key'));
        $this->assertSame([2, 24000, 12000, 12000], [$rows[0]['charged'], $rows[0]['total'], $rows[0]['paid'], $rows[0]['due']]);
        $this->assertSame([36000, 24000, 12000], [$sums['total'], $sums['paid'], $sums['due']]);
        $this->assertSame([-36000, 24000, 12000], [$this->book('4954'), $this->book('1010'), $this->book('1100')]);
        $this->get(route('panel.charging.month'))->assertOk()->assertSee('করিম')->assertSee('একবার আসা গাড়ি')->assertSee('নিজের গাড়ি');
    }

    public function test_dues_by_age_and_money_through_the_collections(): void
    {
        $this->prices('2026-11-01');
        $red = $this->garageVehicle('লাল', 'charge', 'করিম', ['since_on' => '2026-11-01']);
        $this->clockAt('2026-11-10 20:00');
        $this->write($red, ['paid_by' => 'credit'], '2026-11-10');
        $this->clockAt('2026-12-22 20:00');
        $this->write($red, ['paid_by' => 'credit']);
        $dues = MonthSheet::dues($this->business);
        $this->assertSame([24000, 12000, 12000, 0], [$dues['totals']['amount'], ...array_values($dues['totals']['buckets'])]);
        $this->get(route('panel.charging.dues'))->assertOk()->assertSee('করিম')->assertSee(route('panel.collections.create', ['party' => $red->party_id]), false);
        // The existing page of collections takes the money; the oldest goes first.
        $this->post(route('panel.collections.store'), ['party_id' => (string) $red->party_id, 'voucher_date' => '2026-12-22', 'payments' => [['account_id' => $this->account('1010'), 'amount' => '120']]])->assertSessionHasNoErrors();
        $this->assertSame([12000, 0], [MonthSheet::dues($this->business)['totals']['buckets']['0_30'], MonthSheet::dues($this->business)['totals']['buckets']['31_90']]);
    }
}
