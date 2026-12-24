<?php

namespace App\Modules\CoopSavings\Tests;

use App\Modules\CoopMembers\Support\Leaving;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopSavings\Models\CoopSavingBack;
use App\Modules\CoopSavings\Models\CoopSavingRow;
use App\Modules\CoopSavings\Models\CoopSavingSheet;
use App\Modules\CoopSavings\Support\Collect;
use App\Modules\CoopSavings\Support\Fines;
use App\Modules\CoopSavings\Support\PayBacks;
use App\Modules\CoopSavings\Support\Rates;
use App\Modules\CoopSavings\Support\SavingReport;
use App\Modules\CoopSavings\Support\Savings;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuePlans;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M49.02 Savings taken, paid ahead, let off, fined, paid back and undone; the books hold what the members have. Added by hand (batch 30). */
class SavingsTest extends TestCase
{
    use RefreshDatabase;
    use SavingSetup;

    private function owed(int $n): int
    {
        return Savings::state($this->members[$n])['owed'] / 100;
    }

    /** @return array{paisa: int, until: ?string, times: int} */
    private function fine(int $n, string $day = '2026-12-23'): array
    {
        $id = (string) $this->members[$n]->getKey();

        return Fines::ask(Fines::rule($this->coop), Savings::states($this->coop, [$id], $day)[$id]['main'], $day);
    }

    public function test_a_sheet_makes_one_voucher_for_each_who_came(): void
    {
        $this->weekly();
        $this->assertSame(800, $this->owed(1));
        $sheet = $this->took([1 => 800, 2 => 300, 3 => 1000]);
        $this->assertSame([3, 3], [$sheet->rows()->count(), DB::table('vouchers')->where('voucher_type', 'coop_saving')->count()]);
        $this->assertSame([-2100_00, 12100_00, 0], [$this->coopBooks('2200'), $this->coopBooks('1010'), $this->coopBooks('4978')]);
        $this->assertSame([0, 500, 0, 800], [$this->owed(1), $this->owed(2), $this->owed(3), $this->owed(4)]);
        // The oldest first: the second member paid one week and half of the next.
        $this->assertSame([['2026-12-09', 10000], ['2026-12-16', 20000], ['2026-12-23', 20000]], array_map(fn ($u) => [$u['day'], $u['left']], Savings::state($this->members[2])['unpaid']));
        // More than was asked for is paid ahead.
        $this->assertSame(['2026-12-30', 200_00, 0], [Savings::state($this->members[3])['paid_until'], Savings::state($this->members[3])['ahead'], Savings::ask(Savings::states($this->coop, null, '2026-12-23')[(string) $this->members[3]->getKey()]['main'], '2026-12-23')]);
        $this->assertSame([1000_00, 0], [Savings::balance($this->members[3]), Savings::balance($this->members[4])]);
        $this->assertSame(Savings::total($this->coop), array_sum(Savings::balances($this->coop)));
        // Nothing owed is written down, and no sum stands in the change log.
        $this->assertSame(0, DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('a.code', '1100')->count());
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'like', 'community.association%')->whereRaw("(coalesce(summary, '') || coalesce(meta::text, '')) ~ '(80000|100000|৮০০|১,০০০)'")->count());
    }

    /** Batch 31: an agreement for next month, ended before it began, is in nobody's way. */
    public function test_an_agreement_ended_before_it_began_holds_nobody(): void
    {
        $member = $this->members[1];
        $from = fn (string $day, string $freq = 'monthly') => Rates::one($this->coop, $member, 'main', ['sum' => 500_00, 'freq' => $freq, 'from' => $day], $this->coopUserId);
        $from('2027-01-20');
        Rates::stop($this->coop, $member, 'main', '2026-12-23');
        $this->assertNull(Savings::state($member)['next']);
        $this->assertTrue(Rates::without($this->coop, '2026-12-23')->contains(fn (Party $p) => $p->is($member)));
        $this->assertArrayNotHasKey('plan', Leaving::open($member));
        // Written anew from an earlier day, in another rhythm: it runs.
        $from('2026-12-24', 'weekly');
        $this->assertSame(['day' => '2026-12-24', 'left' => 500_00], Savings::state($member)['next']);
        $this->assertArrayHasKey('plan', Leaving::open($member));
    }

    public function test_a_form_sent_twice_and_the_cash_that_was_counted(): void
    {
        $this->weekly();
        $key = (string) Str::uuid();
        $first = $this->took([1 => 200], more: ['key' => $key]);
        $this->assertTrue($first->is($this->took([1 => 200], more: ['key' => $key])));
        $this->assertSame(200_00, Savings::balance($this->members[1]));
        $this->refused('counted_less', fn () => $this->took([2 => 200], more: ['counted' => 150_00]));
        $this->refused('counted_more', fn () => $this->took([2 => 200], more: ['counted' => 250_00]));
        $this->assertSame([1, 0], [CoopSavingSheet::query()->count(), Savings::balance($this->members[2])]);
        $this->assertSame(250_00, $this->took([2 => 200], more: ['counted' => 250_00, 'counted_yes' => true])->counted_paisa);
        $this->refused('nobody_came', fn () => $this->took([2 => 0]));
        Members::end($this->coop, $this->freeOf(4), '2026-12-23', null);
        $this->refused('not_now', fn () => $this->took([4 => 200, 3 => 200]));
        $this->assertSame(0, Savings::balance($this->members[3]));
    }

    private function freeOf(int $n): Party
    {
        Rates::stop($this->coop, $this->members[$n], 'main', '2026-12-23');

        return $this->members[$n];
    }

    public function test_the_fine_is_proposed_once_and_written_when_paid(): void
    {
        $this->weekly();
        $this->assertSame(0, $this->fine(1)['paisa']);
        $this->rules(['fine_kind' => 'day', 'fine_paisa' => 10_00, 'fine_after' => 3]);
        // Late by more than three days: the 2nd, 9th and 16th.
        $this->assertSame(['paisa' => 30_00, 'until' => '2026-12-16', 'times' => 3], $this->fine(1));
        $this->rules(['fine_most_paisa' => 25_00]);
        $this->assertSame(25_00, $this->fine(1)['paisa']);
        $this->took([1 => ['main' => 200, 'fine' => 25]]);
        $this->assertSame([-25_00, 200_00, 0], [$this->coopBooks('4978', $this->members[1]), Savings::balance($this->members[1]), $this->fine(1)['paisa']]);
        // Another week is late now: only that one is asked for.
        $this->coopClock('2026-12-30 11:00');
        $this->assertSame(['paisa' => 10_00, 'until' => '2026-12-23', 'times' => 1], $this->fine(1, '2026-12-30'));
        // Left out: settled too, with a reason when the society wants one.
        $this->rules(['fine_reason' => true]);
        $this->refused('fine_why', fn () => $this->took([2 => 800], '2026-12-30'));
        $row = $this->took([2 => ['main' => 200, 'why' => 'অসুস্থ ছিলেন']], '2026-12-30')->rows()->sole();
        $this->assertSame([25_00, 0, 'অসুস্থ ছিলেন'], [$row->fine_asked_paisa, $row->fine_paisa, $row->fine_why]);
        $this->assertSame(0, $this->fine(2, '2026-12-30')['paisa']);
        // Taken back: asked for again.
        Collect::undo($row, 'ভুল মানুষের নামে', $this->coopUserId);
        $this->assertSame(25_00, $this->fine(2, '2026-12-30')['paisa']);
        // Only the fine.
        $this->took([3 => ['main' => 0, 'fine' => 25]], '2026-12-30');
        $this->assertSame([0, -25_00], [Savings::balance($this->members[3]), $this->coopBooks('4978', $this->members[3])]);
        $this->assertSame([25_00], Savings::fines($this->members[3], '2026-12-01', '2026-12-31')->pluck('in')->all());
    }

    public function test_a_fine_for_a_month_comes_once_a_month(): void
    {
        $this->rules(['fine_kind' => 'month', 'fine_paisa' => 50_00, 'fine_after' => 0]);
        $this->weekly(from: '2026-11-18');
        $this->assertSame(100_00, $this->fine(1)['paisa']);
        $this->took([1 => ['main' => 200, 'fine' => 100]]);
        $this->coopClock('2026-12-31 11:00');
        $this->assertSame(0, $this->fine(1, '2026-12-31')['paisa']);
        $this->assertSame(50_00, $this->fine(1, '2027-01-07')['paisa']);
    }

    public function test_rates_change_end_and_are_let_off(): void
    {
        $this->weekly();
        // The same again changes nobody.
        $this->assertSame(0, Rates::many($this->coop, [(string) $this->members[1]->getKey()], 200_00, 'weekly', '2026-12-02', $this->coopUserId));
        $this->assertSame(2, Rates::many($this->coop, [(string) $this->members[1]->getKey(), (string) $this->members[2]->getKey()], 300_00, 'weekly', '2026-12-16', $this->coopUserId));
        $this->assertSame([1000, 800], [$this->owed(1), $this->owed(3)]);
        // A holiday for all, then one week of one member, and back.
        $this->assertSame(5, Rates::letOffAll($this->coop, '2026-12-14', '2026-12-18', 'ঈদের ছুটি'));
        $this->assertSame([700, 600], [$this->owed(1), $this->owed(3)]);
        Rates::letOff($this->coop, $this->members[3], 'main', '2026-12-02', 'অসুস্থ');
        $this->assertSame(400, $this->owed(3));
        $this->refused('no_day', fn () => Rates::letOff($this->coop, $this->members[3], 'main', '2026-12-03', 'x'));
        $this->refused('no_days', fn () => Rates::letOffAll($this->coop, '2026-12-14', '2026-12-18', 'ঈদ'));
        $this->assertSame(5, Rates::letOffAll($this->coop, '2026-12-14', '2026-12-18', null));
        Rates::letOff($this->coop, $this->members[3], 'main', '2026-12-02', null);
        $this->assertSame([1000, 800], [$this->owed(1), $this->owed(3)]);
        Rates::stop($this->coop, $this->members[3], 'main', '2026-12-10');
        $this->assertSame([400, null], [$this->owed(3), DuePlans::now(DuePlans::of($this->coop, DuePlans::SAVING, [(string) $this->members[3]->getKey()]), '2026-12-23')]);
        $this->assertSame(['নুরুল ইসলাম' => false, 'জসিম উদ্দিন' => true], Members::active($this->coop)->whereIn('id', [$this->members[5]->id, $this->members[3]->id])->sortByDesc('member_number')->mapWithKeys(fn ($p) => [$p->name => Rates::without($this->coop, '2026-12-23')->contains($p)])->all());
        // Owed from before HisabDali.
        Rates::one($this->coop, $this->members[3], 'main', ['sum' => 500_00, 'freq' => 'monthly', 'from' => '2026-12-20', 'opening' => 150_00], $this->coopUserId);
        $this->assertSame(400 + 150 + 500, $this->owed(3));
    }

    public function test_a_second_kind_of_saving_stands_on_its_own(): void
    {
        $this->weekly();
        $this->refused('series_name', fn () => Rates::one($this->coop, $this->members[1], 'second', ['sum' => 100_00, 'freq' => 'monthly', 'from' => '2026-12-01'], $this->coopUserId));
        Rates::one($this->coop, $this->members[1], 'second', ['sum' => 100_00, 'freq' => 'monthly', 'from' => '2026-12-01', 'name' => 'ঈদের সঞ্চয়'], $this->coopUserId);
        $sheet = $this->took([1 => ['main' => 800, 'second' => 100]]);
        $this->assertSame([1, 2], [DB::table('vouchers')->where('voucher_type', 'coop_saving')->count(), $sheet->rows()->count()]);
        $this->assertSame([['main' => 800_00, 'second' => 100_00], 900_00], [Savings::bySeries($this->members[1]), Savings::balance($this->members[1])]);
        $this->assertStringContainsString('ঈদের সঞ্চয়', Savings::lines($this->members[1], '2026-12-01', '2026-12-31')->pluck('words')->implode('|'));
        $this->refused('more_than_there', fn () => $this->gaveBack(1, 101, ['series' => 'second']));
        $this->gaveBack(1, 100, ['series' => 'second']);
        $this->assertSame(['main' => 800_00, 'second' => 0], Savings::bySeries($this->members[1]));
        // Paying back opens no week again.
        $this->assertSame(0, $this->owed(1));
    }

    public function test_savings_from_before_and_savings_without_a_rate(): void
    {
        $id = fn (int $n) => (string) $this->members[$n]->getKey();
        Collect::old($this->coop, [$id(1) => ['main' => 5000_00], $id(2) => ['main' => 300_00]], ['day' => '2026-11-30', 'key' => (string) Str::uuid()], $this->coopUserId);
        $this->assertSame([-5300_00, 5300_00, 10000_00], [$this->coopBooks('2200'), $this->coopBooks('3030'), $this->coopBooks('1010')]);
        $this->refused('old_there', fn () => Collect::old($this->coop, [$id(1) => ['main' => 1_00]], ['day' => '2026-11-30', 'key' => (string) Str::uuid()], $this->coopUserId));
        // Saved before anything was agreed: kept, but laid over no week of a rate that comes later.
        $this->took([3 => 500], '2026-12-01');
        $this->weekly();
        $this->assertSame([800, 800, 500_00], [$this->owed(1), $this->owed(3), Savings::balance($this->members[3])]);
        $line = Savings::lines($this->members[1], '2026-01-01', '2026-12-31')->sole();
        $this->assertSame(['2026-11-30', 'আগের সঞ্চয়', 5000_00, 0], [$line->day, $line->words, $line->in, $line->out]);
    }

    public function test_paying_back_asks_for_a_yes_and_never_gives_more(): void
    {
        $this->weekly();
        $this->took([1 => 800]);
        $this->refused('more_than_there', fn () => $this->gaveBack(1, 801));
        $this->refused('empties', fn () => $this->gaveBack(1, 800));
        $key = (string) Str::uuid();
        $back = $this->gaveBack(1, 300, ['key' => $key]);
        $this->assertTrue($back->is($this->gaveBack(1, 300, ['key' => $key])));
        $this->assertSame([500_00, 10500_00], [Savings::balance($this->members[1]), $this->coopBooks('1010')]);
        // What was partly paid back cannot be undone before that payment.
        $row = CoopSavingRow::query()->where('way', 'in')->sole();
        $this->refused('coop_saving_spent', fn () => Vouchers::reverse($row->voucher, 'ভুল হয়েছিল', $this->coopUserId));
        Vouchers::reverse($back->voucher, 'ভুল হয়েছিল', $this->coopUserId);
        $this->assertSame([800_00, false], [Savings::balance($this->members[1]), $back->refresh()->load('voucher')->stands()]);
        Collect::undoAll($row->sheet, 'ভুল হয়েছিল', $this->coopUserId);
        $this->assertSame([0, 800, 10000_00], [Savings::balance($this->members[1]), $this->owed(1), $this->coopBooks('1010')]);
        $this->refused('undone', fn () => Collect::undoAll($row->sheet, 'ভুল হয়েছিল', $this->coopUserId));
        // Taken back on the same day of the books: not in the passbook.
        $this->assertCount(0, Savings::lines($this->members[1], '2026-01-01', '2026-12-31'));
        $this->took([1 => 100]);
        $this->gaveBack(1, 100, ['yes' => true]);
        $this->assertSame(0, Savings::balance($this->members[1]));
    }

    public function test_nothing_is_paid_back_on_a_day_before_it_was_there(): void
    {
        $this->took([1 => 500], '2026-12-16');
        $this->took([1 => 300]);
        $this->refused('not_yet_there', fn () => $this->gaveBack(1, 100, ['day' => '2026-12-15']));
        $this->refused('not_yet_there', fn () => $this->gaveBack(1, 600, ['day' => '2026-12-16']));
        $this->gaveBack(1, 500, ['day' => '2026-12-16']);
        $this->assertSame([300_00, 0], [Savings::balance($this->members[1]), Savings::balances($this->coop, null, '2026-12-16')[(string) $this->members[1]->getKey()] ?? 0]);
    }

    public function test_a_second_person_says_yes_above_a_sum(): void
    {
        $this->weekly();
        $this->took([1 => 800, 2 => 800]);
        $this->rules(['back_approve_paisa' => 200_00]);
        $this->assertSame(CoopSavingBack::PAID, $this->gaveBack(2, 200)->state);
        $back = $this->gaveBack(1, 300);
        $this->assertSame([CoopSavingBack::WAITING, 800_00], [$back->state, Savings::balance($this->members[1])]);
        $this->refused('waiting_there', fn () => $this->gaveBack(1, 400));
        $this->refused('same_person', fn () => PayBacks::approve($back, $this->coopUserId));
        $other = (string) $this->signInStaff($this->coop, 'manager')->getKey();
        $this->coopClock('2026-12-24 10:00');
        $done = PayBacks::approve($back, $other);
        $this->assertSame([CoopSavingBack::PAID, '2026-12-24', 500_00], [$done->state, $done->day->toDateString(), Savings::balance($this->members[1])]);
        $this->refused('not_waiting', fn () => PayBacks::approve($back, $other));
        $this->assertSame(CoopSavingBack::REFUSED, PayBacks::refuse($this->gaveBack(1, 400), 'আগে মিটিং', $other)->state);
        $this->assertSame(CoopSavingBack::DROPPED, PayBacks::refuse($this->gaveBack(1, 400), null, $this->coopUserId)->state);
        // Less there when the yes comes.
        $late = $this->gaveBack(1, 400);
        $this->rules(['back_approve_paisa' => null]);
        $this->gaveBack(1, 200);
        $this->refused('more_than_there', fn () => PayBacks::approve($late, $other));
    }

    public function test_the_report_equals_the_books(): void
    {
        $this->weekly();
        Collect::old($this->coop, [(string) $this->members[1]->getKey() => ['main' => 5000_00]], ['day' => '2026-11-30', 'key' => (string) Str::uuid()], $this->coopUserId);
        $this->took([1 => ['main' => 200, 'fine' => 10], 2 => 400], '2026-12-09');
        $this->gaveBack(2, 150);
        Collect::undoAll($this->took([3 => 700]), 'ভুল হয়েছিল', $this->coopUserId);

        foreach (SavingReport::BY as $by) {
            $rows = collect(SavingReport::rows($this->coop, '2026-11-01', '2026-12-31', $by));
            $this->assertSame([600_00, 5000_00, 150_00, 10_00, Savings::total($this->coop)], [$rows->sum('in'), $rows->sum('old'), $rows->sum('out'), $rows->sum('fine'), $rows->sum('net')], $by);
            $by === 'month' || $this->assertSame(Savings::total($this->coop), $rows->sum('balance'));
        }

        $this->assertSame([-5450_00, -10_00], [$this->coopBooks('2200'), $this->coopBooks('4978')]);
        $this->assertSame(['নভেম্বর ২০২৬', 'ডিসেম্বর ২০২৬'], array_map(fn ($r) => Display::digits($r['label']), SavingReport::rows($this->coop, '2026-11-01', '2026-12-31', 'month')));
        $this->assertSame([3, 4, 5, 1, 2], SheetList::dues($this->coop, '2026-12-23')->pluck('number')->all());
    }
}
