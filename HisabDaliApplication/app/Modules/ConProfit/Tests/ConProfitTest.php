<?php

namespace App\Modules\ConProfit\Tests;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\ConBills\Support\Bills;
use App\Modules\ConProfit\Support\Profit;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Progress;
use App\Modules\ConProjects\Support\ProjectException;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\ConProjects\Support\StillOpen;
use App\Modules\ConProjects\Tests\ContractorSetup;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M45.06 Profit of projects: by kind, month and time; the pages and files; the sums are those of the books. Added by hand (batch 28). */
class ConProfitTest extends TestCase
{
    use ContractorSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpContractor();
    }

    /** An ordinary expense (or income) on a heading, paid in cash, on a project or on none. */
    private function book(string $code, int $taka, ?ConProject $project, string $day = '2026-12-10', string $type = 'expense'): Voucher
    {
        return CategoryVouchers::record($this->contractor, $type, ['voucher_date' => $day, 'operation_id' => $project?->operation_id, 'lines' => [['account_id' => $this->heading($code), 'amount_paisa' => $taka * 100, 'operation_id' => $project?->operation_id]], 'payments' => [['account_id' => $this->conCash, 'amount_paisa' => $taka * 100]]], $this->conUserId);
    }

    private function heading(string $code): string
    {
        SystemAccounts::ensure($this->contractor, $code);

        return (string) Account::query()->where('code', $code)->value('id');
    }

    private function someEntries(): void
    {
        $this->book('5992', 90000, $this->school, '2026-11-20');
        $this->book('5993', 30000, $this->school);
        $this->book('5994', 10000, $this->school);
        $this->book('5992', 20000, $this->house);
        $this->book('5130', 7000, $this->house);
        $this->book('5130', 5000, null);
    }

    public function test_the_kinds_the_time_and_the_months(): void
    {
        $this->someEntries();
        $ids = [(string) $this->school->id, (string) $this->house->id];
        $all = Profit::of($this->contractor, $ids);
        $school = $all[$ids[0]];
        $this->assertSame([0, 90000_00, 0, 30000_00, 10000_00, 130000_00, -130000_00, 5000000_00, 5000000_00], [$school['billed'], $school['materials'], $school['wages'], $school['hire'], $school['other'], $school['cost'], $school['profit'], $school['contract'], $school['left_to_bill']]);
        $this->assertSame([20000_00, 7000_00, 27000_00], [$all[$ids[1]]['materials'], $all[$ids[1]]['other'], $all[$ids[1]]['cost']]);
        $this->assertSame(40000_00, Profit::of($this->contractor, $ids, '2026-12-01', '2026-12-31')[$ids[0]]['cost']);
        $this->assertSame(['2026-12' => 40000_00, '2026-11' => 90000_00], array_map(fn ($m) => $m['cost'], Profit::months($this->school)));
        $this->assertSame(['cost' => 5000_00, 'income' => 0], Profit::overheads($this->contractor));
        // Another business's project is not in the answer.
        $other = $this->signInOwner('construction')['business'];
        $this->assertSame([], Profit::of($other, $ids));
    }

    public function test_the_totals_are_those_of_the_books_and_follow_a_reversal(): void
    {
        $this->someEntries();
        $scrap = $this->contractorHasIncome();
        $wrong = $this->book('5993', 999, $this->school);
        $check = function (): array {
            $total = Profit::total(Profit::of($this->contractor, ConProject::query()->pluck('id')->all()));
            $rest = Profit::overheads($this->contractor);
            $books = ProfitService::sections((string) $this->contractor->id, '2026-01-01', '2026-12-31');
            $income = $books['income']['total'];
            $expense = array_sum(array_map(fn (string $s) => $books[$s]['total'], array_diff(array_keys($books), ['income'])));
            $this->assertSame([$income, abs($expense)], [$total['billed'] + $total['income'] + $rest['income'], $total['cost'] + $rest['cost']]);

            return $total;
        };
        $before = $check();
        $this->assertSame($scrap, $before['income']);
        Vouchers::reverse($wrong, 'ভুল সাইটে লেখা হয়েছে', $this->conUserId);
        $this->assertSame($before['cost'] - 999_00, $check()['cost']);
    }

    /** Scrap sold from the school site; gives the sum in paisa. */
    private function contractorHasIncome(): int
    {
        $code = (string) Account::query()->where('account_type', 'income')->where('code', '!=', '4961')->whereIn('id', array_keys(collect(CategoryVouchers::pickers('income')['categories'] ?? [])->all()) ?: Account::query()->where('account_type', 'income')->pluck('id'))->orderByDesc('code')->value('code');
        $this->book($code, 3000, $this->school, '2026-12-12', 'income');

        return 3000_00;
    }

    /** With the real bill of M45.05: billed, the client fixed, and what is asked before the project ends. */
    public function test_a_bill_with_its_retention_and_the_end_of_the_project(): void
    {
        $this->someEntries();
        $bill = Bills::make($this->school, ['form_key' => (string) Str::uuid(), 'billed_on' => '2026-12-10', 'this' => 200000_00], $this->conUserId);
        Bills::certify($bill, ['day' => '2026-12-15', 'retention' => null, 'advance' => 0, 'other' => 0], $this->conUserId);
        $sums = Profit::of($this->contractor, [(string) $this->school->id])[(string) $this->school->id];
        $this->assertSame([200000_00, 130000_00, 70000_00, 4800000_00, 35.0], [$sums['billed'], $sums['cost'], $sums['profit'], $sums['left_to_bill'], Profit::margin($sums)]);
        $this->assertSame(['due' => 190000_00, 'retention' => 10000_00], array_intersect_key(StillOpen::of($this->school), ['due' => 1, 'retention' => 1]));
        $this->get(route('panel.con_projects.show', $this->school))->assertOk()->assertSee('৳২,০০,০০০');
        $this->get(route('panel.con_profit.index'))->assertOk()->assertSee('৩৫%');

        try {
            Projects::update($this->school, ['name' => 'স্কুল ভবন', 'party_id' => (string) $this->anis->id, 'base_paisa' => 5000000_00, 'starts_on' => '2026-11-01'], $this->conUserId);
            $this->fail('the client was changed');
        } catch (ProjectException $e) {
            $this->assertSame('client_fixed', $e->reason);
        }
    }

    public function test_the_pages_the_files_and_who_may_see_them(): void
    {
        $this->get(route('panel.con_profit.index'))->assertOk()->assertSee('স্কুল ভবন');
        $this->get(route('panel.con_profit.show', $this->school))->assertOk();
        $this->someEntries();
        $this->get(route('panel.con_profit.index'))->assertOk()->assertSee('৳১,৩০,০০০')->assertSee('৳১,৫৭,০০০')->assertSee('প্রকল্প ছাড়া খরচ')->assertSee('৳৫,০০০');
        $this->get(route('panel.con_profit.index', ['period' => 'this_month']))->assertOk()->assertDontSee('৳১,৩০,০০০')->assertSee('৳৪০,০০০');
        $this->get(route('panel.con_profit.show', $this->school))->assertOk()->assertSee('খরচের ৬৯.২%')->assertSee('৳৪৮,৭০,০০০')->assertSee('এ পর্যন্ত লোকসান');
        foreach (['xlsx', 'csv', 'pdf'] as $format) {
            $this->get(route('panel.con_profit.index', ['export' => $format]))->assertOk();
            $this->get(route('panel.con_profit.show', [$this->school, 'export' => $format]))->assertOk();
        }
        $this->get(route('panel.reports.index'))->assertOk()->assertSee('প্রকল্পের লাভ-ক্ষতি');

        $this->asSiteStaff();
        $this->get(route('panel.con_profit.index'))->assertForbidden();
        $this->get(route('panel.con_profit.show', $this->school))->assertForbidden();
        $this->asContractorStaff('viewer');
        $this->get(route('panel.con_profit.index'))->assertForbidden();
        $this->asContractorManager();
        $this->get(route('panel.con_profit.index'))->assertOk();
        // Who sees only the own sites is not told of the rest.
        ProjectSettings::save($this->contractor, ['own_sites' => true]);
        $this->get(route('panel.con_profit.index'))->assertOk()->assertDontSee('স্কুল ভবন')->assertDontSee('প্রকল্প ছাড়া খরচ');
        $this->get(route('panel.con_profit.show', $this->school))->assertNotFound();
        $this->signInOwner('construction');
        $this->get(route('panel.con_profit.show', $this->school))->assertNotFound();
    }

    public function test_the_cost_ahead_of_the_work_is_said(): void
    {
        Projects::update($this->house, ['name' => $this->house->name, 'party_id' => (string) $this->anis->id, 'base_paisa' => 600000_00, 'starts_on' => '2026-12-01', 'ends_on' => '2027-01-31', 'budget_materials_paisa' => 100000_00], $this->conUserId);
        $this->book('5992', 51000, $this->house);
        Progress::record($this->house, ['on_day' => '2026-12-22', 'percent' => 41], $this->conUserId);
        $this->get(route('panel.con_progress.index'))->assertOk()->assertDontSee('বাজেটের ৫১% খরচ হয়েছে');
        Progress::record($this->house, ['on_day' => '2026-12-23', 'percent' => 40, 'reason' => 'মাপে ভুল'], $this->conUserId);
        $this->get(route('panel.con_progress.index'))->assertOk()->assertSee('বাজেটের ৫১% খরচ হয়েছে, কিন্তু কাজ হয়েছে ৪০%');
        $this->get(route('panel.con_projects.show', $this->house))->assertOk()->assertSee('বাজেটের ৫১% খরচ হয়েছে');
    }

    public function test_english_without_a_missing_word(): void
    {
        $this->someEntries();

        foreach ([route('panel.con_profit.index'), route('panel.con_profit.show', $this->school)] as $url) {
            $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(con_projects|con_profit|reports)\.[a-z_]+/', preg_replace('/(href|action)="[^"]*"/', '', $html), $url);
        }

        $keys = fn (string $l) => array_keys(Arr::dot(require app_path("Modules/ConProfit/lang/{$l}/con_profit.php")));
        $this->assertSame($keys('bn'), $keys('en'));
    }
}
