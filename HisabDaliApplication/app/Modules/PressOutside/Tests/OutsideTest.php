<?php

namespace App\Modules\PressOutside\Tests;

use App\Modules\Parties\Models\Party;
use App\Modules\PressEstimates\Tests\EstimateHelp;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressOutside\Models\PressOutsideBill;
use App\Modules\PressOutside\Models\PressOutsideRow;
use App\Modules\PressOutside\Models\PressOutsideWork;
use App\Modules\PressOutside\Support\Outside;
use App\Modules\PressOutside\Support\OutsideBills;
use App\Modules\PressOutside\Support\OutsideException;
use App\Modules\PressOutside\Support\OutsideList;
use App\Modules\PressRates\Tests\PressSetup;
use App\Modules\PressStock\Support\JobCost;
use App\Modules\PressStock\Tests\PaperHelp;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M46.05 Work given outside: what goes, what comes back, prices, bills in the books, what is owed. Added by hand (batch 29). */
class OutsideTest extends TestCase
{
    use EstimateHelp;
    use PaperHelp;
    use PressSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPress();
    }

    private function refused(string $reason, callable $do): void
    {
        try {
            $do();
        } catch (OutsideException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('press_outside.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    private function give(array $rows, array $more = []): PressOutsideWork
    {
        return Outside::give($this->press, $more + ['form_key' => $this->key(), 'supplier_name' => 'রহমান ল্যামিনেশন', 'day' => '2026-12-20', 'due_on' => '2026-12-22', 'rows' => $rows], $this->pressUserId);
    }

    private function came(PressOutsideWork $work, array $rows, array $more = []): PressOutsideWork
    {
        return Outside::back($work, $more + ['form_key' => $this->key(), 'day' => '2026-12-22', 'rows' => $rows], $this->pressUserId);
    }

    /** A paper with 1,000 of a job at ৳1.50 each and 2,000 of no job at ৳800 per 1,000. @return array{0: PressJob, 1: PressOutsideWork, 2: PressOutsideRow, 3: PressOutsideRow} */
    private function two(): array
    {
        $job = $this->plainJob();
        $work = $this->give([['job_id' => (string) $job->getKey(), 'kind' => 'f:'.$this->lamination->getKey(), 'what' => 'ম্যাট', 'sent' => 1000, 'basis' => 'each', 'price_paisa' => 150], ['kind' => 'k:die', 'sent' => 2000, 'basis' => 'thousand', 'price_paisa' => 80000]]);

        return [$job, $work, $work->rows[0], $work->rows[1]];
    }

    /** @return array<string, mixed> */
    private function bill(array $rows, array $more = []): array
    {
        return $more + ['form_key' => $this->key(), 'day' => '2026-12-23', 'bill_no' => 'R-৭৭', 'rows' => $rows];
    }

    public function test_work_goes_out_and_comes_back_in_parts(): void
    {
        [$job, $work, $a, $b] = $this->two();
        $this->assertSame([1, 'out', 'লেমিনেশন, ম্যাট', 'ডাই কাটিং'], [$work->no, $work->state, $a->what, $b->what]);
        $this->assertSame([150000, 160000], [$a->sum(), $b->sum()]);
        $this->assertTrue(Suppliers::hasRole($work->party));
        $this->assertSame(['cost' => 0, 'out' => 1], Outside::figures($job));
        $this->assertTrue($work->isLate());
        $this->assertSame(1, OutsideList::late($this->press));

        $form = ['form_key' => $this->key(), 'day' => '2026-12-22', 'rows' => [(string) $a->getKey() => ['good' => 600, 'spoilt' => 20], (string) $b->getKey() => ['good' => 0]]];
        Outside::back($work, $form, $this->pressUserId);
        Outside::back($work, $form, $this->pressUserId);
        $row = PressOutsideRow::query()->with('backs')->findOrFail($a->getKey());
        $this->assertSame([600, 20, 380, 90000], [$row->good(), $row->spoilt(), $row->open(), $row->sum()]);
        $this->refused('more_than_sent', fn () => $this->came($work, [(string) $a->getKey() => ['good' => 381]]));
        $this->refused('nothing_back', fn () => $this->came($work, []));
        $this->refused('back_before', fn () => $this->came($work, [(string) $a->getKey() => ['good' => 1]], ['day' => '2026-12-19']));
        $this->refused('day_ahead', fn () => $this->came($work, [(string) $a->getKey() => ['good' => 1]], ['day' => '2026-12-24']));

        $this->came($work, [(string) $a->getKey() => ['good' => 380], (string) $b->getKey() => ['good' => 2000]]);
        $this->assertSame('back', $work->refresh()->state);
        $this->assertSame(0, Outside::figures($job)['out']);
        Outside::undoBack($work, $form['form_key'], $this->pressUserId);
        $this->assertSame('out', $work->refresh()->state);
        $this->refused('gone', fn () => Outside::undoBack($work, $form['form_key'], $this->pressUserId));

        // The rest does not come.
        Outside::close($work, 'কাগজ পাওয়া যাচ্ছে না', $this->pressUserId);
        $this->assertSame('closed', $work->refresh()->state);
        $this->refused('state', fn () => Outside::close($work, 'আবার', $this->pressUserId));
        $this->refused('came_back', fn () => Outside::cancel($work, 'ভুল লেখা', $this->pressUserId));
    }

    public function test_what_is_refused_when_giving_and_who_the_supplier_is(): void
    {
        $this->refused('no_rows', fn () => $this->give([['basis' => 'each']]));
        $this->refused('kind', fn () => $this->give([['sent' => 5]]));
        $this->refused('sent', fn () => $this->give([['what' => 'প্লেট']]));
        $this->refused('price', fn () => $this->give([['what' => 'প্লেট', 'sent' => 4, 'price_paisa' => 500]]));
        $this->refused('job', fn () => $this->give([['what' => 'প্লেট', 'sent' => 4, 'job_id' => $this->key()]]));
        $this->refused('due_before', fn () => $this->give([['what' => 'প্লেট', 'sent' => 4]], ['due_on' => '2026-12-19']));
        $this->refused('supplier', fn () => $this->give([['what' => 'প্লেট', 'sent' => 4]], ['supplier_name' => '']));
        $this->refused('mobile_other', fn () => $this->give([['what' => 'প্লেট', 'sent' => 4]], ['supplier_mobile' => '+8801711000461']));
        $off = $this->plainJob();
        Jobs::move($off, PressJob::CANCELLED, 'গ্রাহক চান না');
        $this->refused('job', fn () => $this->give([['what' => 'প্লেট', 'sent' => 4, 'job_id' => (string) $off->getKey()]]));
        $this->assertSame([0, 1], [PressOutsideWork::query()->count(), Party::query()->count()]);

        // The same name is the same supplier; the same form is one paper.
        $form = ['form_key' => $this->key()];
        $one = $this->give([['what' => 'প্লেট', 'sent' => 4]], $form);
        $this->assertTrue($this->give([['what' => 'প্লেট', 'sent' => 4]], $form)->is($one));
        $two = $this->give([['what' => 'প্লেট', 'sent' => 4]]);
        $this->assertSame([2, $one->party_id], [$two->no, $two->party_id]);
        Outside::cancel($two, 'ভুল লেখা', $this->pressUserId);
        $this->refused('state', fn () => $this->came($two, [(string) $two->rows()->value('id') => ['good' => 1]]));
        $this->refused('state', fn () => Outside::agree($two->rows()->first(), 'each', 100));
    }

    public function test_a_bill_goes_on_the_jobs_and_to_the_supplier(): void
    {
        [$job, $work, $a, $b] = $this->two();
        $this->came($work, [(string) $a->getKey() => ['good' => 1000], (string) $b->getKey() => ['good' => 2000]]);
        $form = $this->bill([(string) $a->getKey() => 150000, (string) $b->getKey() => 160000], ['paid_paisa' => 100000, 'account_id' => $this->pressCash]);
        $bill = OutsideBills::write($this->press, $work->party, $form, $this->pressUserId);
        $this->assertTrue(OutsideBills::write($this->press, $work->party, $form, $this->pressUserId)->is($bill));

        $this->assertSame([310000, 150000, -210000, -100000], [$this->books('5965'), $this->books('5965', (string) $job->operation_id), $this->books('2010', null, (string) $work->party_id), $this->books('1010')]);
        $this->assertSame(210000, Suppliers::owed($this->press, (string) $work->party_id));
        $this->assertSame(['press_outside', 'WO', null], [$bill->voucher->voucher_type, substr($bill->voucher->number, 0, 2), $bill->voucher->operation_id]);
        $this->assertSame(150000, Outside::figures($job)['cost']);
        $this->assertSame([150000, 350000], [JobCost::of($this->press, [$job])[(string) $job->getKey()]['outside'], JobCost::of($this->press, [$job])[(string) $job->getKey()]['left']]);
        $this->assertCount(0, OutsideBills::open($this->press, (string) $work->party_id));

        // Billed once; then nothing of it changes until the bill is taken back.
        $this->refused('billed', fn () => OutsideBills::write($this->press, $work->party, $this->bill([(string) $a->getKey() => 1], ['bill_no' => null]), $this->pressUserId));
        $this->refused('billed', fn () => Outside::agree($a, 'each', 200));
        $this->refused('billed', fn () => Outside::cancel($work, 'ভুল লেখা', $this->pressUserId));
        $this->refused('billed', fn () => Outside::undoBack($work, (string) $work->backs()->value('form_key'), $this->pressUserId));

        try {
            DB::transaction(fn () => DB::table('press_outside_bill_rows')->insert(['id' => $this->key(), 'business_id' => $this->press->getKey(), 'bill_id' => $bill->getKey(), 'row_id' => $a->getKey(), 'amount_paisa' => 1, 'live' => true]));
            $this->fail('Billed twice.');
        } catch (UniqueConstraintViolationException) {
            $this->addToAssertionCount(1);
        }

        OutsideBills::undo($bill, 'ভুল টাকা লেখা', $this->pressUserId);
        $this->assertSame([0, 0, 0], [$this->books('5965'), $this->books('2010'), $this->books('1010')]);
        $this->assertCount(2, OutsideBills::open($this->press, (string) $work->party_id));
        $this->refused('bill_undone', fn () => OutsideBills::undo($bill, 'ভুল টাকা লেখা', $this->pressUserId));

        // Written anew with the same number of the supplier, one job alone: the voucher names it. Then taken back on the general page.
        $new = OutsideBills::write($this->press, $work->party, $this->bill([(string) $a->getKey() => 140000]), $this->pressUserId);
        $this->assertSame((string) $job->operation_id, (string) $new->voucher->operation_id);
        $this->assertSame([-140000, 140000], [$this->books('2010', null, (string) $work->party_id), $this->books('5965', (string) $job->operation_id)]);
        $this->assertSame(0, $this->books('2010', (string) $job->operation_id));
        $this->refused('bill_no_used', fn () => OutsideBills::write($this->press, $work->party, $this->bill([(string) $b->getKey() => 100]), $this->pressUserId));
        Vouchers::reverse($new->voucher, 'ভুল ভাউচার লেখা', $this->pressUserId);
        $this->assertSame(PressOutsideBill::UNDONE, $new->refresh()->state);
        $this->assertCount(2, OutsideBills::open($this->press, (string) $work->party_id));
    }

    public function test_what_a_bill_refuses(): void
    {
        [, $work, $a] = $this->two();
        $id = (string) $a->getKey();
        $write = fn (array $rows, array $more = [], ?Party $party = null) => fn () => OutsideBills::write($this->press, $party ?? $work->party, $this->bill($rows, $more), $this->pressUserId);
        $this->refused('no_sum', $write([$id => 0]));
        $this->refused('paid_more', $write([$id => 100], ['paid_paisa' => 101, 'account_id' => $this->pressCash]));
        $this->refused('account', $write([$id => 100], ['paid_paisa' => 50]));
        $this->refused('row_gone', $write([$id => 100], [], $this->school));
        $this->refused('row_gone', $write([$this->key() => 100]));
        $this->refused('day_ahead', $write([$id => 100], ['day' => '2026-12-24']));
        $this->assertSame([0, 0], [PressOutsideBill::query()->count(), $this->books('5965')]);
    }

    public function test_a_supplier_is_paid_on_the_page_that_is_there(): void
    {
        [, $work, $a] = $this->two();
        OutsideBills::write($this->press, $work->party, $this->bill([(string) $a->getKey() => 150000]), $this->pressUserId);
        $this->get(route('panel.press_outside.suppliers'))->assertOk()->assertSee('৳১,৫০০.০০')->assertSee(route('panel.supplier_payments.create', ['party' => $work->party_id]), false);
        $this->get(route('panel.supplier_payments.create', ['party' => $work->party_id]))->assertOk()->assertSee('রহমান ল্যামিনেশন');
        Vouchers::create($this->press, 'supplier_payment', ['voucher_date' => '2026-12-23', 'party_id' => (string) $work->party_id], [['line_kind' => 'account', 'account_id' => (string) Suppliers::accountId($this->press, '2010'), 'amount_paisa' => 50000], ['line_kind' => 'payment', 'account_id' => $this->pressCash, 'amount_paisa' => 50000]], $this->pressUserId);
        $this->get(route('panel.press_outside.suppliers'))->assertOk()->assertSee('৳১,০০০.০০');
    }

    public function test_deleting_the_account_takes_the_words(): void
    {
        [, $work] = $this->two();
        $work->forceFill(['note' => 'গোপন কথা'])->save();
        Outside::forget($this->pressUserId);
        $this->assertNull($work->refresh()->note);
    }
}
