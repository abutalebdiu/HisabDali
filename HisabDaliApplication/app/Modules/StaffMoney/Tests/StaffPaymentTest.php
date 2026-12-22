<?php

namespace App\Modules\StaffMoney\Tests;

use App\Models\AuditLog;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\StaffMoney\Models\StaffAdvance;
use App\Modules\StaffMoney\Models\StaffPayment;
use App\Modules\StaffMoney\Support\StaffPayments;
use App\Modules\StaffMoney\Support\StaffMoneyException;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M79.09 Paying what is owed: partly, many at once, from a salary sheet, never too much and never twice; the statement, and who sees it. Added by hand (batch 19). */
class StaffPaymentTest extends TestCase
{
    use RefreshDatabase, StaffMoneyTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clockAt('2026-12-22 12:00');
    }

    public function test_pay_partly_and_never_more_than_is_owed(): void
    {
        [, $business] = $this->owner();
        $karim = $this->employee($business);
        $id = (string) $karim->id;
        $this->paying($business, [$id => '100'])->assertSessionHasErrors('amounts.'.$id);
        $run = $this->salary($business, '2026-11', [[$karim, 1800050]]);
        $cash = $this->net($business, '1010');
        $key = (string) Str::uuid7();
        $this->paying($business, [$id => '১০,০০০'], ['key' => $key, 'reference' => 'TX99'])->assertSessionHasNoErrors()->assertRedirect(route('panel.staff_payments.show', StaffPayment::query()->sole()));
        // The same form again, and even with another amount, pays nothing more.
        $this->paying($business, [$id => '১০,০০০'], ['key' => $key])->assertSessionHas('success', 'এই টাকা দেওয়া আগেই লেখা হয়েছে। দ্বিতীয়বার লেখা হয়নি।');
        $this->paying($business, [$id => '500'], ['key' => $key])->assertSessionHasNoErrors();
        $this->assertSame([1, $cash - 1000000], [StaffPayment::query()->count(), $this->net($business, '1010')]);
        $this->assertBooks($business, $karim, 800050, 0);
        $this->assertSame([$id => 1000000], StaffPayments::paidForRun($business, (string) $run->id));

        $this->paying($business, [$id => '8000.51'])->assertSessionHasErrors('amounts.'.$id);
        $this->paying($business, [$id => ''])->assertSessionHasErrors('amounts.'.$id);
        $this->paying($business, [$id => '-5'])->assertSessionHasErrors('amounts.'.$id);
        $this->paying($business, [], ['people' => []])->assertSessionHasErrors('people');
        $this->paying($business, [$id => '10'], ['day' => '2026-12-23'])->assertSessionHasErrors('day');
        $this->paying($business, [$id => '10'], ['account_id' => $this->account($business, '2020')])->assertSessionHasErrors('account_id');
        $this->assertBooks($business, $karim, 800050, 0);

        // Undone with a reason: owed again, the money back in the cash.
        $payment = StaffPayment::query()->sole();
        $this->get(route('panel.staff_payments.show', $payment))->assertOk()->assertSee('TX99')->assertSee('৳১০,০০০.০০');
        $this->post(route('panel.staff_payments.undo', $payment), ['reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.staff_payments.undo', $payment), ['reason' => 'টাকা আসলে দেওয়া হয়নি'])->assertSessionHasNoErrors();
        $this->post(route('panel.staff_payments.undo', $payment), ['reason' => 'টাকা আসলে দেওয়া হয়নি'])->assertSessionHasErrors('reason');
        $this->assertBooks($business, $karim, 1800050, 0);
        $this->assertSame([[], $cash], [StaffPayments::paidForRun($business, (string) $run->id), $this->net($business, '1010')]);
    }

    public function test_what_is_over_becomes_an_advance_when_asked_so(): void
    {
        [, $business] = $this->owner();
        $karim = $this->employee($business);
        $id = (string) $karim->id;
        $this->salary($business, '2026-11', [[$karim, 500000]]);
        $key = (string) Str::uuid7();
        $more = ['more' => '1', 'months' => '২', 'first_month' => '2027-01', 'key' => $key];
        $this->paying($business, [$id => '6500'], $more)->assertSessionHasNoErrors();
        $this->paying($business, [$id => '6500'], $more)->assertSessionHasNoErrors();
        $this->assertBooks($business, $karim, 0, 150000);
        $this->assertSame([500000, 150000, 75000], [StaffPayment::query()->sole()->amount_paisa, ($a = StaffAdvance::query()->sole())->amount_paisa, $a->instalment_paisa]);

        // Nothing owed at all: all of it is an advance, and there is no payment of nothing.
        $this->paying($business, [$id => '100'], ['key' => (string) Str::uuid7()] + $more)->assertSessionHasNoErrors()->assertRedirect(route('panel.staff_advances.show', StaffAdvance::query()->orderByDesc('number')->first()));
        $this->assertBooks($business, $karim, 0, 160000);
        $this->assertSame(1, StaffPayment::query()->count());
    }

    public function test_many_at_once_from_a_salary_sheet_all_or_nobody(): void
    {
        [, $business] = $this->owner();
        [$karim, $rina, $habib] = [$this->employee($business), $this->employee($business, 'রিনা'), $this->employee($business, 'হাবিব')];
        [$k, $r, $h] = [(string) $karim->id, (string) $rina->id, (string) $habib->id];
        $november = $this->salary($business, '2026-11', [[$karim, 1000000], [$rina, 900000]], '2026-11-30');
        $december = $this->salary($business, '2026-12', [[$karim, 1100000]]);
        $this->get(route('panel.staff_payments.create', ['run' => $november->id]))->assertOk()->assertSee('রিনা')->assertSee('১০০০০.০০')->assertDontSee('হাবিব')->assertDontSee('২১০০০.০০');

        // More than the sheet gives, somebody not on it, a wrong one among right ones: nobody is paid.
        $this->paying($business, [$k => '10000.01', $r => '9000'], ['run_id' => $november->id])->assertSessionHasErrors('amounts.'.$k);
        $this->paying($business, [$k => '100', $h => '100'], ['run_id' => $november->id])->assertSessionHasErrors('amounts.'.$h);
        $this->paying($business, [$k => '100', $h => '100'])->assertSessionHasErrors('amounts.'.$h);
        $this->paying($business, [$k => '100'], ['run_id' => (string) Str::uuid7()])->assertSessionHasErrors('run');
        $this->assertSame(0, StaffPayment::query()->count());

        $this->paying($business, [$k => '4000', $r => '9000'], ['run_id' => $november->id])->assertSessionHasNoErrors()->assertRedirect(route('panel.staff_payments.index'));
        $this->assertEqualsCanonicalizing([$k => 400000, $r => 900000], StaffPayments::paidForRun($business, (string) $november->id));
        $this->assertSame([], StaffPayments::paidForRun($business, (string) $december->id));
        $this->get(route('panel.staff_payments.create', ['run' => $november->id]))->assertOk()->assertSee('৬০০০.০০')->assertDontSee('রিনা');

        // Paid without a sheet: the oldest one first.
        $this->paying($business, [$k => '7000'])->assertSessionHasNoErrors();
        $this->assertSame(1000000, StaffPayments::paidForRun($business, (string) $november->id)[$k]);
        $this->assertSame([$k => 100000], StaffPayments::paidForRun($business, (string) $december->id));
        $this->assertBooks($business, $karim, 1000000, 0);
        $this->assertBooks($business, $rina, 0, 0);
        $this->get(route('panel.staff_payments.create'))->assertOk()->assertSee('করিম মিয়া')->assertDontSee('রিনা');

        // A sheet that was undone is not paid from.
        $december->forceFill(['state' => PayRun::REVERSED])->save();
        $this->get(route('panel.staff_payments.create', ['run' => $december->id]))->assertRedirect(route('panel.staff_book.index'));
    }

    public function test_farm_wages_and_salary_are_one_figure(): void
    {
        [$owner, $business] = $this->owner('farm');
        $karim = $this->employee($business);
        $k = (string) $karim->id;
        $bill = fn (int $paisa) => \App\Modules\Ledger\Support\Posting::post($business, '2026-12-10', [['account' => '5140', 'debit' => $paisa, 'party_id' => (string) $karim->party_id], ['account' => '2020', 'credit' => $paisa, 'party_id' => (string) $karim->party_id]], ['type' => 'labour_attendance', 'id' => (string) Str::uuid7()], memo: 'মজুরি', rule: 'wage_bill.v1');
        $bill(60000);
        $run = $this->salary($business, '2026-12', [[$karim, 1000000]]);
        $this->assertBooks($business, $karim, 1060000, 0);
        $this->paying($business, [$k => '10600'])->assertSessionHasNoErrors();
        $this->assertBooks($business, $karim, 0, 0);
        $payment = StaffPayment::query()->with('runs')->sole();
        $this->assertSame([1060000, 1000000], [$payment->amount_paisa, $payment->runs->sole()->amount_paisa]);
        $this->get(route('panel.staff_payments.show', $payment))->assertOk()->assertSee('অন্য পাওনা');

        // Paid on the page of the farm instead: the sheet still knows that somebody was paid.
        $next = $this->salary($business, '2026-11', [[$karim, 500000]]);
        \App\Modules\Ledger\Support\Posting::post($business, '2026-12-21', [['account' => '2020', 'debit' => 200000, 'party_id' => (string) $karim->party_id], ['account' => '1010', 'credit' => 200000]], ['type' => 'labour_wage_payment', 'id' => (string) Str::uuid7()], rule: 'wage_payment.v1');
        $this->assertSame([$k => 200000], StaffPayments::paidForRun($business, (string) $next->id));

        // Who may not see salaries sees only what the farm owes, on the pages of the farm.
        $this->signInStaff($business, 'data_entry');
        $this->openBusinessAs(auth()->user(), $business);
        $party = (string) $karim->party_id;
        $this->assertSame([$party => 0], WageBook::shown((string) $business->id, [$party]));
        $this->assertSame([60000, 200000], [collect(WageBook::statement((string) $business->id, $party))->sum('bill'), collect(WageBook::statement((string) $business->id, $party))->sum('paid')]);
        $this->asMember($owner, $business);
        $this->assertSame([$party => 300000], WageBook::shown((string) $business->id, [$party]));
        $this->assertSame((string) $run->id, (string) $payment->runs->sole()->run_id);
    }

    public function test_the_statement_and_who_may_see_it(): void
    {
        [$owner, $business] = $this->owner();
        [$salma, $login] = $this->employeeWithLogin($business);
        $rina = $this->employee($business, '=রিনা');
        $this->asMember($owner, $business);
        $this->salary($business, '2026-11', [[$salma, 1234500], [$rina, 777700]], '2026-11-30');
        $this->paying($business, [(string) $salma->id => '2345'])->assertSessionHasNoErrors();
        $this->giving($business, $salma, '1000')->assertSessionHasNoErrors();
        $this->get(route('panel.staff_book.index'))->assertOk()->assertSee('সালমা খাতুন')->assertSee('৳১০,০০০.০০')->assertSee('৳১৭,৭৭৭.০০');
        $page = $this->get(route('panel.staff_book.show', [$salma, 'from' => '২০২৬-১২-০১', 'to' => '2026-12-31']))->assertOk();
        $page->assertSeeInOrder(['আগের হিসাব', '৳১২,৩৪৫.০০', 'SP-০০০১', '৳২,৩৪৫.০০', '৳১০,০০০.০০', 'SA-০০০১']);
        $this->get(route('panel.staff_book.show', [$salma, 'print' => 1]))->assertOk()->assertSee('কর্মচারীর সই');
        $csv = $this->get(route('panel.staff_book.statement.csv', [$salma, 'from' => '2026-11-01', 'to' => '2026-12-31']))->assertOk()->streamedContent();
        $this->assertStringContainsString(',12345.00,0.00,12345.00,', $csv);
        $this->assertStringContainsString(',0.00,2345.00,10000.00,', $csv);
        $this->assertStringContainsString("'=রিনা", $this->get(route('panel.staff_book.csv'))->streamedContent());

        // One line a day in the change log for each look, without an amount.
        $looks = AuditLog::query()->withoutGlobalScopes()->where('event', 'hr.salary.viewed')->where('subject_id', $salma->id)->get();
        $this->assertCount(1, $looks);
        $this->assertStringNotContainsString('12345', $looks->toJson());

        // She sees her own book, and nobody else's anywhere.
        $this->asMember($login, $business);
        $this->get(route('panel.my_salary.index'))->assertOk()->assertSee('৳১০,০০০.০০')->assertDontSee('৳৭,৭৭৭.০০')->assertDontSee('রিনা');

        foreach ([route('panel.staff_book.index'), route('panel.staff_book.csv'), route('panel.staff_book.show', $salma), route('panel.staff_book.statement.csv', $rina), route('panel.staff_payments.index'), route('panel.staff_payments.create'), route('panel.staff_payments.show', StaffPayment::query()->withoutGlobalScope('business')->sole()), route('panel.staff_advances.index'), route('panel.staff_advances.show', StaffAdvance::query()->withoutGlobalScope('business')->sole()), route('panel.staff_advances.settings')] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->paying($business, [(string) $rina->id => '1'])->assertForbidden();
        $this->signInStaff($business, 'manager');
        $this->get(route('panel.staff_book.index'))->assertForbidden();
        $this->get(route('panel.my_salary.index'))->assertNotFound();

        // Another business has none of it.
        [, $other] = $this->owner();
        $mine = $this->employee($other);
        $this->get(route('panel.staff_book.show', $salma))->assertNotFound();
        $this->get(route('panel.staff_payments.show', StaffPayment::query()->withoutGlobalScope('business')->sole()))->assertNotFound();
        $this->paying($other, [(string) $salma->id => '10'])->assertSessionHasErrors('amounts');
        $this->giving($other, $salma, '10')->assertNotFound();
        $this->giving($other, $mine, '10', ['account_id' => $this->account($business, '1010')])->assertSessionHasErrors('account_id');
        $this->assertSame(1, StaffPayment::query()->withoutGlobalScope('business')->count());
    }

    public function test_the_same_moment_and_a_refused_posting_leave_nothing_behind(): void
    {
        [, $business] = $this->owner();
        $karim = $this->employee($business);
        $this->salary($business, '2026-11', [[$karim, 100000]]);
        $business->forceFill(['lock_date' => '2026-12-21'])->save();
        $this->paying($business, [(string) $karim->id => '1000'], ['day' => '2026-12-20'])->assertSessionHasErrors('day');
        $this->assertSame([0, 0], [StaffPayment::query()->count(), DB::table('staff_payment_runs')->count()]);
        $this->giving($business, $karim, '1000', ['day' => '2026-12-20'])->assertSessionHasErrors('day');
        $this->assertSame(0, StaffAdvance::query()->count());
        $this->assertBooks($business, $karim, 100000, 0);
        $this->expectException(StaffMoneyException::class);
        StaffPayments::pay($business, [(string) $karim->id => 100001], ['account_id' => $this->account($business, '1010'), 'day' => '2026-12-22', 'key' => (string) Str::uuid7()], (string) $business->owner_id);
    }

    public function test_every_page_is_there_in_english(): void
    {
        [$user, $business] = $this->owner();
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        $membership = \App\Models\Membership::query()->withoutGlobalScope('business')->where('business_id', $business->id)->where('user_id', $user->id)->value('id');
        $karim = $this->employee($business, 'Karim', ['membership_id' => $membership]);
        $run = $this->salary($business, '2026-11', [[$karim, 1000000]]);
        $this->paying($business, [(string) $karim->id => '4000'])->assertSessionHasNoErrors();
        $this->paying($business, [(string) $karim->id => '10'])->assertSessionHasNoErrors();
        $this->giving($business, $karim, '900', ['months' => 3, 'reason' => 'Repairs'])->assertSessionHasNoErrors();
        $advance = StaffAdvance::query()->sole();
        $this->post(route('panel.staff_advances.back', $advance), ['back_amount' => '100', 'account_id' => $this->account($business, '1010'), 'back_day' => '2026-12-22', 'key' => (string) Str::uuid7()])->assertSessionHasNoErrors();
        $this->post(route('panel.staff_advances.put_off', $advance), ['month' => '2027-01', 'reason' => 'Eid'])->assertSessionHasNoErrors();
        $this->post(route('panel.staff_advances.replan', $advance), ['new_instalment' => '200', 'reason' => 'Asked for it'])->assertSessionHasNoErrors();
        \App\Modules\StaffMoney\Support\StaffMoneySettings::save($business->refresh(), ['self_ask' => 1]);
        $this->post(route('panel.my_salary.ask'), ['amount' => '50', 'months' => 1, 'first_month' => '2027-01'])->assertSessionHasNoErrors();
        $asked = StaffAdvance::query()->where('state', 'asked')->sole();
        [$payment, $undone] = StaffPayment::query()->orderBy('number')->get()->all();
        $this->post(route('panel.staff_payments.undo', $undone), ['reason' => 'It was a mistake'])->assertSessionHasNoErrors();

        foreach ([route('panel.staff_book.index'), route('panel.staff_book.show', $karim), route('panel.staff_book.show', [$karim, 'print' => 1]), route('panel.staff_payments.index'), route('panel.staff_payments.create'), route('panel.staff_payments.create', ['employee' => $karim->id]), route('panel.staff_payments.create', ['run' => $run->id]),
            route('panel.staff_payments.show', $payment), route('panel.staff_payments.show', $undone), route('panel.staff_advances.index'), route('panel.staff_advances.index', ['tab' => 'asked']), route('panel.staff_advances.create'), route('panel.staff_advances.create', ['employee' => $karim->id]), route('panel.staff_advances.show', $advance), route('panel.staff_advances.show', $asked),
            route('panel.staff_advances.settings'), route('panel.my_salary.index')] as $url) {
            $page = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/(>|title="|label="|placeholder="|\s)(hr|staff_money|staff_payments|staff_advances|payroll|hr_attendance|ui)\.[a-z_]+/', $page, $url);
            preg_match('/<main\b.*?<\/main>/s', $page, $m);
            $this->assertDoesNotMatchRegularExpression('/[\x{0985}-\x{09B9}]{3,}/u', str_replace($business->name, '', strip_tags($m[0] ?? 'missing')), $url);
        }

        $this->assertNotNull(CurrentBusiness::id());
    }
}
