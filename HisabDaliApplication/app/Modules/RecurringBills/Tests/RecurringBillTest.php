<?php

namespace App\Modules\RecurringBills\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\Membership;
use App\Models\Voucher;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Parties\Models\Party;
use App\Modules\RecurringBills\Models\RecurringBill;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\RecurringBills\Support\BillDates;
use App\Modules\RecurringBills\Support\BillException;
use App\Modules\RecurringBills\Support\Bills;
use App\Modules\RecurringBills\Support\BillScheduler;
use App\Modules\Vouchers\Support\Vouchers;
use Carbon\Carbon;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Support\Access\CurrentBusiness;
use Tests\TestCase;

/**
 * M13.13 Recurring expenses and bills (SRS R1 Part 7 §7.4): due dates,
 * runs made once by the job, payable bills on 2010 (AC-M13.13-01),
 * reminders, mark paid as an EX or SP voucher, paid twice refused, the
 * template form with Bangla digits and its edge cases. Hand-written; not
 * run in the build sandbox. Needs the permission rows core.ledger.bill.*
 * (SHARED CHANGES).
 */
class RecurringBillTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class]);
        $this->owner = $this->signInOwner('retail');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
        // Service calls outside a request read the open business, as the panel middleware sets it.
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

    private function party(string $name, string $role): Party
    {
        $party = new Party;
        $party->forceFill(['business_id' => $this->business->id, 'name' => $name])->save();
        $party->roles()->create(['role_key' => $role]);

        return $party;
    }

    private function balance(string $code, ?string $partyId = null): int
    {
        $row = DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $this->business->id)->where('accounts.code', $code)
            ->when($partyId, fn ($q) => $q->where('ledger_lines.party_id', $partyId))
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();

        return (int) $row->d - (int) $row->c;
    }

    private function bill(array $changes = []): RecurringBill
    {
        return Bills::save($this->business, null, array_replace([
            'name' => 'দোকান ভাড়া', 'bill_kind' => 'rent', 'expense_account_id' => $this->account('5100'), 'party_id' => null,
            'frequency' => 'monthly', 'interval_days' => null, 'day_of_month' => 5, 'month_of_year' => null,
            'starts_on' => '2027-01-01', 'ends_on' => null, 'amount_kind' => 'fixed', 'amount_paisa' => 1500000, 'estimated_paisa' => null,
            'due_after_days' => 7, 'remind_before_days' => 3, 'auto_create' => 'draft', 'payment_account_id' => $this->account('1010'), 'active' => true,
        ], $changes), $this->owner['user']->id);
    }

    public function test_due_dates_follow_each_frequency(): void
    {
        $monthly = ['frequency' => 'monthly', 'starts_on' => '2027-01-20', 'day_of_month' => 5];
        $this->assertSame(['2027-02-05', '2027-03-05'], BillDates::between($monthly, null, '2027-03-31'));
        $this->assertSame(['2027-03-05'], BillDates::between($monthly, '2027-02-05', '2027-03-31'));

        $quarterly = ['frequency' => 'quarterly', 'starts_on' => '2027-01-01', 'day_of_month' => 10];
        $this->assertSame(['2027-01-10', '2027-04-10', '2027-07-10'], BillDates::between($quarterly, null, '2027-09-30'));

        $yearly = ['frequency' => 'yearly', 'starts_on' => '2027-03-01', 'day_of_month' => 15, 'month_of_year' => 2];
        $this->assertSame(['2028-02-15'], BillDates::between($yearly, null, '2028-12-31'));

        $days = ['frequency' => 'every_n_days', 'starts_on' => '2027-01-01', 'interval_days' => 10, 'ends_on' => '2027-01-25'];
        $this->assertSame(['2027-01-01', '2027-01-11', '2027-01-21'], BillDates::between($days, null, '2027-02-28'));
        $this->assertNull(BillDates::next($days, '2027-01-22'));
    }

    public function test_a_payable_rent_bill_posts_the_expense_due_to_the_landlord_ac_m13_13_01(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-05 06:00', 'Asia/Dhaka'));
        $rafiq = $this->party('মালিক রফিক', 'landlord');
        $bill = $this->bill(['party_id' => $rafiq->id, 'auto_create' => 'payable']);

        $counts = BillScheduler::run('2027-01-05');

        $this->assertSame(1, $counts['runs']);
        $this->assertSame(1, $counts['bills_posted']);
        $run = RecurringBillRun::withoutGlobalScope('business')->where('recurring_bill_id', $bill->id)->firstOrFail();
        $this->assertSame('2027-01-12', $run->last_date->toDateString());
        $this->assertSame('2027-01-09', $run->remind_on->toDateString());

        $voucher = Voucher::withoutGlobalScope('business')->findOrFail($run->bill_voucher_id);
        $this->assertSame('expense', $voucher->voucher_type);
        $this->assertSame(1500000, (int) $voucher->total_paisa);
        $this->assertSame(0, (int) $voucher->paid_paisa);
        $this->assertSame(-1500000, $this->balance('2010', $rafiq->id));
        $this->assertSame(1500000, $this->balance('5100'));
        $this->assertTrue($rafiq->roles()->where('role_key', 'supplier')->exists());

        // The same day again: no second run (one per bill and date).
        $this->assertSame(0, BillScheduler::run('2027-01-05')['runs']);

        // The reminder shows on 09/01/2027, 3 days before the 12th.
        Carbon::setTestNow(Carbon::parse('2027-01-09 07:00', 'Asia/Dhaka'));
        $this->assertSame(1, BillScheduler::remind('2027-01-09')['reminders']);
        $this->assertNotNull($run->fresh()->reminded_at);
        $this->assertSame(0, BillScheduler::remind('2027-01-09')['reminders'], 'reminded once');

        // The day after the last date it turns overdue.
        Carbon::setTestNow(Carbon::parse('2027-01-13 07:00', 'Asia/Dhaka'));
        $this->assertSame(1, BillScheduler::remind('2027-01-13')['overdue']);

        // Batch 21: both were really told in the app, each once, and lead to the bill.
        $told = \App\Modules\Notifications\Models\Notification::withoutGlobalScopes()->where('type', 'bill.due')->where('channel', 'in_app')->orderBy('created_at')->get();
        $this->assertCount(2, $told);
        $this->assertStringContainsString('12', strtr((string) $told[0]->body, ['১' => '1', '২' => '2']));
        $this->assertStringContainsString('/panel/recurring_bills/'.$run->recurring_bill_id, (string) $told[0]->url);
        $this->assertSame(RecurringBillRun::OVERDUE, $run->fresh()->status);
    }

    public function test_paying_a_payable_run_posts_supplier_payments_up_to_the_due(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-08 10:00', 'Asia/Dhaka'));
        $rafiq = $this->party('মালিক রফিক', 'landlord');
        $bill = $this->bill(['party_id' => $rafiq->id, 'auto_create' => 'payable']);
        BillScheduler::makeRuns($bill, '2027-01-08');
        $run = RecurringBillRun::withoutGlobalScope('business')->where('recurring_bill_id', $bill->id)->firstOrFail();

        $part = Bills::pay($run, ['amount_paisa' => 1000000, 'paid_on' => '2027-01-08', 'payment_account_id' => $this->account('1010')], $this->owner['user']->id);
        $this->assertSame('supplier_payment', $part->voucher_type);
        $this->assertSame(RecurringBillRun::DUE, $run->fresh()->status);

        try {
            Bills::pay($run, ['amount_paisa' => 600000, 'paid_on' => '2027-01-08', 'payment_account_id' => $this->account('1010')], $this->owner['user']->id);
            $this->fail('more than the due was accepted');
        } catch (BillException $e) {
            $this->assertSame('recurring_bills.errors.above_due', $e->key);
        }

        Bills::pay($run, ['amount_paisa' => 500000, 'paid_on' => '2027-01-08', 'payment_account_id' => $this->account('1010')], $this->owner['user']->id);
        $this->assertSame(RecurringBillRun::PAID, $run->fresh()->status);
        $this->assertSame(0, $this->balance('2010', $rafiq->id));
        $this->assertSame(-1500000, $this->balance('1010'));

        // The bill cannot be reversed while a payment of it stands; reversing a payment opens the run again.
        Vouchers::reverse($part, 'ভুল করে লেখা হয়েছিল, আবার লিখব');
        $this->assertSame(RecurringBillRun::DUE, Bills::sync($run->fresh(), null, '2027-01-08')->status);
    }

    public function test_a_draft_run_is_paid_by_one_expense_and_paid_twice_is_refused(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-10 10:00', 'Asia/Dhaka'));
        $bill = $this->bill(['name' => 'বিদ্যুৎ বিল', 'bill_kind' => 'electricity', 'expense_account_id' => $this->account('5110'),
            'day_of_month' => 10, 'amount_kind' => 'variable', 'amount_paisa' => null, 'estimated_paisa' => 250000]);
        BillScheduler::makeRuns($bill, '2027-01-10');
        $run = RecurringBillRun::withoutGlobalScope('business')->where('recurring_bill_id', $bill->id)->firstOrFail();
        $this->assertNull($run->amount_paisa, 'a variable bill waits for its amount');
        $this->assertSame(0, Voucher::withoutGlobalScope('business')->count(), 'a draft posts nothing (BR-M13.13-02)');

        $voucher = Bills::pay($run, ['amount_paisa' => 231000, 'paid_on' => '2027-01-10', 'payment_account_id' => $this->account('1010')], $this->owner['user']->id);

        $this->assertSame('expense', $voucher->voucher_type);
        $this->assertSame(231000, (int) $voucher->paid_paisa);
        $this->assertSame(231000, $this->balance('5110'));
        $this->assertSame(RecurringBillRun::PAID, $run->fresh()->status);
        $this->assertSame((string) $run->id, $voucher->fresh()->metaValue('recurring_bill_run_id'));

        $this->expectException(BillException::class);
        Bills::pay($run->fresh(), ['amount_paisa' => 231000, 'paid_on' => '2027-01-10', 'payment_account_id' => $this->account('1010')], $this->owner['user']->id);
    }

    public function test_a_template_change_reaches_future_runs_only(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-05 06:00', 'Asia/Dhaka'));
        $bill = $this->bill();
        BillScheduler::run('2027-01-05');

        $data = $bill->only(['name', 'bill_kind', 'expense_account_id', 'party_id', 'frequency', 'interval_days', 'day_of_month', 'month_of_year',
            'amount_kind', 'estimated_paisa', 'due_after_days', 'remind_before_days', 'auto_create', 'payment_account_id', 'active']);
        Bills::save($this->business, $bill, ['starts_on' => '2027-01-01', 'ends_on' => null, 'amount_paisa' => 1800000] + $data, $this->owner['user']->id);

        Carbon::setTestNow(Carbon::parse('2027-02-05 06:00', 'Asia/Dhaka'));
        BillScheduler::run('2027-02-05');

        $amounts = RecurringBillRun::withoutGlobalScope('business')->where('recurring_bill_id', $bill->id)->orderBy('bill_date')->pluck('amount_paisa')->all();
        $this->assertSame([1500000, 1800000], array_map('intval', $amounts));
    }

    public function test_the_form_takes_bangla_digits_and_checks_the_edge_cases(): void
    {
        $base = [
            'name' => 'দোকান ভাড়া', 'bill_kind' => 'rent', 'expense_account_id' => $this->account('5100'), 'frequency' => 'monthly',
            'day_of_month' => '৫', 'starts_on' => now('Asia/Dhaka')->addDays(3)->toDateString(), 'amount_kind' => 'fixed', 'amount' => '১৫,০০০',
            'due_after_days' => '৭', 'remind_before_days' => '৩', 'auto_create' => 'draft', 'active' => '1',
        ];

        $this->post(route('panel.recurring_bills.store'), $base)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1500000, (int) RecurringBill::query()->where('name', 'দোকান ভাড়া')->value('amount_paisa'));

        $this->post(route('panel.recurring_bills.store'), ['name' => 'অন্য ভাড়া', 'day_of_month' => '31'] + $base)->assertSessionHasErrors('day_of_month');
        $this->post(route('panel.recurring_bills.store'), ['name' => 'অন্য ভাড়া', 'ends_on' => '2020-01-01'] + $base)->assertSessionHasErrors('ends_on');
        $this->post(route('panel.recurring_bills.store'), ['name' => 'অন্য ভাড়া', 'due_after_days' => '2', 'remind_before_days' => '5'] + $base)->assertSessionHasErrors('remind_before_days');
        $this->post(route('panel.recurring_bills.store'), ['name' => 'অন্য ভাড়া', 'auto_create' => 'payable'] + $base)->assertSessionHasErrors('party_id');
        $this->post(route('panel.recurring_bills.store'), $base)->assertSessionHasErrors('name');
    }

    public function test_pages_open_and_mark_paid_works_from_the_page(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-06 09:00', 'Asia/Dhaka'));
        $bill = $this->bill(['remind_before_days' => 7]);
        BillScheduler::makeRuns($bill, '2027-01-06');
        $run = RecurringBillRun::query()->firstOrFail();

        $this->get(route('panel.recurring_bills.index'))->assertOk()->assertSee('দোকান ভাড়া')->assertSee(__('recurring_bills.due_now'));
        $this->get(route('panel.recurring_bills.show', $bill))->assertOk();
        $this->get(route('panel.recurring_bills.create'))->assertOk();
        $this->get(route('panel.recurring_bills.runs.pay', $run))->assertOk();

        $this->post(route('panel.recurring_bills.runs.pay.store', $run), [
            'amount' => '১৫০০০', 'paid_on' => '2027-01-06', 'payment_account_id' => $this->account('1010'),
        ])->assertSessionHasNoErrors()->assertRedirect(route('panel.recurring_bills.show', $bill));

        $this->assertSame(RecurringBillRun::PAID, $run->fresh()->status);

        $this->post(route('panel.recurring_bills.runs.pay.store', $run), [
            'amount' => '15000', 'paid_on' => '2027-01-06', 'payment_account_id' => $this->account('1010'),
        ])->assertSessionHasErrors('amount');
    }

    public function test_a_viewer_cannot_add_a_bill(): void
    {
        $this->signInStaff($this->business, 'viewer');

        $this->get(route('panel.recurring_bills.create'))->assertForbidden();
    }
}
