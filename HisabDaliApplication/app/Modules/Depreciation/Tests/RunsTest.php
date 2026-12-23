<?php

namespace App\Modules\Depreciation\Tests;

use App\Models\Voucher;
use App\Modules\Depreciation\Models\DepreciationLine;
use App\Modules\Depreciation\Models\DepreciationRun;
use App\Modules\Depreciation\Support\Books;
use App\Modules\Depreciation\Support\DepreciationException;
use App\Modules\Depreciation\Support\PeriodNews;
use App\Modules\Depreciation\Support\Plan;
use App\Modules\Depreciation\Support\Runs;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\YearClose\Support\YearChecks;
use App\Modules\YearClose\Support\YearCloses;
use App\Modules\YearClose\Support\Years;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M33.05 Depreciation of a period: once, whole, the oldest first, taken back whole, never in closed books. Added by hand (batch 25). */
class RunsTest extends TestCase
{
    use DepreciationSetup;
    use RefreshDatabase;

    private const REASON = 'ভুল হার ধরা হয়েছিল';

    private function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$reason);
        } catch (DepreciationException $e) {
            $this->assertSame($reason, $e->reason);
        } catch (VoucherException $e) {
            $this->assertSame($reason, $e->codeKey);
            $this->assertStringNotContainsString('depreciation.errors', $e->getMessage());
        }
    }

    public function test_a_year_in_one_voucher_with_a_line_for_each_asset(): void
    {
        $tiller = $this->book();
        $pump = $this->book(['cost_paisa' => 3333333, 'method' => 'reducing', 'rate_bp' => 1000, 'used_from' => '2027-01-16', 'bought_on' => '2027-01-10'], $this->asset('সেচ পাম্প'));
        $this->book(['method' => 'none', 'rate_bp' => null], $this->asset('জমি', 'land', ['area_value' => 5, 'area_unit' => 'decimal']));
        $run = $this->postNext();

        // 33,333.33 × 10% × 165 of 360 days.
        $this->assertSame([1200000, 152778], [$this->net('5970', $tiller->asset), $this->net('5970', $pump->asset)]);
        $this->assertSame([-1200000, -152778], [$this->net('1490', $tiller->asset), $this->net('1490', $pump->asset)]);
        $this->assertSame([1352778, '2027-06-30', 'depreciation', 1352778, 0], [$run->total_paisa, $run->voucher->voucher_date->toDateString(), $run->voucher->voucher_type, $run->voucher->total_paisa, $run->voucher->duePaisa()]);
        $this->assertMatchesRegularExpression('/^DE-/', $run->voucher->number);
        $this->assertSame(['2027-01-16', '2027-06-30'], [$run->lines()->where('asset_id', $pump->asset_id)->sole()->from_on->toDateString(), $run->lines()->where('asset_id', $pump->asset_id)->sole()->to_on->toDateString()]);
        $this->assertSame([], Runs::waiting($this->business)['periods']);
        $this->assertSame(1352778, $this->assertBooksAgree()['year']);
    }

    public function test_the_same_period_twice_a_form_twice_and_a_list_that_changed(): void
    {
        $this->book();
        $key = (string) Str::uuid();
        $first = Runs::post($this->business, '2027-06-30', 1200000, $key, null);
        $this->assertTrue($first->is(Runs::post($this->business, '2027-06-30', 1200000, $key, null)));
        $this->refused('nothing_waits', fn () => Runs::post($this->business, '2027-06-30', 1200000, (string) Str::uuid(), null));
        $this->assertSame(1200000, $this->net('5970'));

        // One that comes later has the period of its own; the first one is not in it again.
        $this->book([], $this->asset('সেচ পাম্প'));
        $this->refused('changed_since', fn () => Runs::post($this->business, '2027-06-30', 2400000, (string) Str::uuid(), null));
        $second = $this->postNext();
        $this->assertSame([1, 2400000], [$second->lines()->count(), $this->net('5970')]);

        // The database would not take a second one either.
        $this->expectException(UniqueConstraintViolationException::class);
        $line = DepreciationLine::query()->firstOrFail()->replicate();
        DB::transaction(fn () => $line->save());
    }

    public function test_the_oldest_first_month_by_month_to_the_last_paisa(): void
    {
        $this->begin(more: ['period' => 'month']);
        $book = $this->book(['cost_paisa' => 1000000, 'rate_bp' => null, 'life_months' => 7, 'residual_paisa' => 1]);
        $waiting = Runs::waiting($this->business->fresh())['periods'];
        $this->assertSame([7, 999999], [count($waiting), array_sum(array_column($waiting, 'total'))]);
        $this->refused('older_first', fn () => $this->postNext('2026-08-31'));

        while (Runs::waiting($this->business->fresh())['periods'] !== []) {
            $this->postNext();
        }

        $this->assertSame([999999, -999999, 7], [$this->net('5970'), $this->net('1490', $book->asset), DepreciationRun::query()->count()]);
        $this->assertSame([], Runs::waiting($this->business->fresh())['periods']);
        $this->assertBooksAgree();
    }

    public function test_from_months_to_years_no_day_is_lost_or_twice(): void
    {
        $this->begin(more: ['period' => 'month']);
        $this->book();
        $this->postNext();
        $this->postNext();
        $this->assertSame(200000, $this->net('5970'));
        $this->begin(more: ['period' => 'year']);
        $run = $this->postNext();
        $this->assertSame([1000000, '2026-09-01', '2027-06-30', 1200000], [$run->total_paisa, $run->lines()->sole()->from_on->toDateString(), $run->ends_on->toDateString(), $this->net('5970')]);
    }

    public function test_taken_back_whole_and_the_newest_first(): void
    {
        $this->begin('2025-07-01');
        $asset = $this->book(['bought_on' => '2025-07-01', 'used_from' => '2025-07-01'])->asset;
        $old = $this->postNext();
        $new = $this->postNext();
        $this->assertSame([-2400000], $this->nets('1490'));
        $this->refused('newer_first', fn () => Runs::undo($old, self::REASON, null));
        // From the general page of vouchers it is the same.
        Vouchers::reverse($new->voucher, self::REASON);
        Runs::undo($old->fresh(), self::REASON, null);
        $this->assertSame([0, 0, 12000000], [$this->net('5970'), $this->net('1490', $asset), $this->net('1400')]);
        $this->assertTrue($old->fresh()->isUndone() && $new->fresh()->isUndone());
        $this->assertCount(2, Runs::waiting($this->business)['periods']);
        $this->postNext();
        $this->assertSame(-1200000, $this->net('1490', $asset));
        $this->assertBooksAgree();
    }

    public function test_closed_periods_are_refused_and_said(): void
    {
        $this->begin('2025-07-01');
        $book = $this->book(['bought_on' => '2025-07-01', 'used_from' => '2025-07-01']);
        $run = $this->postNext();
        $this->lockUpTo('2026-06-30');
        $this->refused('locked', fn () => Runs::undo($run, self::REASON, null));

        // Never posted, and the books are closed over it.
        $this->lockUpTo('2027-06-30');
        $waiting = Runs::waiting($this->business);
        $this->assertSame([[], 1, '2027-06-30'], [$waiting['periods'], count($waiting['closed']), $waiting['closed'][0]['ends_on']]);
        $this->get(route('panel.depreciation.runs.index'))->assertOk()->assertSee($book->asset->name)->assertSee('হিসাব বন্ধ');

        // The way out: another rule from the first open day, with what was not posted in one sum.
        $term = Books::change($this->business, $book, ['method' => 'straight', 'rate_bp' => 1000, 'residual_paisa' => 0], (string) $this->user->id);
        $this->assertSame(['2027-07-01', 2400000, 1200000], [$term->effective_on->toDateString(), $term->opening_paisa, $term->voucher->total_paisa]);
        $this->assertSame([-2400000, -10800000, 1200000], $this->nets('1490', '3030', '5970'));
        $this->assertSame([[], []], [Runs::waiting($this->business)['periods'], Runs::waiting($this->business)['closed']]);
        $this->assertBooksAgree();
        Books::dropTerm($this->business, $book, self::REASON, null);
        $this->assertSame([-1200000, 1], [$this->net('1490'), $book->fresh()->term()->version]);
    }

    public function test_another_rule_goes_on_from_the_last_posted_day(): void
    {
        $book = $this->book();
        $run = $this->postNext();
        $term = Books::change($this->business, $book, ['method' => 'straight', 'life_months' => 60, 'residual_paisa' => 800000, 'note' => 'বেশি চলে'], (string) $this->user->id);
        // 1,08,000 left, 8,000 stays, four of the five years to come: 25,000 a year.
        $this->assertSame(['2027-07-01', 1200000, 2], [$term->effective_on->toDateString(), $term->opening_paisa, $term->version]);
        $this->assertSame([2500000, 2500000, 2500000, 2500000], array_column(Plan::preview($this->business, $term)['rows'], 'planned'));
        $this->refused('rule_first', fn () => Runs::undo($run, self::REASON, null));
        $this->clockAt('2028-07-02 10:00');
        $this->postNext();
        $this->assertSame(-3700000, $this->net('1490', $book->asset));
        $this->refused('no_rule_before', fn () => Books::dropTerm($this->business, $book, self::REASON, null));
        $this->assertBooksAgree(to: '2028-07-02');
        $this->refused('residual_more', fn () => Books::change($this->business, $book, ['method' => 'straight', 'rate_bp' => 1000, 'residual_paisa' => 9000000], null));
    }

    public function test_a_cost_that_changed_stops_it_until_the_rule_is_set_again(): void
    {
        $book = $this->book();
        $this->entry('2027-01-05', [['account' => '1400', 'debit' => 6000000, 'asset_id' => (string) $book->asset_id], ['account' => '1010', 'credit' => 6000000]]);
        $waiting = Runs::waiting($this->business);
        $this->assertSame([[], 1], [$waiting['periods'], count($waiting['changed'])]);
        $this->get(route('panel.depreciation.index'))->assertOk()->assertSee('কেনার দাম বদলেছে');
        Books::change($this->business, $book, ['method' => 'straight', 'rate_bp' => 1000, 'residual_paisa' => 0], (string) $this->user->id);
        $this->assertSame(1800000, $this->postNext()->total_paisa);
        $this->assertBooksAgree();
    }

    public function test_the_page_that_closes_a_year_says_what_is_missing(): void
    {
        $book = $this->book();
        $this->spend($book->asset, 10000);
        $year = Years::find($this->business, '2026-07-01');
        $look = YearChecks::run($this->business, $year)['look'];
        $this->assertSame([1, ['২০২৬-২৭ অর্থবছর']], [$look['depreciation']['count'], $look['depreciation']['names']]);
        $this->get(route('panel.year_close.show', '2026-07-01'))->assertOk()->assertSee('অবচয় খাতায় লেখা হয়নি')->assertSee(route('panel.depreciation.runs.index'), false);
        $this->postNext();
        $this->assertArrayNotHasKey('depreciation', $look = YearChecks::run($this->business, $year)['look']);

        // The year closes with 5970 brought to zero; 1490 goes on, below zero, and the register still agrees.
        $close = YearCloses::close($this->business, '2026-07-01', array_keys($look), null, null, (string) $this->user->id);
        $this->assertSame([1210000, 0, -1200000, 12000000], [$close->expense_paisa, ...$this->nets('5970', '1490', '1400')]);
        $this->assertSame(1200000, $this->assertBooksAgree()['year']);
        $this->get(route('panel.year_close.opening', '2026-07-01'))->assertOk()->assertSee('জমা অবচয়')->assertSee('−৳১২,০০০.০০');
        $this->get(route('panel.trial_balance.index'))->assertOk()->assertSee('জমা অবচয়')->assertSee('৳১২,০০০.০০');
        $this->get(route('panel.accounts.index'))->assertOk()->assertSee('−৳১২,০০০.০০');
        $this->refused('locked', fn () => Runs::undo(DepreciationRun::query()->sole(), self::REASON, null));
    }

    public function test_a_notice_once_when_a_period_is_over_and_nothing_is_posted_by_it(): void
    {
        $this->book();
        $count = fn () => DB::table('notifications')->where('type', 'asset.depreciation')->where('channel', 'in_app')->count();
        $this->assertSame([1, 1], [PeriodNews::run(), $count()]);
        PeriodNews::run();
        $this->assertSame([1, 0], [$count(), $this->net('5970')]);
        $this->assertStringContainsString('৳১২,০০০.০০', (string) DB::table('notifications')->where('type', 'asset.depreciation')->value('body'));

        // Long after, or switched off, nobody is told.
        $this->clockAt('2028-07-25 10:00');
        $this->assertSame(0, PeriodNews::run());
        $this->clockAt('2028-07-02 10:00');
        $this->begin(more: ['remind' => 0]);
        $this->assertSame(0, PeriodNews::run());
    }

    public function test_other_vouchers_go_as_before(): void
    {
        $book = $this->book();
        $this->postNext();
        $repair = $this->spend($book->asset, 50000);
        $this->assertSame(Voucher::REVERSED, Vouchers::reverse($repair, self::REASON)->status);
        $this->expectException(PostingException::class);
        $this->lockUpTo('2027-07-10');
        $this->spend($book->asset, 100, '2027-07-01');
    }
}
