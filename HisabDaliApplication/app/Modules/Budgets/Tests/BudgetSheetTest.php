<?php

namespace App\Modules\Budgets\Tests;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\JournalEntry;
use App\Modules\Budgets\Support\Alerts;
use App\Modules\Budgets\Support\BudgetException;
use App\Modules\Budgets\Support\Budgets;
use App\Modules\Budgets\Support\Headings;
use App\Modules\Budgets\Support\Sheet;
use App\Modules\Budgets\Support\Suggestions;
use App\Modules\CoreReports\Support\ExpenseReport;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Vouchers\Support\Vouchers;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M23.07 The figures of a budget come from the ledger, to the paisa. Added by hand (batch 23). */
class BudgetSheetTest extends TestCase
{
    use BudgetTestSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->open();
    }

    private function line(Sheet $sheet, string $code): array
    {
        return collect($sheet->lines)->firstWhere('code', $code);
    }

    public function test_used_left_and_percent_come_from_the_ledger_and_reversed_vouchers_count_nowhere(): void
    {
        $this->budget(['5130' => 10000, 'whole' => 30000]);
        $this->spend('5130', 8500, '2026-12-01');
        $wrong = $this->spend('5130', 700, '2026-12-05');
        $this->spend('5130', 999, '2026-11-30');
        $this->spend('5100', 12000, '2026-12-02');
        Vouchers::reverse($wrong, 'ভুল লেখা হয়েছিল');

        $sheet = Sheet::of($this->business, '2026-12');
        $food = $this->line($sheet, '5130');
        $this->assertSame([1000000, 850000, 150000, 85, 'first'], [$food['limit'], $food['used'], $food['left'], $food['percent'], $food['state']]);
        $this->assertSame(2050000, $sheet->whole['used']);
        $this->assertSame(68, $sheet->whole['percent']);
        $this->assertSame('ok', $sheet->whole['state']);
        $this->assertSame([['5100', 1200000]], array_map(fn ($o) => [$o['code'], $o['used']], $sheet->others));

        // The same total as the expense report of the month.
        $report = ExpenseReport::build((string) $this->business->getKey(), '2026-12-01', '2026-12-31', ['scope' => 'running', 'group_by' => 'account', 'account_ids' => [], 'operation_id' => null, 'asset_id' => null, 'party_id' => null]);
        $this->assertSame($report['total'], $sheet->spent);
        $this->budget(['5130' => 500], '2026-11');
        $this->assertSame(99900, $this->line(Sheet::of($this->business, '2026-11'), '5130')['used']);
    }

    public function test_an_expense_of_a_closed_month_stays_in_the_month_of_its_voucher_also_when_it_is_reversed(): void
    {
        $this->budget(['5130' => 1000], '2026-11');
        $this->budget(['5130' => 1000]);
        DB::table('businesses')->where('id', $this->business->getKey())->update(['lock_date' => '2026-11-30']);

        // A phone wrote it on 25 November, and it reached us after the month was closed.
        $late = $this->spend('5130', 400, '2026-11-25', channel: Posting::SYNC);
        $entry = JournalEntry::withoutGlobalScope('business')->findOrFail($late->journal_entry_id);
        $this->assertSame(['2026-12-01', '2026-11-25'], [$entry->entry_date->toDateString(), $entry->written_on->toDateString()]);
        $this->assertSame(40000, $this->line(Sheet::of($this->business, '2026-11'), '5130')['used']);
        $this->assertSame(0, $this->line(Sheet::of($this->business, '2026-12'), '5130')['used']);

        Vouchers::reverse($late, 'দুইবার লেখা হয়েছিল');
        $this->assertSame(0, $this->line(Sheet::of($this->business, '2026-11'), '5130')['used']);
        $this->assertSame(0, $this->line(Sheet::of($this->business, '2026-12'), '5130')['used']);
    }

    public function test_a_budget_on_a_heading_with_others_under_it_counts_them_and_never_twice(): void
    {
        $food = Account::withoutGlobalScope('business')->findOrFail($this->account('5130'));
        foreach ([['5301', 'মাছ মাংস'], ['5302', 'সবজি']] as [$code, $name]) {
            $a = new Account(['name_bn' => $name, 'name_en' => $name]);
            $a->forceFill(['business_id' => $this->business->getKey(), 'code' => $code, 'account_type' => 'expense', 'subtype' => 'expense', 'normal_balance' => 'debit', 'is_category' => true, 'parent_id' => $food->getKey()])->save();
        }

        $this->budget(['5130' => 1000, '5301' => 600, '5100' => 500]);
        $this->spend('5130', 100);
        $this->spend('5301', 300);
        $this->spend('5302', 50);

        $sheet = Sheet::of($this->business, '2026-12');
        $this->assertSame(45000, $this->line($sheet, '5130')['used']);
        $this->assertSame(30000, $this->line($sheet, '5301')['used']);
        // 1,000 + 500: the 600 stand inside the 1,000. The vegetables are covered by the food.
        $this->assertSame([150000, 45000, []], [$sheet->limits, $sheet->covered, $sheet->others]);
        $this->assertSame([150000, 45000, 30], [$sheet->top()['limit'], $sheet->top()['used'], $sheet->top()['percent']]);
        $this->assertSame('5130', $sheet->byHeading(Headings::of((string) $this->business->getKey()))[$this->account('5302')]['code']);
    }

    public function test_the_guess_stretches_daily_costs_and_leaves_the_rent_alone(): void
    {
        $this->budget(['5130' => 10000, '5100' => 12000, 'whole' => 30000]);
        $this->spend('5100', 12000, '2026-12-01');
        foreach (['2026-12-02', '2026-12-09', '2026-12-18'] as $day) {
            $this->spend('5130', 2000, $day);
        }

        $sheet = Sheet::of($this->business, '2026-12');
        // 6,000 in 20 days, 31 days in the month.
        $this->assertSame(930000, $this->line($sheet, '5130')['likely']);
        $this->assertSame(1200000, $this->line($sheet, '5100')['likely']);
        $this->assertSame(2130000, $sheet->whole['likely']);

        // In the first days of a month nobody can guess.
        Carbon::setTestNow(Carbon::parse('2026-12-04 09:00', 'Asia/Dhaka'));
        $this->assertNull($this->line(Sheet::of($this->business, '2026-12'), '5130')['likely']);
    }

    public function test_the_suggestion_is_the_average_of_the_last_full_months(): void
    {
        $this->spend('5130', 9000, '2026-09-10');
        $this->spend('5130', 10000, '2026-10-10');
        $this->spend('5130', 11001, '2026-11-10');
        $this->spend('5130', 50000, '2026-12-10');
        $this->spend('5100', 12000, '2026-11-01');
        $id = (string) $this->business->getKey();

        // For December and for January alike: September to November; the running month is not over.
        foreach (['2026-12', '2027-01'] as $month) {
            $found = Suggestions::for($id, $month, Headings::of($id));
            $this->assertSame(['2026-09', '2026-10', '2026-11'], $found['months']);
            $this->assertSame(['last' => 1100100, 'average' => 1000100], $found['rows'][$this->account('5130')]);
            $this->assertSame(['last' => 1200000, 'average' => 400000], $found['rows'][$this->account('5100')]);
        }

        // Books that began in October are divided by two.
        $found = Suggestions::for($id, '2026-11', Headings::of($id));
        $this->assertSame(['2026-09', '2026-10'], $found['months']);
        $this->assertSame(950000, $found['whole']['average']);
    }

    public function test_copying_and_averages_fill_only_empty_boxes(): void
    {
        $this->budget(['5130' => 9000, '5100' => 12000, 'whole' => 30000], '2026-11');
        $this->budget(['5130' => 9500]);

        $this->assertSame(2, Budgets::save($this->business, '2026-12', null, [$this->account('5150') => 50000], Budgets::COPY, null));
        $this->assertSame([950000, 1200000, 50000, 3000000], [$this->limit('5130'), $this->limit('5100'), $this->limit('5150'), $this->limit('whole')]);

        // An empty box takes the line away; what was not sent stays.
        Budgets::save($this->business, '2026-12', null, [$this->account('5150') => null, 'whole' => 0], null, null);
        $this->assertSame([950000, null, null], [$this->limit('5130'), $this->limit('5150'), $this->limit('whole')]);

        $this->spend('5160', 300, '2026-11-15');
        $this->assertSame(1, Budgets::save($this->business, '2026-12', null, [], $this->account('5160'), null));
        $this->assertSame(30000, $this->limit('5160'));
        $this->assertSame(0, Budgets::save($this->business, '2026-12', null, [], $this->account('5180'), null));
    }

    public function test_an_asset_has_a_budget_of_its_own(): void
    {
        $car = new Asset;
        $car->forceFill(['business_id' => $this->business->getKey(), 'asset_type' => 'vehicle', 'code' => 'VH-001', 'name' => 'গাড়ি'])->save();
        $this->budget(['5180' => 1000], asset: (string) $car->getKey());
        $this->spend('5180', 400, more: ['asset_id' => (string) $car->getKey()]);
        $this->spend('5180', 250);

        $sheet = Sheet::of($this->business, '2026-12', (string) $car->getKey());
        $this->assertSame([40000, 40], [$this->line($sheet, '5180')['used'], $this->line($sheet, '5180')['percent']]);
        // The business as a whole has none, and knows of both.
        $all = Sheet::of($this->business, '2026-12');
        $this->assertTrue($all->isEmpty());
        $this->assertSame(65000, $all->spent);
    }

    public function test_goods_sold_are_no_part_of_a_budget_and_another_business_has_no_part_in_it(): void
    {
        $mine = $this->business;
        $other = $this->signInOwner('retail')['business'];
        $headings = Headings::of((string) $other->getKey());
        $this->assertFalse($headings->has($this->account('5010', $other)));
        $this->assertTrue($headings->has($this->account('5100', $other)));

        try {
            Budgets::save($mine, '2026-12', null, [$this->account('5100', $other) => 100], null, null);
            $this->fail('a heading of another business was taken');
        } catch (BudgetException $e) {
            $this->assertSame('heading', $e->reason);
        }

        foreach (['2028-01', '2024-11'] as $month) {
            try {
                Budgets::save($mine, $month, null, ['whole' => 100], null, null);
                $this->fail('month '.$month);
            } catch (BudgetException $e) {
                $this->assertSame('month', $e->reason);
            }
        }

        $this->assertInstanceOf(Business::class, $mine);
        $this->assertSame(0, DB::table('budgets')->count());
    }

    public function test_percent_is_never_rounded_up(): void
    {
        $this->assertSame(99, Sheet::percent(999999, 1000000));
        $this->assertSame(100, Sheet::percent(1000000, 1000000));
        $this->assertSame(0, Sheet::percent(-5, 100));
        $this->assertSame(250, Sheet::percent(250, 100));
    }

    public function test_the_tables_go_and_come_back_with_rows_in_them(): void
    {
        $this->budget(['5130' => 1000, 'whole' => 2000]);
        $this->spend('5130', 900);
        Alerts::run();
        $this->assertGreaterThan(0, DB::table('budget_alerts')->count());

        $migration = require app_path('Modules/Budgets/Database/Migrations/2026_12_28_107000_create_budgets_tables.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('budgets'));
        $migration->up();
        $this->budget(['5130' => 1000]);
        $this->assertSame(100000, $this->limit('5130'));
    }
}
