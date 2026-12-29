<?php

namespace App\Modules\CoachingCosts\Tests;

use App\Models\Voucher;
use App\Modules\CoachingCosts\Support\BatchProfit;
use App\Modules\CoachingCosts\Support\CoachingMonthCard;
use App\Modules\CoachingCosts\Support\Costs;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduBatches\Tests\BatchSetup;
use App\Modules\EduDays\Support\Sessions;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M74.05 Rent and other costs of a coaching centre, and what each batch leaves over. The clock stands at Tuesday 12 January 2027. Added by hand (batch 44). */
class CoachingCostTest extends TestCase
{
    use BatchSetup;
    use RefreshDatabase;

    private function account(string $code): string
    {
        return (string) SystemAccounts::ensure($this->coaching, $code)->getKey();
    }

    private function books(string $code, ?EduBatch $batch = null): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->coaching->id)->where('a.code', $code)->when($batch, fn ($q) => $q->where('l.operation_id', $batch->operation_id))->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n');
    }

    /** @param array<string, mixed> $form */
    private function send(string $kind, string $amount, array $form = []): TestResponse
    {
        return $this->from(route('panel.coaching_costs.create', ['kind' => $kind]))->post(route('panel.coaching_costs.store'), $form + ['kind' => $kind, 'amount' => $amount, 'day' => '2027-01-11', 'pay' => 'now', 'account_id' => $this->account('1010'), 'batch' => '', 'words' => '', 'form_key' => (string) Str::uuid()]);
    }

    private function cost(string $kind, int $taka, ?EduBatch $batch = null, string $day = '2027-01-10'): Voucher
    {
        return Costs::write($this->coaching, ['kind' => $kind, 'paisa' => $taka * 100, 'day' => $day, 'pay' => 'now', 'account_id' => $this->account('1010'), 'batch' => $batch?->id, 'form_key' => (string) Str::uuid()], $this->eduUserId());
    }

    private function fee(EduBatch $batch, int $taka, string $day = '2027-01-09'): Voucher
    {
        $guardian = $this->guardian('Guardian '.$taka);

        return Vouchers::create($this->coaching, 'coaching_fee', ['voucher_date' => $day, 'party_id' => (string) $guardian->id], [
            ['line_kind' => 'account', 'account_id' => $this->account('1010'), 'side' => 'debit', 'amount_paisa' => $taka * 100],
            ['line_kind' => 'account', 'account_id' => $this->account('4995'), 'side' => 'credit', 'amount_paisa' => $taka * 100, 'operation_id' => (string) $batch->operation_id],
        ], $this->eduUserId());
    }

    /** Pay of a teacher as M74.04 writes it. @param list<array{0: ?EduBatch, 1: int}> $parts */
    private function pay(EduTeacher $teacher, array $parts, string $day = '2027-01-11'): Voucher
    {
        return Vouchers::create($this->coaching, 'coaching_pay', ['voucher_date' => $day, 'party_id' => (string) $teacher->party_id], [
            ...array_map(fn (array $p) => ['line_kind' => 'account', 'account_id' => $this->account('5140'), 'side' => 'debit', 'amount_paisa' => $p[1] * 100, 'operation_id' => $p[0] === null ? null : (string) $p[0]->operation_id], $parts),
            ['line_kind' => 'account', 'account_id' => $this->account('2020'), 'side' => 'credit', 'amount_paisa' => array_sum(array_column($parts, 1)) * 100],
        ], $this->eduUserId());
    }

    /** @param array<string, mixed> $f @return array<string, list<int>> name => taka of the columns */
    private function table(array $f, string ...$columns): array
    {
        return collect($f['rows'])->mapWithKeys(fn (array $r) => [$r['name'] => array_map(fn (string $c) => intdiv($r[$c], 100), $columns)])->all();
    }

    public function test_every_button_writes_an_ordinary_expense_once(): void
    {
        $a = $this->batch('ব্যাচ ক');
        $this->get(route('panel.coaching_costs.index'))->assertOk()->assertSee('এখানে এখনো কোনো খরচ লেখা হয়নি')->assertSee('kind=rent', false)->assertSee(route('panel.recurring_bills.index'));
        $this->get(route('panel.coaching_costs.create'))->assertOk()->assertSee('বিদ্যুৎ ও ইন্টারনেট');

        foreach (['rent' => '5100', 'power' => '5110', 'sheet' => '5947', 'promo' => '5190', 'repair' => '5160', 'office' => '5130'] as $kind => $code) {
            $this->get(route('panel.coaching_costs.create', ['kind' => $kind]))->assertOk()->assertSee('ব্যাচ ক');
            $form = ['form_key' => (string) Str::uuid(), 'batch' => $kind === 'sheet' ? (string) $a->id : ''];
            $this->send($kind, '১০০', $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.coaching_costs.index', ['month' => '2027-01']));
            $this->send($kind, '১০০', $form)->assertSessionHasNoErrors();
            $this->assertSame(10000, $this->books($code), $kind);
        }

        $this->assertSame([10000, 0], [$this->books('5947', $a), $this->books('5100', $a)]);
        $this->send('other', '40')->assertSessionHasErrors('heading_id');
        $this->send('other', '40', ['heading_id' => $this->account('5140')])->assertSessionHasErrors('heading_id');
        $this->send('other', '40', ['heading_id' => $this->account('5120')])->assertSessionHasNoErrors();
        $this->send('rent', '০')->assertSessionHasErrors('amount');
        $this->send('rent', '50', ['pay' => 'owed'])->assertSessionHasErrors('who');
        $this->send('rent', '50', ['batch' => (string) Str::uuid()])->assertSessionHasErrors('batch');
        $this->send('rent', '50', ['day' => '2027-01-13'])->assertSessionHasErrors('day');
        $this->send('rent', '50', ['pay' => 'owed', 'who' => 'বাড়ির মালিক করিম', 'account_id' => ''])->assertSessionHasNoErrors();
        $this->assertSame(-5000, $this->books('2010'));
        // A cost of the common form for a batch, and one of the month before.
        CategoryVouchers::record($this->coaching, 'expense', ['voucher_date' => '2027-01-05', 'operation_id' => (string) $a->operation_id, 'lines' => [['account_id' => $this->account('5150'), 'amount_paisa' => 700]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 700]]], $this->eduUserId());
        $this->cost('rent', 90, null, '2026-12-20');

        $sums = Costs::month($this->coaching, '2027-01');
        $this->assertSame([69700, 9000], [$sums['now'], $sums['before']]);
        $this->assertSame(['rent' => 15000, 'power' => 10700, 'sheet' => 10000, 'promo' => 10000, 'repair' => 10000, 'office' => 10000, 'other' => 4000], collect($sums['kinds'])->sortBy(fn ($r) => array_search($r['key'], array_keys(Costs::KINDS), true))->pluck('now', 'key')->all());
        $this->assertSame([['পুরো কোচিং', 59000], ['ব্যাচ ক', 10700]], array_map(fn (array $r) => [$r['name'], $r['now']], $sums['batches']));
        $this->get(route('panel.coaching_costs.index'))->assertOk()->assertSee('৳৬৯৭')->assertSee('বাকি ৳৫০');
        $this->get(route('panel.coaching_costs.index', ['batch' => $a->id, 'kind' => 'power']))->assertOk()->assertSee('৳৭.০০')->assertDontSee('বাড়ির মালিক করিম');
        $this->get(route('panel.coaching_costs.index', ['month' => '২০২৬-১২']))->assertOk()->assertSee('৳৯০');
        $this->get(route('panel.coaching_costs.index', ['export' => 'xlsx']))->assertOk();
        $this->get(route('panel.coaching_costs.index', ['export' => 'pdf', 'kind' => 'rent']))->assertOk()->assertSee('বাড়ির মালিক করিম')->assertSee('১৫০');
        $this->english(route('panel.coaching_costs.index', ['month' => '2026-12']));
        $a->group->forceFill(['name' => 'Batch A'])->save();
        DB::table('parties')->where('name', 'বাড়ির মালিক করিম')->update(['name' => 'Karim']);
        $this->english(route('panel.coaching_costs.create', ['kind' => 'rent']));
    }

    public function test_taking_back_and_the_button_stays_after_a_correction(): void
    {
        $a = $this->batch('ব্যাচ ক');
        $v = $this->cost('rent', 500, $a);
        $new = Vouchers::correct($v, 'the sum was wrong', ...[...CategoryVouchers::build('expense', ['voucher_date' => '2027-01-10', 'operation_id' => (string) $a->operation_id, 'lines' => [['account_id' => $this->account('5100'), 'amount_paisa' => 40000]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 40000]]]), $this->eduUserId()]);
        $this->assertSame('rent', $new->fresh()->metaValue('coaching_cost.kind'));
        $this->post(route('panel.coaching_costs.undo', $new), ['why' => ''])->assertSessionHasErrors('why');
        $this->post(route('panel.coaching_costs.undo', $new), ['why' => 'ভুল করে দুইবার লেখা'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->books('5100'));
        $other = CategoryVouchers::record($this->coaching, 'expense', ['voucher_date' => '2027-01-05', 'lines' => [['account_id' => $this->account('5150'), 'amount_paisa' => 700]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 700]]], $this->eduUserId());
        $this->post(route('panel.coaching_costs.undo', $other), ['why' => 'not one of this page'])->assertNotFound();

        // Somebody of the office takes back only his own of today; another centre finds nothing here.
        $mine = $this->cost('repair', 60);
        $this->asEduStaff('data_entry', only: ['education.coaching.cost.view', 'education.coaching.cost.record']);
        $this->post(route('panel.coaching_costs.undo', $mine), ['why' => 'this is the wrong one'])->assertSessionHasErrors('why');
        $this->send('repair', '30')->assertSessionHasNoErrors();
        $own = Voucher::query()->withoutGlobalScopes()->where('business_id', $this->coaching->id)->where('total_paisa', 3000)->sole();
        $this->post(route('panel.coaching_costs.undo', $own), ['why' => 'this is the wrong one'])->assertSessionHasNoErrors();
        $this->asEduStaff('manager', only: ['education.coaching.batch.view']);
        $this->get(route('panel.coaching_costs.index'))->assertForbidden();
        $this->send('repair', '30')->assertForbidden();
        $this->get(route('panel.coaching_profit.index'))->assertForbidden();
        $this->openHouse('school');
        $this->post(route('panel.coaching_costs.undo', $mine), ['why' => 'this one is not mine'])->assertNotFound();
    }

    /** Batch A 5,000 in, 1,200 for its teacher, 300 for sheets; batch B 2,000 in, 800; rent 1,000 and pay 100 of no batch. @return array{0: EduBatch, 1: EduBatch, 2: EduTeacher} */
    private function month(): array
    {
        [$a, $b] = [$this->batch('ব্যাচ ক'), $this->batch('ব্যাচ খ')];
        $teacher = $this->teacher('নমুনা স্যার');
        $this->lesson($a, ['sat', 'mon'], '17:00', '18:30', ['teacher' => (string) $teacher->party_id]);
        $this->lesson($b, ['sun'], '17:00', '18:00');
        $this->admit([$a->group, $b->group], 'নমুনা তানিয়া');
        $this->admit($a->group, 'নমুনা রাকিব');
        $this->fee($a, 5000);
        $this->fee($b, 2000);
        $this->fee($a, 700, '2026-12-30');
        $this->cost('sheet', 300, $a);
        $this->cost('rent', 1000);
        $this->pay($teacher, [[$a, 1200], [$b, 800], [null, 100]]);

        return [$a, $b, $teacher];
    }

    public function test_each_batch_and_the_whole_are_what_the_ledger_says(): void
    {
        [$a] = $this->month();
        Vouchers::reverse($this->fee($a, 999), 'it was given back', $this->eduUserId());
        $f = BatchProfit::figures($this->coaching, '2027-01-01', '2027-01-31');
        $this->assertSame(['ব্যাচ ক' => [5000, 1200, 300, 3500], 'ব্যাচ খ' => [2000, 800, 0, 1200]], $this->table($f, 'fees', 'pay', 'cost', 'left'));
        $this->assertSame([0, 100, 1000, -1100], array_map(fn (string $k) => intdiv($f['none'][$k], 100), ['fees', 'pay', 'cost', 'left']));

        foreach ([['2027-01-01', '2027-01-31'], ['2026-12-01', '2027-01-10'], ['2026-07-01', '2027-06-30']] as [$from, $to]) {
            foreach (BatchProfit::SHARE as $share) {
                $f = BatchProfit::figures($this->coaching, $from, $to, $share);
                $books = ProfitService::totals((string) $this->coaching->id, $from, $to);
                $this->assertSame([$books['income'], $books['expense'], $books['profit']], [$f['all']['fees'] + $f['all']['income'], $f['all']['pay'] + $f['all']['cost'], $f['all']['left']]);
                $this->assertSame($f['all']['left'], array_sum(array_column($f['rows'], 'left')) + $f['none']['left']);
                $share === 'no' || $this->assertSame([$f['common'], $f['all']['left'] - $f['none']['left'] - $f['common']], [array_sum(array_column($f['rows'], 'share')), array_sum(array_column($f['rows'], 'after'))]);
            }
        }
    }

    public function test_the_common_costs_shared_by_students_and_by_hours(): void
    {
        [$a] = $this->month();
        $vouchers = Voucher::query()->count();
        // Two students and one: two thirds and one third of 1,100.
        $f = BatchProfit::figures($this->coaching, '2027-01-01', '2027-01-12', 'students');
        $this->assertSame([[2, 73333, 276667], [1, 36667, 83333]], array_map(fn (array $r) => [$r['weight'], $r['share'], $r['after']], $f['rows']));
        // Until 12 January: 2, 4, 9, 11 (90 minutes each) and 3, 10 (60 each); the lesson of the 4th was not held, that of the 9th was an hour.
        $by = fn (string $day, string $state, array $more = []) => Sessions::write($this->coaching, 'coaching', $more + ['group' => (string) $a->group_id, 'day' => $day, 'from' => '17:00', 'state' => $state, 'form_key' => (string) Str::uuid(), 'late' => true], $this->eduUserId());
        $by('2027-01-04', 'missed', ['why' => 'holiday']);
        $by('2027-01-09', 'held', ['until' => '18:00']);
        $f = BatchProfit::figures($this->coaching, '2027-01-01', '2027-01-31', 'hours');
        $this->assertSame([240, 120], array_column($f['rows'], 'weight'));
        $this->assertSame([73333, 36667], array_column($f['rows'], 'share'));
        $this->assertSame($vouchers, Voucher::query()->count(), 'never written into the books');
        $this->get(route('panel.coaching_profit.index', ['share' => 'hours']))->assertOk()->assertSee('৬৬.৭% (৪ ঘণ্টা)')->assertSee('৳১,১০০')->assertSee('৭৩৩.৩৩');
        $this->get(route('panel.coaching_profit.index', ['share' => 'hours', 'period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-05']))->assertOk()->assertSee('ভাগ করা গেল না');
        $this->get(route('panel.coaching_profit.index', ['share' => ['x']]))->assertOk();
    }

    public function test_pages_files_the_card_and_who_may_not_see_the_pay(): void
    {
        $this->get(route('panel.coaching_profit.index'))->assertOk()->assertSee('এখনো কোনো ব্যাচ চলছে না');
        $this->month();
        $page = $this->get(route('panel.coaching_profit.index'))->assertOk()->assertSee('৩,৫০০')->assertSee('১,২০০')->assertSee('কোনো ব্যাচের নয়')->assertSee('ঘর বা দোকান ভাড়া');
        $this->assertStringContainsString('৩,৬০০', strip_tags((string) $page->getContent()));

        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get(route('panel.coaching_profit.index', ['export' => $format, 'share' => 'students']))->assertOk();
        }

        DB::table('edu_groups')->where('name', 'ব্যাচ ক')->update(['name' => 'Batch A']);
        DB::table('edu_groups')->where('name', 'ব্যাচ খ')->update(['name' => 'Batch B']);
        $this->english(route('panel.coaching_profit.index', ['share' => 'students']));
        app()->setLocale('bn');
        $this->withSession(['locale' => 'bn']);
        $card = fn () => array_column((new CoachingMonthCard)->card($this->coaching, auth()->user(), ReportPeriod::make('today'), true)['rows'], 'amount', 'label');
        $this->assertSame(['৳৭,০০০', '৳৩,৪০০', '৳৩,৬০০'], array_map(fn (string $s) => str_replace('.০০', '', $s), array_values($card())));

        $this->asEduStaff('manager', without: ['education.coaching.pay.view']);
        $page = $this->get(route('panel.coaching_profit.index', ['share' => 'students']))->assertOk()->assertSee('অনুমতি আপনার নেই')->assertDontSee('নমুনা স্যার');
        $text = strip_tags((string) $page->getContent());

        foreach (['৩,৫০০', '১,২০০', '৩,৬০০', '২,১০০', '৪,৬০০', '৮০০.০০', '১,১০০'] as $sum) {
            $this->assertStringNotContainsString($sum, $text, 'neither the pay nor what gives it away');
        }

        $file = (string) $this->get(route('panel.coaching_profit.index', ['export' => 'csv']))->assertOk()->getContent();
        $this->assertStringNotContainsString('3500', str_replace([',', '৩,৫০০'], ['', '3500'], $file));
        $this->assertSame(['৳৭,০০০', '৳১,৩০০'], array_map(fn (string $s) => str_replace('.০০', '', $s), array_values($card())));
    }
}
