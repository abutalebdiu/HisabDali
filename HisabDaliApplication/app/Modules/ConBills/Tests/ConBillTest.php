<?php

namespace App\Modules\ConBills\Tests;

use App\Modules\ConBills\Models\ConBill;
use App\Modules\ConBills\Models\ConDeduction;
use App\Modules\ConBills\Support\BillNews;
use App\Modules\ConBills\Support\BillReports;
use App\Modules\ConBills\Support\Bills;
use App\Modules\ConBills\Support\ClientMoney;
use App\Modules\ConBills\Support\Deductions;
use App\Modules\ConBills\Support\Securities;
use App\Modules\ConProfit\Support\Profit;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M45.05 The books of running bills, client money, securities and deductions. Added by hand (batch 28). */
class ConBillTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    public function test_a_bill_goes_into_the_books_only_when_it_is_passed(): void
    {
        $bill = $this->bill($this->school, 1000000);
        $this->assertSame([1, 'draft'], [$bill->no, $bill->state]);
        Bills::send($bill, '2026-12-12');
        $this->assertCon([]);

        // Passed for less than claimed: 5% is kept back as agreed.
        $bill = $this->pass($bill->fresh(), ['this' => 90000000]);
        $this->assertSame([90000000, 4500000, 85500000], [$bill->certified_paisa, $bill->retention_paisa, $bill->payable()]);
        $this->assertStringStartsWith('WB-', $bill->voucher->number);
        $this->assertCon(['1100' => 855000, '1170' => 45000, '4961' => -900000], $this->school);
        $this->assertSame(85500000, $this->contractorBalance('1100', $this->school, (string) $this->engineerOffice->id));
        $this->assertSame(4500000, $this->contractorBalance('1170', $this->school, (string) $this->engineerOffice->id));
        $this->assertFigures(['billed' => 900000, 'received' => 0, 'due' => 855000, 'retention' => 45000, 'security' => 0, 'advance_left' => 0, 'vat' => 0, 'tax' => 0], $this->school);
        // What is still to come of the bill is the due of its voucher.
        $this->assertSame(85500000, $bill->voucher->duePaisa());
        $this->assertSame(0, Bills::figures($this->house)['billed']);
    }

    public function test_the_other_sum_is_worked_out_from_the_bills_before(): void
    {
        $this->pass($this->bill($this->school, 1000000));
        $second = Bills::make($this->school, ['form_key' => (string) Str::uuid(), 'billed_on' => '2026-12-20', 'upto' => 160000000], $this->conUserId);
        $this->assertSame(['before' => 100000000, 'this' => 60000000, 'upto' => 160000000], Bills::worths([(string) $this->school->id])[(string) $second->id]);

        $this->refused('below_before', fn () => Bills::change($second, ['billed_on' => '2026-12-20', 'upto' => 100000000]));
        $this->refused('differ', fn () => Bills::change($second, ['billed_on' => '2026-12-20', 'upto' => 160000000, 'this' => 50000000]));
        $this->refused('sum', fn () => $this->bill($this->school, 0));
        $this->pass($second, ['upto' => 150000000, 'day' => '2026-12-22']);
        $this->assertFigures(['billed' => 1500000, 'retention' => 75000], $this->school);

        // Pieces of work say the sum; a sum that does not fit them is refused.
        $line = ['what' => 'ঢালাই', 'quantity' => '12.5', 'unit' => 'ঘনমিটার', 'rate' => 1000000, 'amount' => 12500000];
        $third = Bills::make($this->school, ['form_key' => (string) Str::uuid(), 'billed_on' => '2026-12-23', 'lines' => [$line]], $this->conUserId);
        $this->assertSame([12500000, 'this', 1], [$third->claim_paisa, $third->basis, $third->lines()->count()]);
        $this->refused('lines_differ', fn () => Bills::change($third, ['billed_on' => '2026-12-23', 'this' => 100, 'lines' => [$line]]));
    }

    public function test_bills_have_one_number_and_follow_their_order(): void
    {
        $key = (string) Str::uuid();
        $first = $this->bill($this->school, 1000, ['form_key' => $key]);
        $this->assertTrue($first->is($this->bill($this->school, 1000, ['form_key' => $key])));
        $second = $this->bill($this->school, 2000);
        $other = $this->bill($this->house, 500);
        $this->assertSame([1, 2, 1], [$first->no, $second->no, $other->no]);
        $this->refused('form', fn () => $this->bill($this->house, 1000, ['form_key' => $key]));

        $this->refused('earlier_first', fn () => $this->pass($second));
        $this->refused('not_last', fn () => Bills::cancel($first, 'ভুল'));
        Bills::cancel($second, 'ভুল');
        $final = $this->bill($this->school, 3000, ['is_final' => true]);
        $this->assertSame(2, $final->no);
        $this->refused('after_final', fn () => $this->bill($this->school, 10));
        $this->refused('final_not_last', fn () => Bills::change($first, ['billed_on' => '2026-12-10', 'this' => 100, 'is_final' => true]));

        $this->pass($first);
        $this->refused('state', fn () => $this->pass($first));
        $this->refused('day_before', fn () => $this->pass($final, ['day' => '2026-12-09']));
        $this->pass($final);
        $this->refused('later_bill_first', fn () => Vouchers::reverse($first->fresh()->voucher, 'ভুল অঙ্ক লেখা হয়েছিল', $this->conUserId));
        Vouchers::reverse($final->fresh()->voucher, 'ভুল অঙ্ক লেখা হয়েছিল', $this->conUserId);
        $this->assertSame(['sent', null, null, 0], [$final->fresh()->state, $final->fresh()->voucher_id, $final->fresh()->certified_paisa, $final->fresh()->retention_paisa]);
        $this->assertCon(['1100' => 950, '1170' => 50, '4961' => -1000], $this->school);
        // It can be passed again.
        $this->pass($final->fresh());
        $this->assertFigures(['billed' => 4000], $this->school);
    }

    public function test_more_than_the_contract_needs_a_yes(): void
    {
        $this->pass($this->bill($this->house, 500000));
        $this->refused('over_contract', fn () => $this->bill($this->house, 150000));
        $bill = $this->bill($this->house, 150000, ['over_ok' => true]);
        $this->refused('over_contract', fn () => $this->pass($bill));
        $this->pass($bill, ['over_ok' => true]);
        $this->assertFigures(['billed' => 650000, 'retention' => 0], $this->house);

        $open = $this->contractorProject('বারান্দা', $this->anis);
        $this->assertSame(1, $this->bill($open, 99000000)->no);
        Projects::move($open, 'cancelled', ['reason' => 'কাজ হচ্ছে না', 'sure' => true], $this->conUserId);
        $this->refused('closed', fn () => $this->bill($open->fresh(), 5));
    }

    public function test_a_payment_with_vat_and_tax_taken_off_closes_the_oldest_bill_first(): void
    {
        $first = $this->pass($this->bill($this->school, 100000));
        $second = $this->pass($this->bill($this->school, 200000));
        $this->refused('more_than_due', fn () => $this->take($this->school, ['cash' => 285001]));
        $this->refused('account', fn () => $this->take($this->school, ['cash' => 10, 'account_id' => null]));
        $this->refused('other_words', fn () => $this->take($this->school, ['cash' => 10, 'other' => 5]));
        $this->refused('before_bill', fn () => $this->take($this->school, ['cash' => 10, 'day' => '2026-12-14']));
        $this->refused('no_due', fn () => $this->take($this->house, ['cash' => 10]));

        $cash = $this->contractorBalance('1010');
        $entry = $this->take($this->school, ['cash' => 100000, 'vat' => 7500, 'tax' => 5000, 'retention' => 1000, 'other' => 500, 'other_words' => 'ল্যাব পরীক্ষা', 'papers' => ['vat' => ['no' => '6.6/12', 'on' => '2026-12-20', 'got' => true]]]);
        $this->assertStringStartsWith('WR-', $entry->voucher->number);
        $this->assertSame([11400000, 11400000, 0], [(int) $entry->voucher->total_paisa, (int) $entry->voucher->paid_paisa, $entry->voucher->duePaisa()]);
        $this->assertSame(10000000, $this->contractorBalance('1010') - $cash);
        $this->assertSame([0, 27500000 - 11400000 + 1000000], [Bills::dues([$first])[(string) $first->id], Bills::dues([$second])[(string) $second->id]]);
        $this->assertCon(['1100' => 171000, '1170' => 16000, '1180' => 7500, '1185' => 5000, '4961' => -300000, '5994' => 500], $this->school);
        $this->assertFigures(['received' => 100000, 'due' => 171000, 'retention' => 16000, 'vat' => 7500, 'tax' => 5000], $this->school);
        $this->assertSame([true, false], [$entry->deductions->firstWhere('kind', 'vat')->hasPaper(), $entry->deductions->firstWhere('kind', 'tax')->hasPaper()]);

        // The bill cannot go while money stands on it; the money can.
        $this->refused('payment_first', fn () => Vouchers::reverse($second->fresh()->voucher, 'ভুল অঙ্ক লেখা হয়েছিল', $this->conUserId));
        Vouchers::reverse($entry->voucher, 'ভুল অঙ্ক লেখা হয়েছিল', $this->conUserId);
        $this->assertCon(['1100' => 285000, '1170' => 15000, '4961' => -300000], $this->school);
        $this->assertFigures(['received' => 0, 'vat' => 0, 'tax' => 0], $this->school);
        // Only the named bill.
        $this->take($this->school, ['cash' => 50000, 'bill_id' => (string) $second->id]);
        $this->assertSame(14000000, Bills::dues([$second])[(string) $second->id]);
    }

    public function test_the_same_form_sent_twice_writes_once(): void
    {
        $this->pass($this->bill($this->house, 1000));
        $key = (string) Str::uuid();
        $a = $this->take($this->house, ['cash' => 400, 'form_key' => $key]);
        $b = $this->take($this->house, ['cash' => 400, 'form_key' => $key]);
        $this->assertTrue($a->is($b));
        $this->assertFigures(['received' => 400, 'due' => 600], $this->house);
        $this->assertSame(60000, SalesBook::receivable((string) $this->contractor->id, (string) $this->anis->id));
    }

    public function test_an_advance_is_taken_off_the_bills(): void
    {
        $advance = $this->take($this->school, ['cash' => 90000, 'tax' => 10000, 'day' => '2026-11-05'], 'advance');
        $this->assertCon(['1185' => 10000, '2190' => -100000], $this->school);
        $bill = $this->bill($this->school, 400000);
        $this->refused('advance_more', fn () => $this->pass($bill, ['advance' => 10000100]));
        $this->pass($bill, ['advance' => 6000000, 'other' => 100000, 'other_words' => 'পানির বিল']);
        $this->assertCon(['1100' => 319000, '1170' => 20000, '1185' => 10000, '2190' => -40000, '4961' => -400000, '5994' => 1000], $this->school);
        $this->assertFigures(['advance_left' => 40000, 'received' => 90000, 'due' => 319000], $this->school);
        $this->refused('advance_used', fn () => Vouchers::reverse($advance->voucher, 'ভুল অঙ্ক লেখা হয়েছিল', $this->conUserId));
        $this->refused('too_much', fn () => $this->pass($this->bill($this->school, 10), ['retention' => 100000]));
    }

    public function test_the_accountants_answer_is_for_new_entries_only(): void
    {
        $this->pass($this->bill($this->house, 100000));
        $before = $this->take($this->house, ['cash' => 1000, 'vat' => 75, 'tax' => 50]);
        ProjectSettings::save($this->contractor, ['bill_vat_as' => 'cost']);
        $this->take($this->house, ['cash' => 1000, 'vat' => 75, 'tax' => 50]);
        $this->assertCon(['1100' => 97750, '1180' => 75, '1185' => 100, '4961' => -100000, '5996' => 75], $this->house);
        $this->assertSame('apart', $before->deductions->firstWhere('kind', 'vat')->treat);

        // What stood apart is used in a return: only once, and only what is apart.
        $vat = ConDeduction::query()->where('kind', 'vat')->orderBy('created_at')->get();
        $this->refused('settled', fn () => Deductions::settle($this->contractor, 'vat', $vat->modelKeys(), 'cost', '2026-12-23', null, (string) Str::uuid(), $this->conUserId));
        $this->refused('owner_tax', fn () => Deductions::settle($this->contractor, 'vat', [$vat[0]->id], 'owner', '2026-12-23', null, (string) Str::uuid(), $this->conUserId));
        $this->refused('before_taken', fn () => Deductions::settle($this->contractor, 'vat', [$vat[0]->id], 'cost', '2026-12-19', null, (string) Str::uuid(), $this->conUserId));
        $entry = Deductions::settle($this->contractor, 'vat', [$vat[0]->id], 'cost', '2026-12-23', 'রিটার্ন', (string) Str::uuid(), $this->conUserId);
        $this->assertStringStartsWith('WT-', $entry->voucher->number);
        $this->assertCon(['1100' => 97750, '1185' => 100, '4961' => -100000, '5996' => 150], $this->house);
        $this->refused('settled', fn () => Deductions::settle($this->contractor, 'vat', [$vat[0]->id], 'cost', '2026-12-23', null, (string) Str::uuid(), $this->conUserId));
        $this->refused('settled_first', fn () => Vouchers::reverse($before->voucher, 'ভুল অঙ্ক লেখা হয়েছিল', $this->conUserId));
        Vouchers::reverse($entry->voucher, 'ভুল অঙ্ক লেখা হয়েছিল', $this->conUserId);
        $this->assertNull($vat[0]->fresh()->settled_entry_id);
        Vouchers::reverse($before->voucher, 'ভুল অঙ্ক লেখা হয়েছিল', $this->conUserId);
    }

    public function test_tax_of_two_projects_is_settled_in_one_voucher(): void
    {
        $this->pass($this->bill($this->house, 100000));
        $this->pass($this->bill($this->school, 100000));
        $this->take($this->house, ['cash' => 1000, 'tax' => 50]);
        $this->take($this->school, ['cash' => 1000, 'tax' => 70]);
        $entry = Deductions::settle($this->contractor, 'tax', ConDeduction::query()->pluck('id')->all(), 'owner', '2026-12-23', null, (string) Str::uuid(), $this->conUserId);
        $this->assertNull($entry->project_id);
        $this->assertSame([5000, 7000, 0], [$this->contractorBalance('3020', $this->house), $this->contractorBalance('3020', $this->school), $this->contractorBalance('1185')]);
        // How much tax it was is not in the change log.
        $this->assertDatabaseMissing('audit_logs', ['event' => 'service.contractor.con_settle.created', 'meta->total_paisa' => 12000]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'service.contractor.con_settle.created']);
    }

    public function test_retention_comes_back_or_is_lost(): void
    {
        $this->pass($this->bill($this->school, 100000));
        $this->refused('more_than_held', fn () => $this->take($this->school, ['cash' => 5001], 'retention'));
        $back = $this->take($this->school, ['cash' => 3000], 'retention');
        $lost = ClientMoney::lose($this->school, ['kind' => 'retention', 'amount' => 150000, 'day' => '2026-12-22', 'reason' => 'মেরামত না করায়', 'form_key' => (string) Str::uuid()], $this->conUserId);
        $this->assertCon(['1100' => 95000, '1170' => 500, '4961' => -100000, '5995' => 1500], $this->school);
        $this->refused('retention_first', fn () => Vouchers::reverse(ConBill::query()->firstOrFail()->voucher, 'ভুল অঙ্ক লেখা হয়েছিল', $this->conUserId));
        Vouchers::reverse($lost->voucher, 'ভুল করে লেখা হয়েছিল', $this->conUserId);
        Vouchers::reverse($back->voucher, 'ভুল করে লেখা হয়েছিল', $this->conUserId);
        Vouchers::reverse(ConBill::query()->firstOrFail()->voucher, 'ভুল অঙ্ক লেখা হয়েছিল', $this->conUserId);
        $this->assertCon([], $this->school);
    }

    public function test_security_is_given_comes_back_and_a_guarantee_costs_nothing(): void
    {
        $tender = $this->contractorProject('সেতু', $this->engineerOffice, [], false);
        $given = $this->security($tender, 50000, ['kind' => 'tender', 'ends_on' => '2026-12-20']);
        $this->assertStringStartsWith('WS-', $given->voucher->number);
        $this->assertCon(['1175' => 50000], $tender);
        $this->assertSame('late', Securities::state($given, Securities::held($given)));
        $this->refused('security', fn () => $this->take($this->school, ['cash' => 1, 'security_id' => (string) $given->id], 'security'));
        $this->refused('before_given', fn () => $this->take($tender, ['cash' => 1, 'security_id' => (string) $given->id, 'day' => '2026-12-04'], 'security'));
        $this->refused('more_than_held', fn () => $this->take($tender, ['cash' => 50001, 'security_id' => (string) $given->id], 'security'));
        $this->take($tender, ['cash' => 40000, 'security_id' => (string) $given->id], 'security');
        $this->refused('security_first', fn () => Vouchers::reverse($given->voucher, 'ভুল করে লেখা হয়েছিল', $this->conUserId));
        ClientMoney::lose($tender, ['kind' => 'security', 'security_id' => (string) $given->id, 'amount' => 1000000, 'day' => '2026-12-22', 'reason' => 'বাজেয়াপ্ত', 'form_key' => (string) Str::uuid()], $this->conUserId);
        $this->assertSame([0, 'done'], [Securities::held($given), Securities::state($given, 0)]);
        $this->assertCon(['5995' => 10000], $tender);
        $this->assertFigures(['security' => 0, 'received' => 0], $tender);

        $this->refused('ends_on', fn () => $this->security($tender, 100, ['form' => 'guarantee']));
        $paper = $this->security($tender, 100000, ['form' => 'guarantee', 'ends_on' => '2027-06-30', 'bank' => 'সোনালী ব্যাংক', 'number' => 'BG-9']);
        $this->assertNull($paper->voucher_id);
        $this->assertCon(['5995' => 10000], $tender);
        $this->refused('not_guarantee', fn () => Securities::close($given, '2026-12-23', null));
        Securities::close($paper, '2026-12-23', 'ফেরত এসেছে');
        $this->assertSame('done', Securities::state($paper->fresh(), 0));
    }

    public function test_the_app_tells_of_guarantees_and_once_a_month_of_what_is_late(): void
    {
        $this->pass($this->bill($this->school, 100000));
        $paper = $this->security($this->school, 100000, ['form' => 'guarantee', 'ends_on' => '2027-01-15']);
        $this->assertSame(1, BillNews::run());
        $this->assertSame(0, BillNews::run());
        $this->contractorClock('2027-01-09 09:00');
        $this->assertSame(1, BillNews::run());
        $this->contractorClock('2027-01-12 09:00');
        $this->assertSame(0, BillNews::run());
        // Retention is late when the time for defects is over: once a month.
        $this->school->forceFill(['defects_until' => '2027-01-20'])->save();
        $this->contractorClock('2027-01-21 09:00');
        $this->assertSame(1, BillNews::run());
        $this->assertSame(0, BillNews::run());
        $this->contractorClock('2027-02-02 09:00');
        $this->assertSame(1, BillNews::run());

        $told = Notification::query()->withoutGlobalScopes()->whereIn('type', ['con.guarantee_end', 'con.retention_due'])->get();
        $this->assertNotEmpty($told);
        $this->assertStringNotContainsString('৳', $told->pluck('body')->implode(' '));
        ProjectSettings::save($this->contractor, ['security_notice' => false]);
        $this->contractorClock('2027-03-02 09:00');
        $this->assertSame(0, BillNews::run());
        $this->assertNotNull($paper);
    }

    public function test_money_still_comes_after_the_project_is_closed(): void
    {
        $this->pass($this->bill($this->school, 100000));
        Projects::move($this->school, 'completed', ['on' => '2026-12-20'], $this->conUserId);
        Projects::move($this->school->fresh(), 'closed', ['sure' => true], $this->conUserId);
        $over = $this->school->fresh();
        $this->take($over, ['cash' => 95000]);
        $this->take($over, ['cash' => 5000], 'retention');
        $this->assertFigures(['due' => 0, 'retention' => 0, 'received' => 100000], $over);
        $this->refused('closed', fn () => $this->security($over, 5));
    }

    public function test_money_taken_on_another_page_is_not_taken_twice(): void
    {
        $this->pass($this->bill($this->house, 1000));
        SalesService::createCollection($this->contractor, ['party_id' => (string) $this->anis->id, 'voucher_date' => '2026-12-20', 'payments' => [['account_id' => $this->conCash, 'amount' => '700']]], $this->conUserId);
        $this->refused('party_less', fn () => $this->take($this->house, ['cash' => 1000]));
        $this->assertSame([(string) $this->anis->id => 30000], BillReports::dueRows($this->contractor)['less']);
        $this->take($this->house, ['cash' => 300]);
    }

    public function test_the_database_keeps_one_number_and_the_profit_is_that_of_the_books(): void
    {
        $bill = $this->pass($this->bill($this->school, 1000));
        ProjectSettings::save($this->contractor, ['bill_tax_as' => 'cost']);
        $this->take($this->school, ['cash' => 100, 'tax' => 30]);
        $profit = Profit::of($this->contractor, [(string) $this->school->id])[(string) $this->school->id];
        $this->assertSame([100000, 3000, 97000], [$profit['billed'], $profit['tax'], $profit['profit']]);
        $this->expectException(UniqueConstraintViolationException::class);
        $bill->replicate(['voucher_id'])->forceFill(['form_key' => (string) Str::uuid()])->save();
    }
}
