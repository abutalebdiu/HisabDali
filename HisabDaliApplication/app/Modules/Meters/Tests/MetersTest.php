<?php

namespace App\Modules\Meters\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\Membership;
use App\Models\Voucher;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Meters\Models\Meter;
use App\Modules\Meters\Models\MeterReading;
use App\Modules\Meters\Support\MeterMath;
use App\Modules\Meters\Support\MeterReadings;
use App\Modules\Meters\Support\Meters;
use App\Modules\RecurringBills\Support\Bills;
use App\Modules\Stock\Support\Num;
use App\Support\Access\CurrentBusiness;
use Carbon\Carbon;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M13.14 Utility meter reading (SRS R1 Part 7 §7.5): units and the
 * estimate (AC-M13.14-01), Bangla digits, lower reading and meter reset
 * (MSG-M13.14-03), one reading a day, unusual use needs a tick
 * (MSG-M13.14-01), the sub-meter tree (meter_tree), sub-meters above the
 * main meter (MSG-M13.14-02), the estimate on a linked variable bill, a
 * prepaid recharge as an EX voucher, deleting only the newest reading.
 * Hand-written; not run in the build sandbox (no vendor/). Needs the
 * permission rows core.ledger.meter.* (SHARED CHANGES).
 */
class MetersTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class]);
        Carbon::setTestNow(Carbon::parse('2027-03-15 10:00', 'Asia/Dhaka'));
        $this->owner = $this->signInOwner('retail');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
        CurrentBusiness::set($this->business, Membership::withoutGlobalScopes()->where('business_id', $this->business->id)->where('user_id', $this->owner['user']->id)->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }

    private function balance(string $code): int
    {
        $row = DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $this->business->id)->where('accounts.code', $code)
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();

        return (int) $row->d - (int) $row->c;
    }

    private function meter(array $changes = []): Meter
    {
        return Meters::save($this->business, null, array_replace([
            'name' => 'দোকানের মিটার', 'utility' => 'electricity', 'meter_no' => null, 'kind' => 'postpaid', 'parent_meter_id' => null,
            'unit' => 'kwh', 'unit_price' => '8.5000', 'fixed_charge_paisa' => 15000, 'vat_percent' => '0.00', 'recurring_bill_id' => null, 'active' => true,
        ], $changes), $this->owner['user']->id);
    }

    private function read(Meter $meter, string $date, string $value, bool $reset = false, bool $confirm = false): MeterReading
    {
        return MeterReadings::record($this->business, $meter, [
            'reading_on' => $date, 'reading_value' => Num::parse($value, Num::QTY), 'meter_reset' => $reset, 'confirm_unusual' => $confirm,
        ], $this->owner['user']->id)[0];
    }

    public function test_the_meter_form_takes_bangla_digits_and_checks_the_unit(): void
    {
        $this->post(route('panel.meters.store'), [
            'name' => 'দোকানের মিটার', 'utility' => 'electricity', 'meter_no' => 'pbs-১০৪২', 'kind' => 'postpaid',
            'unit' => 'kwh', 'unit_price' => '৮.৫', 'fixed_charge' => '১৫০', 'vat_percent' => '৫', 'active' => '1',
        ])->assertSessionHasNoErrors();

        $meter = Meter::query()->firstOrFail();
        $this->assertSame('PBS-1042', $meter->meter_no);
        $this->assertSame('8.5000', (string) $meter->unit_price);
        $this->assertSame(15000, $meter->fixed_charge_paisa);

        // Gas is measured in m³, not kWh.
        $this->post(route('panel.meters.store'), [
            'name' => 'গ্যাসের মিটার', 'utility' => 'gas', 'kind' => 'postpaid', 'unit' => 'kwh', 'active' => '1',
        ])->assertSessionHasErrors('unit');

        // Same name among active meters.
        $this->post(route('panel.meters.store'), [
            'name' => 'দোকানের মিটার', 'utility' => 'water', 'kind' => 'postpaid', 'unit' => 'm3', 'active' => '1',
        ])->assertSessionHasErrors('name');
    }

    public function test_units_and_the_estimate_ac_m13_14_01(): void
    {
        $meter = $this->meter();
        $this->read($meter, '2027-02-10', '12345');

        $this->post(route('panel.meters.reading_store', $meter), ['reading_on' => '2027-03-10', 'reading_value' => '১২৪৪৫'])
            ->assertSessionHasNoErrors()->assertRedirect(route('panel.meters.show', $meter));

        $reading = $meter->lastReading();
        $this->assertSame('100.000', (string) $reading->units_used);
        $this->assertSame(100000, $reading->estimate_paisa); // ৳850.00 + ৳150.00
        $this->assertSame('12345.000', (string) $reading->previous_value);

        // Readings post nothing to the ledger (BR-M13.14-03).
        $this->assertSame(0, Voucher::query()->count());
        // With VAT 5%: (850 + 150) × 1.05.
        $this->assertSame(105000, MeterMath::estimate(100000, '8.5000', 15000, '5'));
    }

    public function test_a_lower_reading_needs_the_reset_tick(): void
    {
        $meter = $this->meter();
        $this->read($meter, '2027-02-10', '12345');

        $this->post(route('panel.meters.reading_store', $meter), ['reading_on' => '2027-03-10', 'reading_value' => '12000'])
            ->assertSessionHasErrors(['reading_value' => __('meters.msg.reading_lower')]);

        $this->post(route('panel.meters.reading_store', $meter), ['reading_on' => '2027-03-10', 'reading_value' => '40', 'meter_reset' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame('40.000', (string) $meter->lastReading()->units_used);
    }

    public function test_one_reading_a_day_and_never_before_the_last(): void
    {
        $meter = $this->meter();
        $this->read($meter, '2027-03-01', '100');

        $this->post(route('panel.meters.reading_store', $meter), ['reading_on' => '2027-03-01', 'reading_value' => '150'])
            ->assertSessionHasErrors('reading_on');
        $this->post(route('panel.meters.reading_store', $meter), ['reading_on' => '2027-02-20', 'reading_value' => '150'])
            ->assertSessionHasErrors('reading_value');
        // Business date: not after today.
        $this->post(route('panel.meters.reading_store', $meter), ['reading_on' => '2027-03-16', 'reading_value' => '150'])
            ->assertSessionHasErrors('reading_on');
    }

    public function test_unusual_use_needs_a_confirm_tick(): void
    {
        $meter = $this->meter();
        $this->read($meter, '2026-11-01', '1000');
        $this->read($meter, '2026-12-01', '1100');
        $this->read($meter, '2027-01-01', '1210');
        $this->read($meter, '2027-02-01', '1300'); // averages 100, 110, 90 → 100

        $this->post(route('panel.meters.reading_store', $meter), ['reading_on' => '2027-03-01', 'reading_value' => '1700'])
            ->assertSessionHasErrors('confirm_unusual');

        $this->post(route('panel.meters.reading_store', $meter), ['reading_on' => '2027-03-01', 'reading_value' => '1700', 'confirm_unusual' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertTrue((bool) ($meter->lastReading()->meta['unusual_confirmed'] ?? false));
    }

    public function test_the_meter_tree_refuses_a_loop_and_a_third_level(): void
    {
        $main = $this->meter();
        $sub = $this->meter(['name' => 'গুদামের মিটার', 'parent_meter_id' => $main->id]);

        $this->put(route('panel.meters.update', $main), [
            'name' => $main->name, 'utility' => 'electricity', 'kind' => 'postpaid', 'unit' => 'kwh', 'parent_meter_id' => $sub->id, 'active' => '1',
        ])->assertSessionHasErrors(['parent_meter_id' => __('meters.errors.meter_tree')]);

        $this->post(route('panel.meters.store'), [
            'name' => 'ছোট রুম', 'utility' => 'electricity', 'kind' => 'postpaid', 'unit' => 'kwh', 'parent_meter_id' => $sub->id, 'active' => '1',
        ])->assertSessionHasErrors('parent_meter_id');

        $water = $this->meter(['name' => 'পানির মিটার', 'utility' => 'water', 'unit' => 'm3']);
        $this->assertSame('meters.errors.parent_utility', Meters::treeProblem($this->business, $water->id, $main->id, 'water'));
    }

    public function test_sub_meters_above_the_main_meter_warn(): void
    {
        $main = $this->meter();
        $sub = $this->meter(['name' => 'গুদামের মিটার', 'parent_meter_id' => $main->id]);

        $this->read($main, '2027-02-01', '1000');
        $this->read($sub, '2027-02-01', '500');
        $this->read($main, '2027-03-01', '1100');   // main used 100
        $this->read($sub, '2027-03-02', '620');     // sub used 120, read after the main's period ended
        $this->assertFalse((bool) (MeterReadings::subCheck($main->fresh())['over'] ?? true));

        $this->read($sub, '2027-03-10', '640');
        $this->read($main, '2027-03-12', '1130');   // main used 30; subs in (03-01, 03-12]: 120 + 20
        $check = MeterReadings::subCheck($main->fresh());
        $this->assertTrue($check['over']);
        $this->assertSame(30000, $check['main']);
        $this->assertSame(140000, $check['subs']);
    }

    public function test_the_estimate_becomes_the_linked_bills_suggestion(): void
    {
        $bill = Bills::save($this->business, null, [
            'name' => 'বিদ্যুৎ বিল', 'bill_kind' => 'electricity', 'expense_account_id' => $this->account('5110'), 'party_id' => null,
            'frequency' => 'monthly', 'interval_days' => null, 'day_of_month' => 10, 'month_of_year' => null,
            'starts_on' => '2027-03-01', 'ends_on' => null, 'amount_kind' => 'variable', 'amount_paisa' => null, 'estimated_paisa' => 250000,
            'due_after_days' => 10, 'remind_before_days' => 3, 'auto_create' => 'draft', 'payment_account_id' => $this->account('1010'), 'active' => true,
        ], $this->owner['user']->id);

        $meter = $this->meter(['recurring_bill_id' => $bill->id]);
        $this->read($meter, '2027-02-10', '12345');
        $this->read($meter, '2027-03-10', '12445');

        $this->assertSame(100000, (int) $bill->fresh()->estimated_paisa);

        // One meter per bill.
        $this->post(route('panel.meters.store'), [
            'name' => 'আরেকটা মিটার', 'utility' => 'electricity', 'kind' => 'postpaid', 'unit' => 'kwh', 'recurring_bill_id' => $bill->id, 'active' => '1',
        ])->assertSessionHasErrors('recurring_bill_id');
    }

    public function test_a_prepaid_recharge_posts_an_expense_voucher(): void
    {
        $prepaid = $this->meter(['name' => 'প্রিপেইড মিটার', 'kind' => 'prepaid']);
        $cashBefore = $this->balance('1010');

        $this->post(route('panel.meters.recharge_store', $prepaid), [
            'amount' => '১০০০', 'units_added' => '১২০', 'recharged_on' => '2027-03-15',
            'payment_account_id' => $this->account('1010'), 'token_no' => '৪৮২১-০৯৩৭',
        ])->assertSessionHasNoErrors()->assertRedirect(route('panel.meters.show', $prepaid));

        $row = MeterReading::query()->where('entry_kind', 'recharge')->firstOrFail();
        $this->assertSame('4821-0937', $row->token_no);
        $voucher = $row->voucher;
        $this->assertSame('expense', $voucher->voucher_type);
        $this->assertSame(100000, (int) $voucher->total_paisa);
        $this->assertSame((string) $prepaid->id, $voucher->meta['meter_id']);
        $this->assertSame(100000, $this->balance('5290'));
        $this->assertSame($cashBefore - 100000, $this->balance('1010'));

        // A postpaid meter takes no recharge.
        $this->post(route('panel.meters.recharge_store', $this->meter(['name' => 'পোস্টপেইড'])), [
            'amount' => '500', 'recharged_on' => '2027-03-15', 'payment_account_id' => $this->account('1010'),
        ])->assertSessionHasErrors('amount');
    }

    public function test_only_the_newest_reading_can_be_deleted_and_viewers_cannot_add(): void
    {
        $meter = $this->meter();
        $first = $this->read($meter, '2027-02-01', '100');
        $this->read($meter, '2027-03-01', '150');

        $this->delete(route('panel.meters.reading_destroy', $first))->assertSessionHas('error', __('meters.errors.only_last'));
        $this->delete(route('panel.meters.reading_destroy', $meter->lastReading()))->assertSessionHas('success');
        $this->assertSame(1, MeterReading::query()->count());

        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.meters.index'))->assertOk();
        $this->get(route('panel.meters.create'))->assertForbidden();
        $this->post(route('panel.meters.reading_store', $meter), ['reading_on' => '2027-03-10', 'reading_value' => '200'])->assertForbidden();
    }
}
