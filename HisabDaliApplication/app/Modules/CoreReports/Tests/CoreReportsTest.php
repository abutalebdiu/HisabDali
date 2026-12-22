<?php

namespace App\Modules\CoreReports\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\CoreReports\Support\SalesReport;
use App\Modules\CoreReports\Support\StockReport;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Parties\Models\Party;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vouchers\Support\Vouchers;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M23.02 stock, sales, expense and dues reports: each money figure
 * reconciles with the ledger lines to the paisa (BR-M23.02-02, -05,
 * BR-M23.06-05), money columns leave the rows without the money key, and
 * exports go through ReportExport. Hand-written; not run in the build
 * sandbox (no vendor/).
 *
 * Needs the shared permission rows of this batch (core.report.sales.view,
 * core.report.expense.view, core.report.stock.view, core.ledger.ledger.export)
 * in Permissions and the role templates, and the Reports module (M23.06).
 *
 * Storyline (shop chart, today): 100 kg opening stock at ৳80.
 *  - sale 1: cash buyer, 10 kg at ৳110, ৳50 off the bill, all ৳1,050 received
 *    (a buyer with no name cannot leave a due);
 *  - sale 2: a party on credit, 5 kg at ৳110, nothing received;
 *  - sale 3: 2 kg at ৳110 cash, then reversed;
 *  - expenses: ৳3,000 shop rent (5100) and ৳1,200 electricity (5110) in cash.
 * Net sales ৳1,600 (1,050 + 550), cost ৳1,200 (15 kg × ৳80),
 * stock 85 kg worth ৳6,800, the party owes ৳550.
 */
class CoreReportsTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    private Item $item;

    private StockLocation $home;

    private Party $party;

    private string $cash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        $this->owner = $this->signInOwner('retail');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
        ReportRegistry::flush();

        $this->home = Stores::ensureDefault($this->business);
        $this->item = $this->item('মসুর ডাল');
        OpeningStock::create($this->business, [[
            'item_id' => $this->item->id, 'store_id' => $this->home->id, 'qty' => '100', 'unit_id' => $this->unit('kg'), 'rate' => '80',
        ]], $this->today(), userId: $this->owner['user']->id);
        $this->cash = (string) SalesBook::cashAccountId($this->business);
        $this->party = $this->party('নাসির পাইকার');
    }

    private function today(): string
    {
        return now('Asia/Dhaka')->toDateString();
    }

    private function unit(string $key): string
    {
        return (string) Unit::where('key', $key)->value('id');
    }

    private function item(string $name): Item
    {
        $item = new Item;
        $item->forceFill([
            'business_id' => $this->business->id, 'item_type' => 'goods', 'name' => $name,
            'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => $this->unit('kg'),
            'buy_price' => 80, 'sell_price' => 110, 'track_stock' => true, 'status' => Item::ACTIVE,
        ])->save();

        return $item;
    }

    private function party(string $name): Party
    {
        $party = new Party(['name' => $name]);
        $party->business_id = $this->business->id;
        $party->save();
        $party->roles()->create(['role_key' => 'customer']);

        return $party;
    }

    private function sell(string $qty, ?string $partyId, string $paid, string $billDiscount = ''): Voucher
    {
        $this->post(route('panel.sales.store'), [
            'voucher_date' => $this->today(),
            'party_id' => $partyId,
            'items' => [[
                'item_id' => $this->item->id, 'stock_location_id' => $this->home->id, 'qty' => $qty,
                'unit_id' => $this->unit('kg'), 'rate' => '110', 'discount_type' => 'amount', 'discount_value' => '',
            ]],
            'bill_discount_type' => 'amount',
            'bill_discount_value' => $billDiscount,
            'payments' => $paid === '' ? [] : [['account_id' => $this->cash, 'amount' => $paid]],
            'confirm_below_cost' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Voucher::withoutGlobalScope('business')->where('voucher_type', 'sale')->latest('created_at')->latest('id')->firstOrFail();
    }

    private function spend(string $code, int $paisa): void
    {
        Posting::post($this->business, $this->today(), [$code => ['debit' => $paisa], '1010' => ['credit' => $paisa]],
            ['type' => 'test', 'id' => (string) Str::uuid()]);
    }

    /** The storyline above. */
    private function storyline(): void
    {
        $this->sell('10', null, '1050', '50');
        $this->sell('5', $this->party->id, '');
        $third = $this->sell('2', null, '220');
        Vouchers::reverse($third, 'ভুল করে বিক্রি লেখা হয়েছিল', $this->owner['user']->id);
        $this->spend('5100', 300000);
        $this->spend('5110', 120000);
    }

    /** Debit − credit of the given account codes up to today. */
    private function balance(array $codes, ?string $partyId = null): int
    {
        $row = DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $this->business->id)->whereIn('accounts.code', $codes)
            ->when($partyId, fn ($q) => $q->where('ledger_lines.party_id', $partyId))
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();

        return (int) $row->d - (int) $row->c;
    }

    // ------------------------------------------------------------------ sales (RPT-08)

    public function test_sales_report_reconciles_with_the_ledger_to_the_paisa(): void
    {
        $this->storyline();

        $res = $this->get(route('panel.reports.sales'))->assertOk();
        $raw = $res->viewData('raw');
        $ledger = $res->viewData('ledger');

        $this->assertSame(160000, (int) $raw['net']);
        // Income accounts credit less returns (4900) debit, read straight from the lines.
        $this->assertSame(-$this->balance(array_values(array_diff(SalesReport::incomeCodes(), ['4900']))) - $this->balance(['4900']), (int) $raw['net']);
        $this->assertSame($ledger['net'], (int) $raw['net']);
        $this->assertSame(120000, (int) $raw['cogs']);
        $this->assertSame($this->balance(['5010']), (int) $raw['cogs']);
        $this->assertSame($ledger['cogs'], (int) $raw['cogs']);
        $this->assertSame(0, $ledger['other']);
        // Every taka of a sale is received, set off or still due.
        $this->assertSame((int) $raw['net'], (int) $raw['received'] + (int) $raw['set_off'] + (int) $raw['due_at_sale']);
        $this->assertSame(105000, (int) $raw['received']);
        $this->assertSame((int) $raw['net'] - (int) $raw['cogs'], (int) $raw['margin']);
    }

    public function test_a_reversed_sale_shows_as_two_rows_that_cancel_and_can_be_hidden(): void
    {
        $this->storyline();

        $all = $this->get(route('panel.reports.sales', ['group_by' => 'voucher']))->assertOk();
        $hidden = $this->get(route('panel.reports.sales', ['group_by' => 'voucher', 'hide_reversed' => '1']))->assertOk();

        $this->assertSame(4, $all->viewData('paginator')->total());
        $this->assertSame(2, $hidden->viewData('paginator')->total());
        $this->assertSame((int) $all->viewData('raw')['net'], (int) $hidden->viewData('raw')['net']);
    }

    public function test_every_grouping_of_sales_has_the_same_total(): void
    {
        $this->storyline();
        $byVoucher = (int) $this->get(route('panel.reports.sales'))->viewData('raw')['net'];

        foreach (['item', 'party', 'day', 'month'] as $group) {
            $raw = $this->get(route('panel.reports.sales', ['group_by' => $group]))->assertOk()->viewData('raw');
            $this->assertSame($byVoucher, (int) $raw['net'], $group);
        }

        $parties = $this->get(route('panel.reports.sales', ['group_by' => 'party']))->viewData('rows');
        $this->assertCount(2, $parties); // the party and the cash buyer
    }

    public function test_a_filter_for_one_party_shows_only_its_sales_and_no_ledger_check(): void
    {
        $this->storyline();

        $res = $this->get(route('panel.reports.sales', ['filter' => ['party_id' => $this->party->id]]))->assertOk();

        $this->assertSame(55000, (int) $res->viewData('raw')['net']);
        $this->assertSame(55000, (int) $res->viewData('raw')['due_at_sale']);
        $this->assertNull($res->viewData('ledger'));
    }

    public function test_an_empty_period_shows_zero_and_the_empty_message(): void
    {
        $res = $this->get(route('panel.reports.sales', ['period' => 'custom', 'from' => now('Asia/Dhaka')->subYear()->startOfMonth()->toDateString(), 'to' => now('Asia/Dhaka')->subYear()->endOfMonth()->toDateString()]))
            ->assertOk()->assertSee(__('core_reports.sales.empty'));

        $this->assertTrue($res->viewData('empty'));
        $this->assertSame(0, (int) $res->viewData('raw')['net']);
    }

    // ------------------------------------------------------------------ expense (RPT-09)

    public function test_expense_report_matches_profit_and_loss(): void
    {
        $this->storyline();
        $from = now('Asia/Dhaka')->startOfMonth()->toDateString();
        $to = $this->today();
        $bid = (string) $this->business->id;

        $all = $this->get(route('panel.reports.expense', ['scope' => 'all']))->assertOk();
        $this->assertSame(ProfitService::totals($bid, $from, $to)['expense'], (int) $all->viewData('total'));
        $this->assertSame(540000, (int) $all->viewData('total'));
        $this->assertSame($all->viewData('check'), (int) $all->viewData('total'));

        $running = $this->get(route('panel.reports.expense'))->assertOk()->assertSee(__('core_reports.expense.scope_running'));
        $this->assertSame((int) (ProfitService::sections($bid, $from, $to)['running']['total'] ?? 0), (int) $running->viewData('total'));
        $this->assertSame(420000, (int) $running->viewData('total'));

        // The same total whatever the grouping.
        foreach (['operation', 'asset', 'party', 'month', 'voucher'] as $group) {
            $this->assertSame(420000, (int) $this->get(route('panel.reports.expense', ['group_by' => $group]))->viewData('total'), $group);
        }
    }

    // ------------------------------------------------------------------ stock (RPT-10)

    public function test_stock_value_equals_the_stock_accounts(): void
    {
        $this->storyline();

        $res = $this->get(route('panel.reports.stock'))->assertOk();
        $this->assertSame(680000, (int) $res->viewData('total'));
        foreach ($res->viewData('accounts') as $a) {
            $this->assertTrue($a['matched'], $a['code']);
            $this->assertSame($this->balance([$a['code']]), $a['ledger']);
        }

        // By store, with the rounding line, the total is the same.
        $byStore = $this->get(route('panel.reports.stock', ['group_by' => 'store']))->assertOk();
        $this->assertSame(680000, (int) $byStore->viewData('total'));
    }

    public function test_stock_movement_runs_from_opening_to_closing(): void
    {
        $this->storyline();
        $request = Request::create('/', 'GET', ['view' => 'movement', 'filter' => ['item_id' => $this->item->id]]);
        $f = StockReport::filters($request);
        $m = StockReport::movement($this->business, now('Asia/Dhaka')->startOfMonth()->toDateString(), $this->today(), $f);

        $this->assertFalse($m['too_many']);
        $last = end($m['rows']);
        $this->assertSame('closing', $last['kind']);
        $this->assertSame(85000, $last['balance_qty']);
        $this->assertSame(680000, $last['balance_value']);

        $this->get(route('panel.reports.stock', ['view' => 'movement', 'filter' => ['item_id' => $this->item->id]]))->assertOk();
    }

    // ------------------------------------------------------------------ dues, trial balance, statement

    public function test_dues_tab_matches_the_receivable_account(): void
    {
        $this->storyline();

        $res = $this->get(route('panel.reports.dues'))->assertOk();
        $this->assertSame(55000, (int) $res->viewData('sides')['receive']['amount']);
        $this->assertSame($this->balance(['1100'], $this->party->id), (int) $res->viewData('sides')['receive']['amount']);
    }

    public function test_trial_balance_and_statement_are_the_ledgers_figures(): void
    {
        $this->storyline();

        $trial = $this->get(route('panel.reports.trial_balance'))->assertOk()->viewData('trial');
        $this->assertTrue($trial['balanced']);
        $this->assertSame($trial['total_debit'], $trial['total_credit']);

        $cashAccount = DB::table('accounts')->where('business_id', $this->business->id)->where('code', '1010')->value('id');
        $s = $this->get(route('panel.reports.account_statement', ['account_id' => $cashAccount]))->assertOk()->viewData('statement');
        $this->assertSame($this->balance(['1010']), $s['closing']);

        $this->get(route('panel.reports.account_statement'))->assertOk()->assertSee(__('core_reports.statement.pick_account'));
    }

    // ------------------------------------------------------------------ access and export

    public function test_owner_exports_csv_and_xlsx(): void
    {
        $this->storyline();

        $csv = $this->get(route('panel.reports.sales', ['export' => 'csv']))->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
        $this->assertStringContainsString('1600.00', $csv->getContent());

        $this->get(route('panel.reports.expense', ['export' => 'xlsx']))->assertOk();
        $this->get(route('panel.reports.stock', ['export' => 'pdf']))->assertOk();
        $this->get(route('panel.reports.dues', ['export' => 'csv']))->assertOk();
        // Dues has no xlsx (RPT-04 formats): back to the page with the reason.
        $this->get(route('panel.reports.dues', ['export' => 'xlsx']))->assertRedirect();
    }

    public function test_a_viewer_without_the_money_key_gets_no_cost_or_margin(): void
    {
        $this->storyline();
        $this->signInStaff($this->business, 'viewer');

        // The viewer template holds every *.view key, so take the money key away for this check.
        Role::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('key', 'viewer')->firstOrFail()
            ->permissions()->where('permission', 'core.ledger.ledger.view')->delete();
        $this->freshAccess();

        $res = $this->get(route('panel.reports.sales'))->assertOk()->assertSee(__('reports.money_hidden'));
        $this->assertFalse($res->viewData('money'));
        $keys = array_column($res->viewData('columns'), 'key');
        foreach (SalesReport::MONEY as $k) {
            $this->assertNotContains($k, $keys);
            foreach ($res->viewData('rows') as $row) {
                $this->assertArrayNotHasKey($k, $row);
            }
        }

        $stock = $this->get(route('panel.reports.stock'))->assertOk();
        $this->assertNotContains('value', array_column($stock->viewData('columns'), 'key'));
    }

    public function test_data_entry_cannot_open_the_expense_report_or_export(): void
    {
        $this->signInStaff($this->business, 'data_entry');

        $this->get(route('panel.reports.expense'))->assertForbidden();
        $this->get(route('panel.reports.stock'))->assertForbidden();
    }

    public function test_the_registry_accepts_the_core_reports(): void
    {
        $errors = array_filter(ReportRegistry::errors(), fn (string $e) => str_contains($e, 'CoreReports')
            || preg_match('/ · core\.report\.(sales|expense|stock|dues_ageing|trial_balance|account_statement)( |$)/', $e));

        $this->assertSame([], array_values($errors));
        $this->assertNotNull(ReportRegistry::find('core.report.sales'));
    }
}
