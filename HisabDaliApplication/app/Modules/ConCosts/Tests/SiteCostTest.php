<?php

namespace App\Modules\ConCosts\Tests;

use App\Models\Asset;
use App\Models\Voucher;
use App\Modules\ConCosts\Models\ConCostRow;
use App\Modules\ConCosts\Support\CostBook;
use App\Modules\ConCosts\Support\CostException;
use App\Modules\ConCosts\Support\Costs;
use App\Modules\ConMaterials\Support\Materials;
use App\Modules\ConProfit\Support\Profit;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Tests\ContractorSetup;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M45.02 Costs of a site in the books, whatever page wrote them. Added by hand (batch 28). */
class SiteCostTest extends TestCase
{
    use ContractorSetup;
    use RefreshDatabase;

    private const ALL = ['from' => null, 'to' => null, 'kind' => null, 'party' => null];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpContractor();
    }

    /** @param array<string, mixed> $more */
    private function cost(array $more, ?ConProject $project = null): Voucher
    {
        return Costs::create($project ?? $this->school, $more + ['kind' => 'other', 'what' => 'নাশতা', 'day' => '2026-12-23', 'payment_account_id' => $this->conCash, 'form_key' => (string) Str::uuid()], $this->conUserId);
    }

    private function refused(string $reason, callable $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$reason);
        } catch (CostException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('con_costs.', $e->userMessage());
        }
    }

    public function test_each_kind_goes_to_its_heading_with_the_project_on_it(): void
    {
        $hire = $this->cost(['kind' => 'hire', 'what' => 'মাটি কাটা', 'machine' => 'এক্সকাভেটর', 'qty' => '8', 'per' => 'hour', 'rate_paisa' => 250000, 'paid_paisa' => 500000, 'party_name' => 'সুমন ট্রেডার্স']);
        $this->cost(['kind' => 'material', 'what' => 'পেরেক ও তার', 'amount_paisa' => 350000]);
        $this->cost(['amount_paisa' => 80000, 'paid_paisa' => 0, 'party_id' => (string) $this->anis->getKey()]);

        $this->assertSame([2000000, 500000, 'expense'], [(int) $hire->total_paisa, (int) $hire->paid_paisa, $hire->voucher_type]);
        $this->assertSame([2000000, 350000, 80000], array_map(fn ($c) => $this->contractorBalance($c, $this->school), ['5993', '5992', '5994']));
        $suman = Party::query()->where('name', 'সুমন ট্রেডার্স')->firstOrFail();
        $this->assertSame([-1500000, -80000], [$this->contractorBalance('2010', null, (string) $suman->getKey()), $this->contractorBalance('2010', null, (string) $this->anis->getKey())]);
        $this->assertContains('supplier', $suman->roleKeys());
        $row = ConCostRow::query()->where('voucher_id', $hire->getKey())->firstOrFail();
        $this->assertSame(['এক্সকাভেটর', '8.00', 'hour', 250000], [$row->machine, $row->qty, $row->per, $row->rate_paisa]);
        $this->assertSame(1, ConCostRow::query()->count());
        $this->assertSame(['hire' => 2000000, 'other' => 80000, 'material' => 350000], Costs::figures($this->school));
        $this->assertSame(['hire' => 0, 'other' => 0, 'material' => 0], Costs::figures($this->house));
    }

    public function test_what_is_missing_is_said_in_words(): void
    {
        $this->refused('amount', fn () => $this->cost([]));
        $this->refused('amount_or_rate', fn () => $this->cost(['kind' => 'hire', 'qty' => '3']));
        $this->refused('paid_more', fn () => $this->cost(['amount_paisa' => 100, 'paid_paisa' => 200]));
        $this->refused('paid_from', fn () => $this->cost(['amount_paisa' => 100, 'payment_account_id' => null]));
        $this->refused('owed_whom', fn () => $this->cost(['amount_paisa' => 100, 'paid_paisa' => 0]));
        $this->refused('party_there', fn () => $this->cost(['amount_paisa' => 100, 'paid_paisa' => 0, 'party_name' => 'আনিসুর  রহমান']));
        $this->refused('heading', fn () => $this->cost(['kind' => 'heading', 'amount_paisa' => 100, 'account_id' => $this->conCash]));
        $this->refused('asset', fn () => $this->cost(['kind' => 'hire', 'amount_paisa' => 100, 'asset_id' => (string) Str::uuid()]));
        $this->refused('day_ahead', fn () => $this->cost(['amount_paisa' => 100, 'day' => '2026-12-24']));
        Projects::move($this->house, ConProject::CANCELLED, ['reason' => 'কাজ হবে না', 'sure' => true], $this->conUserId);
        $this->refused('over', fn () => $this->cost(['amount_paisa' => 100], $this->house));
        $this->assertSame(0, Voucher::query()->count());
    }

    public function test_the_same_form_twice_is_one_cost(): void
    {
        $form = ['kind' => 'hire', 'machine' => 'রোলার', 'amount_paisa' => 90000, 'form_key' => (string) Str::uuid()];
        $this->assertSame($this->cost($form)->getKey(), $this->cost($form)->getKey());
        $this->assertSame([1, 1], [Voucher::query()->count(), ConCostRow::query()->count()]);
    }

    public function test_every_way_a_cost_comes_is_in_the_list_and_adds_up(): void
    {
        $this->cost(['kind' => 'hire', 'machine' => 'মিক্সার', 'amount_paisa' => 300000, 'qty' => '2', 'per' => 'day', 'day' => '2026-11-20']);
        // The general form of expenses, with wages in it.
        CategoryVouchers::record($this->contractor, 'expense', ['voucher_date' => '2026-12-20', 'party_id' => (string) $this->anis->getKey(), 'operation_id' => (string) $this->school->operation_id, 'notes' => 'ঠিকা মজুরি', 'lines' => [
            ['account_id' => (string) SystemAccounts::ensure($this->contractor, '5140')->getKey(), 'amount_paisa' => 1200000],
        ], 'payments' => [['account_id' => $this->conCash, 'amount_paisa' => 1200000]]], $this->conUserId);
        // Goods out of the stock.
        Materials::send($this->school, ['store_id' => (string) $this->mainStore->getKey(), 'day' => '2026-12-23', 'used' => true, 'rows' => [['item_id' => (string) $this->cement->getKey(), 'qty' => '10']]], $this->conUserId);
        $gone = $this->cost(['amount_paisa' => 70000]);
        Vouchers::reverse($gone, 'ভুলে লেখা হয়েছে', $this->conUserId);

        $sums = CostBook::sums((string) $this->contractor->getKey(), [(string) $this->school->operation_id])[(string) $this->school->operation_id];
        $this->assertSame([500000, 1200000, 300000, 0, 2000000], [$sums['materials'], $sums['wages'], $sums['hire'], $sums['other'], $sums['cost']]);
        $profit = Profit::of($this->contractor, [(string) $this->school->getKey()])[(string) $this->school->getKey()];
        $this->assertSame(array_intersect_key($sums, $profit), array_intersect_key($profit, $sums));
        // Used out of the stock is not "bought and used at once".
        $this->assertSame(['hire' => 300000, 'other' => 0, 'material' => 0], Costs::figures($this->school));

        $lines = CostBook::all($this->school, self::ALL, 50);
        $this->assertSame([500000, 1200000, 300000], $lines->pluck('paisa')->all());
        $this->assertSame(['materials', 'wages', 'hire'], $lines->pluck('kind')->all());
        $this->assertSame('ঠিকা মজুরি', $lines[1]['said']);
        $this->assertSame(__('con_costs.per_n.day', ['n' => '২']), $lines[2]['time']);

        foreach (['month', 'party', 'heading'] as $by) {
            $this->assertSame(2000000, array_sum(array_column(CostBook::by($this->school, $by, self::ALL), 'paisa')), $by);
        }

        $this->assertSame(['2026-12', '2026-11'], array_column(CostBook::by($this->school, 'month', self::ALL), 'key'));
        $this->assertSame(1200000, CostBook::by($this->school, 'party', ['party' => (string) $this->anis->getKey()] + self::ALL)[0]['paisa']);
        $this->assertCount(1, CostBook::all($this->school, ['from' => '2026-11-01', 'to' => '2026-11-30'] + self::ALL, 50));
        $this->assertCount(1, CostBook::all($this->school, ['kind' => 'wages'] + self::ALL, 50));
        $this->assertCount(0, CostBook::all($this->school, ['kind' => 'other'] + self::ALL, 50));
    }

    public function test_an_entry_of_a_closed_month_reversed_later_shows_in_both(): void
    {
        $this->contractorClock('2026-11-25 11:00');
        $cost = $this->cost(['amount_paisa' => 40000, 'day' => '2026-11-25']);
        $this->contractorClock('2026-12-23 11:00');
        // November is closed: the way back stands in December.
        $this->contractor->forceFill(['lock_date' => '2026-11-30'])->save();
        Vouchers::reverse($cost, 'ভুলে লেখা হয়েছে', $this->conUserId);
        $this->assertSame([40000], CostBook::all($this->school, ['from' => '2026-11-01', 'to' => '2026-11-30'] + self::ALL, 9)->pluck('paisa')->all());
        $this->assertSame([-40000], CostBook::all($this->school, ['from' => '2026-12-01', 'to' => '2026-12-31'] + self::ALL, 9)->pluck('paisa')->all());
        $this->assertCount(0, CostBook::all($this->school, self::ALL, 9));
    }

    public function test_an_own_machine_has_hours_and_no_cost(): void
    {
        $asset = new Asset(['name' => 'আমাদের মিক্সার']);
        $asset->forceFill(['business_id' => $this->contractor->getKey(), 'asset_type' => 'machine', 'code' => 'MC-001', 'status' => 'active'])->save();
        $day = ['asset_id' => (string) $asset->getKey(), 'qty' => '6', 'per' => 'hour', 'day' => '2026-12-22', 'form_key' => (string) Str::uuid()];
        $row = Costs::ownMachine($this->school, $day, $this->conUserId);
        $this->assertTrue($row->is(Costs::ownMachine($this->school, $day, $this->conUserId)));
        // Its fuel is a cost, and names the machine.
        $this->cost(['kind' => 'hire', 'what' => 'ডিজেল', 'asset_id' => (string) $asset->getKey(), 'qty' => '2', 'per' => 'hour', 'amount_paisa' => 60000]);
        $machines = CostBook::machines($this->school);
        $this->assertCount(1, $machines);
        $this->assertSame([true, 'hour', 8.0, 60000, 2], [$machines[0]['own'], $machines[0]['per'], $machines[0]['qty'], $machines[0]['paisa'], $machines[0]['times']]);
        // The cost is of the project, not of the asset.
        $this->assertSame(0, \DB::table('ledger_lines')->whereNotNull('asset_id')->count());
        Costs::undoMachine($row, 'অন্য সাইটে ছিল', $this->conUserId);
        $this->assertSame(2.0, CostBook::machines($this->school)[0]['qty']);
        $this->refused('time', fn () => Costs::ownMachine($this->school, ['qty' => null, 'form_key' => null] + $day, $this->conUserId));
    }

    public function test_a_voucher_with_costs_of_other_work_is_not_taken_back_here(): void
    {
        $account = (string) SystemAccounts::ensure($this->contractor, '5994')->getKey();
        $mixed = CategoryVouchers::record($this->contractor, 'expense', ['voucher_date' => '2026-12-20', 'operation_id' => (string) $this->school->operation_id, 'lines' => [
            ['account_id' => $account, 'amount_paisa' => 5000], ['account_id' => $account, 'amount_paisa' => 7000, 'operation_id' => (string) $this->house->operation_id],
        ], 'payments' => [['account_id' => $this->conCash, 'amount_paisa' => 12000]]], $this->conUserId);
        $this->assertSame([5000, 7000], [Costs::figures($this->school)['other'], Costs::figures($this->house)['other']]);
        $this->refused('not_whole', fn () => Costs::reverse($mixed, 'ভুলে লেখা হয়েছে', $this->conUserId));
        Costs::reverse($own = $this->cost(['amount_paisa' => 900]), 'ভুলে লেখা হয়েছে', $this->conUserId);
        $this->assertSame(['reversed', 5000], [$own->refresh()->status, Costs::figures($this->school)['other']]);
    }

    /** Batch 29: wages of the attendance have no voucher, so nobody's name stood beside them. */
    public function test_wages_of_the_attendance_say_whose_they_are(): void
    {
        $karim = \App\Modules\ConLabour\Support\Workers::add($this->contractor, ['name' => 'করিম মিয়া', 'trade' => 'mason', 'rate' => 90000], $this->conUserId);
        \App\Modules\ConLabour\Support\Sheets::save($this->school, '2026-12-23', [(string) $karim->party_id => ['mark' => 'full']], [], ['key' => (string) Str::uuid()], $this->conUserId);
        $line = CostBook::all($this->school, self::ALL, 50)->sole();
        $this->assertSame(['wages', 90000, 'করিম মিয়া', null], [$line['kind'], $line['paisa'], $line['party'], $line['url']]);
        $this->assertStringContainsString('করিম মিয়া', $line['said']);
        $this->assertSame([['key' => (string) $karim->party_id, 'name' => 'করিম মিয়া', 'paisa' => 90000]], CostBook::by($this->school, 'party', self::ALL));
        $this->assertSame([(string) $karim->party_id => 'করিম মিয়া'], CostBook::parties($this->school));
        $this->assertCount(1, CostBook::all($this->school, ['party' => (string) $karim->party_id] + self::ALL, 50));

        // Who may not see the labour of the sites sees the sum alone.
        \DB::table('role_permissions')->where('permission', 'service.contractor.labour.view')->delete();
        $this->asSiteStaff();
        $line = CostBook::all($this->school, self::ALL, 50)->sole();
        $this->assertSame([90000, '', ''], [$line['paisa'], $line['party'], $line['said']]);
        $this->assertSame([], CostBook::parties($this->school));
        $this->assertSame([''], array_column(CostBook::by($this->school, 'party', self::ALL), 'key'));
        $this->assertCount(0, CostBook::all($this->school, ['party' => (string) $karim->party_id] + self::ALL, 50));
    }
}
