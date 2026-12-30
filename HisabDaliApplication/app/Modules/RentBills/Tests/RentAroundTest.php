<?php

namespace App\Modules\RentBills\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Home\Tests\Ids;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RecurringBills\Models\RecurringBill;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\RecurringBills\Support\Bills;
use App\Modules\RecurringBills\Support\BillScheduler;
use App\Modules\RentBills\Database\Seeders\RentBillsDemo;
use App\Modules\RentBills\Models\RentBill;
use App\Modules\RentBills\Models\RentMessage;
use App\Modules\RentBills\Support\BillNotices;
use App\Modules\RentBills\Support\RentBills;
use App\Modules\RentBills\Support\RentDues;
use App\Modules\RentBills\Support\RentSms;
use App\Modules\RentCharges\Support\Charges;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\RentRepairs\Models\RentRepair;
use App\Modules\RentRepairs\Support\Repairs;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\Tenants\Database\Seeders\RentDemoSeeder;
use App\Modules\Tenants\Support\Tenancies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M55.03, M55.04 What stands around the bills: SMS, notices, the advance, repairs, the house's own bills, the own copy, the demo. Added by hand (batch 34). */
class RentAroundTest extends TestCase
{
    use RefreshDatabase;
    use RentBillSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBills();
    }

    public function test_a_receipt_and_a_reminder_by_sms_only_when_on_agreed_and_paid_for(): void
    {
        $this->billFor('2026-12');
        $voucher = $this->pay(5000_00);
        $look = route('panel.rent_bills.receipt.sms', $voucher);
        // Off at the start.
        $this->get($look)->assertOk()->assertSee('এই SMS বন্ধ আছে');
        $this->post($look)->assertSessionHasErrors('form');
        $this->put(route('panel.rent_bills.settings.update'), ['due_day' => '৭', 'sms_receipt' => '1', 'sms_remind' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([7, false, true], [RentSettings::of($this->rent->fresh())['due_day'], RentSettings::of($this->rent->fresh())['bill_notice'], RentSettings::of($this->rent->fresh())['sms_receipt']]);
        // No word of the tenant yet, then no SMS bought.
        $this->post($look)->assertSessionHasErrors('form');
        $this->post(route('panel.rent_dues.sms', $this->tenancy), ['yes' => '1'])->assertSessionHasNoErrors();
        $this->post($look)->assertSessionHasErrors('form');
        $this->assertSame([0, 0], [RentMessage::query()->count(), SmsMessage::query()->count()]);
        SmsWallet::credit($this->rent, 20, 'adjust');
        $this->get($look)->assertOk()->assertSee('৳৫,০০০ পেয়েছি (ডিসেম্বর)। বাকি ৳৭,০০০।');
        $this->assertSame(0, SmsMessage::query()->count());
        $this->post($look)->assertSessionHasNoErrors();
        $this->post($look)->assertSessionHasErrors('form');
        $sent = SmsMessage::query()->sole();
        $this->assertSame([RentSms::PURPOSE, '+8801711000811'], [$sent->purpose, $sent->mobile]);
        $this->assertStringNotContainsString('মালেকা', $sent->body);

        $remind = route('panel.rent_dues.remind', $this->tenancy);
        $this->get($remind)->assertOk()->assertSee('৳৭,০০০ বাকি আছে');
        $this->post(route('panel.rent_dues.remind.send', $this->tenancy))->assertSessionHasNoErrors();
        $this->post(route('panel.rent_dues.remind.send', $this->tenancy))->assertSessionHasErrors('form');
        $this->assertSame(2, SmsMessage::query()->count());
        // In the night nothing goes; the next morning it can again.
        Carbon::setTestNow(Carbon::parse('2026-12-26 22:30', 'Asia/Dhaka')->utc());
        $this->get($remind)->assertOk()->assertSee('SMS সকাল ৯ টা থেকে রাত ৮ টার মধ্যে');
        $this->post(route('panel.rent_dues.sms', $this->tenancy), ['yes' => '0']);
        $this->assertFalse(RentSms::agreed($this->rent, (string) $this->tenancy->party_id));
        // Who may read SMS but no bills sees no sum.
        $this->asRentStaff(['core.notification.sms.view']);
        $this->assertStringNotContainsString('৫,০০০', $sent->fresh()->shownBody());
    }

    public function test_the_notices_come_once_and_name_nothing(): void
    {
        $this->billFor('2026-12');
        $told = fn (string $type) => DB::table('notifications')->where('type', $type)->where('channel', 'in_app')->count();
        // The 25th: the time to make bills is over, but rent of the 10th is late.
        BillNotices::run();
        BillNotices::run();
        $this->assertSame([0, 1], [$told('rent.bill_time'), $told('rent.late')]);
        Carbon::setTestNow(Carbon::parse('2027-01-01 09:05', 'Asia/Dhaka')->utc());
        BillNotices::run();
        BillNotices::run();
        $this->assertSame([1, 1], [$told('rent.bill_time'), $told('rent.late')]);
        $all = Ids::without(DB::table('notifications')->get()->toJson(JSON_UNESCAPED_UNICODE));

        foreach (['মালেকা', '১২,০০০', '12000', 'শাপলা'] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }

        // January is billed and paid until the 10th; the 11th tells of it, unless it is switched off.
        $this->billFor('2027-01');
        Carbon::setTestNow(Carbon::parse('2027-01-11 09:05', 'Asia/Dhaka')->utc());
        RentSettings::save($this->rent, ['late_notice' => false]);
        BillNotices::run();
        $this->assertSame(1, $told('rent.late'));
        RentSettings::save($this->rent, ['late_notice' => true]);
        BillNotices::run();
        $this->assertSame(2, $told('rent.late'));
    }

    public function test_the_part_of_the_advance_that_was_agreed_goes_into_the_rent(): void
    {
        $shop = Tenancies::moveIn($this->unit['A2'], ['name' => 'পলাশ', 'from' => '2026-12-01'], $this->rentUserId);
        $this->agree($shop, 10000_00, '2026-12-01', ['advance' => 50000_00, 'set_off' => 2000_00]);
        RentEntries::advance($shop, 50000_00, ['account_id' => $this->cash(), 'day' => '2026-12-01'], $this->rentUserId);
        $bill = $this->billFor('2026-12', $shop);
        $this->get(route('panel.rent_bills.show', $bill))->assertOk()->assertSee('অগ্রিম থেকে ৳২,০০০ কাটুন');
        $form = ['form_key' => (string) Str::uuid()];
        $this->post(route('panel.rent_bills.set_off', $bill), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.rent_bills.set_off', $bill), ['form_key' => (string) Str::uuid()])->assertSessionHasErrors('form');
        $this->assertSame([8000_00, 48000_00], [RentBooks::due($shop), RentBooks::advance($shop)]);
        $this->get(route('panel.rent_dues.show', $shop))->assertOk()->assertSee('অগ্রিম থেকে কাটা');
    }

    public function test_a_repair_the_tenant_pays_stands_on_the_bill_and_is_free_again_with_it(): void
    {
        $repair = Repairs::add($this->rent, ['place' => (string) $this->unit['A1']->getKey(), 'kind' => array_key_first((array) __('rent_repairs.options.kind')), 'words' => 'কল ভেঙেছে', 'asked_on' => '2026-12-05', 'done_on' => '2026-12-06', 'state' => 'done', 'payer' => RentRepair::TENANT, 'tenancy_id' => (string) $this->tenancy->getKey(), 'tenant_paisa' => 700_00], $this->rentUserId);
        $p = $this->proposal('2026-12');
        $this->assertSame([700_00, 12700_00], [$p['repairs'][0]['paisa'], $p['total']]);
        $bill = $this->billFor('2026-12');
        $this->assertSame((string) $bill->getKey(), (string) $repair->fresh()->rent_bill_id);
        $this->assertSame([], Repairs::forTenant($this->tenancy));
        // Changed without it: it waits for the next bill.
        $this->get(route('panel.rent_bills.edit', $bill))->assertOk()->assertSee('কল ভেঙেছে');
        $this->put(route('panel.rent_bills.update', $bill), ['rent' => '12000', 'repair' => [(string) $repair->getKey() => ''], 'due_on' => '2026-12-10', 'day' => '2026-12-25'])->assertSessionHasNoErrors();
        $this->assertCount(1, Repairs::forTenant($this->tenancy));
        $extra = RentBills::make($this->tenancy, '2026-12', ['lines' => [['kind' => 'repair', 'words' => 'কল', 'paisa' => 700_00, 'repair' => (string) $repair->getKey()]]], $this->rentUserId, RentBill::EXTRA);
        $this->assertSame([12700_00, []], [RentBooks::due($this->tenancy), Repairs::forTenant($this->tenancy)]);
        RentBills::undo($extra, 'ভুল হয়েছে', $this->rentUserId);
        $this->assertCount(1, Repairs::forTenant($this->tenancy));
    }

    public function test_the_electricity_of_the_house_is_a_cost_of_the_house(): void
    {
        $this->get(route('panel.recurring_bills.create', ['asset' => $this->house->getKey()]))->assertOk()->assertSee('কোন বাড়ির বিল');
        $account = (string) Bills::defaultAccountId($this->rent, 'electricity');
        $this->assertSame('5110', Account::query()->whereKey($account)->value('code'));
        $form = ['name' => 'সিঁড়ির বিদ্যুৎ', 'bill_kind' => 'electricity', 'expense_account_id' => $account, 'frequency' => 'monthly', 'day_of_month' => '25', 'starts_on' => '2026-12-25', 'amount_kind' => 'variable', 'due_after_days' => '10', 'remind_before_days' => '2', 'auto_create' => 'draft', 'active' => '1', 'asset_id' => (string) $this->house->getKey()];
        $this->post(route('panel.recurring_bills.store'), ['asset_id' => (string) Str::uuid()] + $form)->assertSessionHasErrors('asset_id');
        $this->post(route('panel.recurring_bills.store'), $form)->assertSessionHasNoErrors();
        $bill = RecurringBill::query()->sole();
        $this->assertSame((string) $this->house->getKey(), (string) $bill->asset_id);
        $run = RecurringBillRun::query()->first() ?? tap(null, fn () => BillScheduler::run()) ?? RecurringBillRun::query()->firstOrFail();
        Bills::pay($run, ['paid_on' => '2026-12-25', 'amount_paisa' => 900_00, 'payment_account_id' => $this->cash()], $this->rentUserId);
        $this->assertSame((string) $this->house->getKey(), (string) Voucher::query()->where('voucher_type', 'expense')->sole()->asset_id);
    }

    public function test_the_page_of_the_tenant_shows_the_account(): void
    {
        $bill = $this->billFor('2026-12');
        $this->get(route('panel.rent_tenants.show', $this->tenancy))->assertOk()->assertSee('ভাড়ার হিসাব')->assertSee('বাকি ৳১২,০০০')->assertSee(route('panel.rent_bills.show', $bill));
        $this->assertSame(1, RentDues::rows($this->rent)->count());
        // Who left with something open stays on the list.
        Tenancies::leave($this->tenancy, '2026-12-25', null);
        $this->get(route('panel.rent_dues.index'))->assertOk()->assertSee('চলে গেছেন')->assertSee('৳১২,০০০');
        $this->get(route('panel.rent_bills.create', ['tenancy' => $this->tenancy->getKey(), 'kind' => 'last']))->assertOk();
    }

    public function test_the_own_copy_holds_the_bills_and_a_deleted_account_takes_them_along(): void
    {
        Charges::add($this->unit['A1'], ['kind' => 'water', 'way' => 'fixed', 'sum' => 555_00, 'words' => 'ওয়াসা', 'from_month' => '2026-12'], $this->rentUserId);
        $this->billFor('2026-12');
        RentSms::agree($this->tenancy, true, $this->rentUserId);
        $sets = collect(ExportSets::business($this->rent->fresh())['sets'])->keyBy('key');
        $out = [];

        foreach (['rent_bills', 'rent_charges', 'rent_sms_yes', 'rent_messages'] as $key) {
            $this->assertTrue($sets->has($key), $key);
            $out[$key] = $sets[$key]['query']->get()->map(fn ($row) => ExportSets::clean($sets[$key], (array) $row, 'business'))->toJson(JSON_UNESCAPED_UNICODE);
        }

        $this->assertStringContainsString('ওয়াসা', $out['rent_bills']);
        $this->assertStringContainsString('55500', $out['rent_charges']);
        RentBills::forget($this->rentUserId);
        $this->assertSame(1, DB::table('rent_bills')->count());
        $this->rent->forceFill(['status' => 'closed'])->save();
        RentBills::forget($this->rentUserId);
        $this->assertSame([0, 0, 0], [DB::table('rent_bills')->count(), DB::table('rent_charges')->count(), DB::table('rent_sms_yes')->count()]);
        // The books stay.
        $this->assertSame(1, DB::table('vouchers')->where('voucher_type', 'rent_bill')->count());
    }

    public function test_the_demo_has_three_months_somebody_behind_and_somebody_ahead(): void
    {
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(RentDemoSeeder::class);
        $business = Business::query()->findOrFail(RentDemoSeeder::business()->getKey());
        $n = DB::table('rent_bills')->where('business_id', $business->getKey())->count();
        $this->assertGreaterThanOrEqual(12, $n);
        $dues = RentBooks::dues($business);
        $this->assertGreaterThan(0, max($dues));
        $this->assertLessThan(0, min($dues));
        $this->assertSame(2, DB::table('meters')->where('business_id', $business->getKey())->count());
        RentBillsDemo::fill($business, (string) $business->owner_id);
        $this->assertSame($n, DB::table('rent_bills')->where('business_id', $business->getKey())->count());
    }

    /** Batch 51: the whole month is billed on the unit he leaves within it. */
    public function test_the_move_page_tells_of_a_bill_for_the_whole_month(): void
    {
        $url = route('panel.rent_tenants.move', $this->tenancy);
        $this->get($url)->assertOk()->assertDontSee('সেই বিল দেখুন');
        $bill = $this->billFor('2026-12');
        // 12,000 / 31
        $this->get($url)->assertOk()->assertSee('ডিসেম্বর ২০২৬')->assertSee('৳৩৮৭.১০')->assertSee(route('panel.rent_bills.edit', $bill));
        \App\Modules\Tenants\Support\Tenancies::move($this->tenancy, $this->unit['B1'], '2026-12-21', $this->rentUserId);
        // The bill itself says what it is by days.
        $this->get(route('panel.rent_bills.edit', $bill))->assertOk()->assertSee('৩১ দিনের মধ্যে ২০ দিন');
        app()->setLocale('en');
        $this->get(route('panel.rent_bills.edit', $bill))->assertOk()->assertSee('20 of 31 days');
    }
}
