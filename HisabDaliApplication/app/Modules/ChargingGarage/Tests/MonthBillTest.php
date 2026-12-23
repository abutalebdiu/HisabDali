<?php

namespace App\Modules\ChargingGarage\Tests;

use App\Models\Voucher;
use App\Modules\ChargingGarage\Models\ChargingBill;
use App\Modules\ChargingGarage\Models\ChargingRate;
use App\Modules\ChargingGarage\Support\ChargingNews;
use App\Modules\ChargingGarage\Support\ChargingSettings;
use App\Modules\ChargingGarage\Support\GarageVehicles;
use App\Modules\ChargingGarage\Support\MonthBills;
use App\Modules\ChargingGarage\Support\Rates;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M40.04 Customers who pay by the month. Added by hand (batch 26). */
class MonthBillTest extends TestCase
{
    use ChargingSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function bills(array $picked, array $more = []): array
    {
        return $more + ['month' => '2026-12', 'day' => '2026-12-22', 'paid_by' => 'credit', 'picked' => $picked];
    }

    public function test_bills_of_a_month_once_for_each_vehicle(): void
    {
        $this->prices();
        [$white, $black] = [$this->garageVehicle('সাদা', 'month', 'মতিন'), $this->garageVehicle('কালো', 'month', 'হাসান')];
        $this->garageVehicle();
        $this->write($white);
        $this->write($black, ['state' => 'absent']);
        $this->assertSame(0, $this->book('4954'));
        $this->get(route('panel.charging.bills'))->assertOk()->assertSee('সাদা')->assertSee('৳৩,০০০.০০')->assertSee('এসেছে ১ রাত')->assertSee('আসেনি ১ রাত')->assertDontSee('লাল ইজিবাইক');

        // Something off needs a reason; the other bill is made all the same.
        $form = $this->bills([$white->id, $black->id], ['rows' => [$black->id => ['less' => '৫০০']]]);
        $this->post(route('panel.charging.bills.store'), $form)->assertSessionHasErrors('rows.'.$black->id)->assertSessionHas('success');
        $this->assertSame([300000, 0], [$this->book('1100', $white->party_id), $this->book('1100', $black->party_id)]);
        $form['rows'][$black->id]['reason'] = '৫ দিন আসেনি';
        $this->post(route('panel.charging.bills.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame([300000, 250000, -550000], [$this->book('1100', $white->party_id), $this->book('1100', $black->party_id), $this->book('4954')]);
        $bill = ChargingBill::query()->where('charging_vehicle_id', $white->id)->sole();
        $this->assertSame([1, 300000, 0], [$bill->nights, $bill->amount_paisa, $bill->less_paisa]);
        $this->assertSame([], MonthBills::waiting($this->business, '2026-12'));
        $this->get(route('panel.charging.bills'))->assertOk()->assertSee('এই মাসের সব বিল করা হয়েছে');
        // Again: nothing twice.
        $this->post(route('panel.charging.bills.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame(2, ChargingBill::query()->count());
    }

    public function test_taken_back_it_can_be_billed_again(): void
    {
        $this->prices();
        $white = $this->garageVehicle('সাদা', 'month', 'মতিন');
        $this->post(route('panel.charging.bills.store'), $this->bills([$white->id], ['paid_by' => 'now', 'account_id' => $this->account('1010')]))->assertSessionHasNoErrors();
        $bill = ChargingBill::query()->sole();
        $this->assertSame([300000, 0], [$this->book('1010'), $bill->duePaisa()]);
        $this->get(route('panel.charging.bills.receipt', $bill))->assertOk()->assertSee('মতিন')->assertSee('৳৩,০০০.০০');
        $this->get(route('panel.vouchers.show', $bill->voucher_id))->assertOk()->assertSee('সাদা, ডিসেম্বর ২০২৬ মাসের বিল');
        $this->post(route('panel.charging.bills.undo', $bill), ['reason' => $this->reason()])->assertSessionHasNoErrors();
        $this->assertSame([0, true], [$this->book('4954'), $bill->fresh()->isUndone()]);
        $this->post(route('panel.charging.bills.store'), $this->bills([$white->id]))->assertSessionHasNoErrors();
        Vouchers::reverse(ChargingBill::query()->standing()->sole()->voucher, $this->reason(), (string) $this->user->id);
        $this->assertCount(1, MonthBills::waiting($this->business, '2026-12'));
    }

    public function test_the_price_is_the_one_of_the_month(): void
    {
        $this->prices('2026-11-15');
        $white = $this->garageVehicle('সাদা', 'month', 'মতিন', ['since_on' => '2026-11-10']);
        Rates::set($this->business, ChargingRate::MONTH, null, (string) $white->id, '2026-12-10', 280000, (string) $this->user->id);
        $price = fn (string $month) => MonthBills::waiting($this->business, $month)[0]['price'];
        // The one that began within the first month; the one of the first day after that.
        $this->assertSame([300000, 300000], [$price('2026-11'), $price('2026-12')]);
        $this->assertSame([], MonthBills::waiting($this->business, '2026-10'));
        // Without a price it is typed; a month to come is refused.
        $this->post(route('panel.charging.bills.store'), $this->bills([$white->id], ['month' => '2027-01']))->assertSessionHasErrors('month');
        // The day of the bill is not before its month.
        $this->post(route('panel.charging.bills.store'), $this->bills([$white->id], ['day' => '2026-11-30']))->assertSessionHasErrors('rows.'.$white->id);
        $this->assertSame('2026-11-30', ChargingSettings::billDay($this->business, '2026-11'));
        $this->post(route('panel.charging.bills.store'), $this->bills([$white->id], ['month' => '2026-11', 'day' => '2026-11-30', 'rows' => [$white->id => ['price' => '2500', 'reason' => 'মাসের মাঝে এসেছে']]]))->assertSessionHasNoErrors();
        $this->assertSame('2026-11-30', Voucher::query()->where('voucher_type', 'charge_bill')->sole()->voucher_date->toDateString());
    }

    public function test_a_vehicle_that_left_or_changed_is_still_billed(): void
    {
        $this->prices();
        $white = $this->garageVehicle('সাদা', 'month', 'মতিন');
        $this->write($white);
        GarageVehicles::save($this->business, $white, ['name' => 'সাদা', 'kind' => 'easybike', 'bill_by' => 'charge', 'regular' => true], (string) $this->user->id);
        $this->assertSame(1, MonthBills::waitingCount($this->business, '2026-12'));
        $black = $this->garageVehicle('কালো', 'month', 'হাসান');
        GarageVehicles::leave($black, false, (string) $this->user->id);
        $this->assertSame([2, 0], [MonthBills::waitingCount($this->business, '2026-12'), MonthBills::waitingCount($this->business, '2027-01')]);
        // A whole month off leaves no voucher, and the month is settled.
        $out = MonthBills::many($this->business, '2026-12', '2026-12-22', [(string) $black->id => ['price' => null, 'less' => 300000, 'reason' => 'গাড়ি নষ্ট ছিল']], false, null, (string) $this->user->id);
        $this->assertSame([[], null, 1], [$out['errors'], $out['made'][0]->voucher_id, MonthBills::waitingCount($this->business, '2026-12')]);
        $this->get(route('panel.charging.bills.show', $out['made'][0]))->assertOk();
        $this->get(route('panel.charging.bills.receipt', $out['made'][0]))->assertNotFound();
    }

    public function test_one_notice_a_month_from_the_fifth(): void
    {
        $this->prices();
        $this->garageVehicle('সাদা', 'month', 'মতিন');
        $told = fn () => Notification::query()->where('type', 'charging.unbilled')->where('channel', Notification::IN_APP)->count();
        $this->clockAt('2027-01-04 10:20');
        ChargingNews::run();
        $this->assertSame(0, $told());
        $this->clockAt('2027-01-05 10:20');
        ChargingNews::run();
        $this->clockAt('2027-01-06 10:20');
        ChargingNews::run();
        $this->assertSame(1, $told());
        $this->assertStringContainsString('ডিসেম্বর ২০২৬', (string) Notification::query()->where('type', 'charging.unbilled')->where('channel', Notification::IN_APP)->firstOrFail()->body);
        // Switched off, or nothing to bill: silent.
        ChargingSettings::save($this->business, ['notice' => 0]);
        $this->clockAt('2027-02-06 10:20');
        ChargingNews::run();
        $this->assertSame(1, $told());
    }
}
