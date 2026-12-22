<?php

namespace App\Modules\LocationReports\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\LocationReports\Support\SalesByArea;
use App\Modules\Locations\Database\Seeders\LocationSeeder;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Support\Access\Permissions;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M23.04 RPT-14 Sales and receivables by area (FR-M23.04-11 to -13,
 * BR-M23.04-06 with the সাভার sample villages). Hand-written; not run in
 * the build sandbox (no vendor/). The page tests need the SHARED CHANGE
 * that adds core.report.area.view / .export to Permissions; they are
 * skipped until then.
 */
class SalesByAreaTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    private Item $item;

    private StockLocation $home;

    private string $cash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, LocationSeeder::class]);
        $this->owner = $this->signInOwner('retail');   // district dhaka, upazila সাভার
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
        BusinessModule::query()->updateOrCreate(['business_id' => $this->business->getKey(), 'module' => 'M12'], ['enabled' => true]);
        ModuleSwitch::flush();
        ReportRegistry::flush();

        $this->home = Stores::ensureDefault($this->business);
        $this->item = new Item;
        $this->item->forceFill([
            'business_id' => $this->business->id, 'item_type' => 'goods', 'name' => 'চাল',
            'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => $this->unit('kg'),
            'buy_price' => 50, 'sell_price' => 100, 'track_stock' => true, 'status' => Item::ACTIVE,
        ])->save();
        OpeningStock::create($this->business, [[
            'item_id' => $this->item->id, 'store_id' => $this->home->id, 'qty' => '1000', 'unit_id' => $this->unit('kg'), 'rate' => '50',
        ]], now()->startOfMonth()->toDateString(), userId: $this->owner['user']->id);
        $this->cash = (string) SalesBook::cashAccountId($this->business);
    }

    private function unit(string $key): string
    {
        return (string) Unit::where('key', $key)->value('id');
    }

    private function party(string $name, ?string $village): Party
    {
        $party = new Party(['name' => $name, 'village' => $village]);
        $party->business_id = $this->business->id;
        $party->save();
        $party->roles()->create(['role_key' => 'customer']);

        return $party;
    }

    /** A sale of $kg kg at ৳100 with $paid taka received now. */
    private function sell(?Party $party, string $kg, string $paid): void
    {
        $this->post(route('panel.sales.store'), [
            'voucher_date' => now()->toDateString(),
            'party_id' => $party?->id,
            'items' => [[
                'item_id' => $this->item->id, 'stock_location_id' => $this->home->id, 'qty' => $kg,
                'unit_id' => $this->unit('kg'), 'rate' => '100', 'discount_type' => 'amount', 'discount_value' => '',
            ]],
            'bill_discount_type' => 'amount',
            'bill_discount_value' => '',
            'payments' => $paid === '0' ? [] : [['account_id' => $this->cash, 'amount' => $paid]],
        ])->assertSessionHasNoErrors();
    }

    /** করিম and মতিন in আশুলিয়া villages, বশির with a village the app does not know, নাসির with none, one cash sale. */
    private function storyline(): void
    {
        $this->sell($this->party('করিম মিয়া', 'জামগড়া'), '60', '5500');     // ৳6,000.00, owes ৳500.00
        $this->sell($this->party('মতিন', 'বাইপাইল'), '19', '1500');          // ৳1,900.00, owes ৳400.00
        $this->sell($this->party('বশির', 'সাভার পৌরসভা'), '100', '10000');   // ৳10,000.00, owes nothing
        $this->sell($this->party('নাসির', null), '35', '0');                  // ৳3,500.00, owes ৳3,500.00
        $this->sell(null, '5', '500');                                          // cash buyer ৳500.00
    }

    private function firstDay(): string
    {
        return now()->startOfMonth()->toDateString();
    }

    public function test_village_level_groups_by_the_matched_village_and_the_written_name(): void
    {
        $this->storyline();

        $data = SalesByArea::build($this->business, $this->firstDay(), now()->toDateString(), 'village');
        $rows = collect($data['rows'])->keyBy('label');

        $this->assertSame(600000, $rows['জামগড়া']['net']);
        $this->assertSame(50000, $rows['জামগড়া']['owed']);
        $this->assertSame(1000000, $rows['সাভার পৌরসভা']['net']);
        $this->assertSame(350000, $rows[__('location_reports.area.unknown_area')]['owed']);
        $this->assertSame(1, $rows[__('location_reports.area.unknown_area')]['no_address']);
        $this->assertSame(50000, $rows[__('location_reports.area.cash_buyer')]['net']);
        $this->assertNull($rows[__('location_reports.area.cash_buyer')]['owed']);
    }

    public function test_union_level_adds_villages_up_and_totals_reconcile(): void
    {
        $this->storyline();

        $data = SalesByArea::build($this->business, $this->firstDay(), now()->toDateString(), 'union');
        $rows = collect($data['rows'])->keyBy('label');

        // জামগড়া and বাইপাইল are both in আশুলিয়া.
        $this->assertSame(790000, $rows['আশুলিয়া']['net']);
        $this->assertSame(90000, $rows['আশুলিয়া']['owed']);
        $this->assertSame(2, $rows['আশুলিয়া']['buyers']);
        // At union level a village the app does not know is "এলাকা জানা নেই".
        $this->assertSame(1350000, $rows[__('location_reports.area.unknown_area')]['net']);

        // FR-M23.04-12: Σ net sales = RPT-08 net sales; Σ owed = the 1100 balance on the end date.
        $this->assertSame(600000 + 190000 + 1000000 + 350000 + 50000, $data['totals']['net']);
        $this->assertSame(array_sum(SalesBook::receivables($this->business->id)), $data['totals']['owed']);
        $this->assertSame(4, $data['totals']['buyers']);
    }

    public function test_the_page_and_its_export(): void
    {
        if (! Permissions::exists('core.report.area.view')) {
            $this->markTestSkipped('core.report.area.view is not in Permissions yet (SHARED CHANGES).');
        }

        $this->storyline();

        $this->get(route('panel.reports.sales_by_area', ['level' => 'union']))
            ->assertOk()
            ->assertSee('আশুলিয়া')
            ->assertSee(__('location_reports.area.unknown_area'))
            ->assertSee(__('location_reports.area.cash_buyer'))
            ->assertDontSee('করিম মিয়া');

        $response = $this->get(route('panel.reports.sales_by_area', ['level' => 'union', 'export' => 'csv']));
        $response->assertOk();
        $this->assertStringContainsString('csv', (string) $response->headers->get('content-type'));
    }

    public function test_an_empty_period_shows_the_empty_message(): void
    {
        if (! Permissions::exists('core.report.area.view')) {
            $this->markTestSkipped('core.report.area.view is not in Permissions yet (SHARED CHANGES).');
        }

        $this->get(route('panel.reports.sales_by_area'))
            ->assertOk()
            ->assertSee(__('location_reports.area.empty'));
    }

    public function test_data_entry_cannot_open_the_report(): void
    {
        if (! Permissions::exists('core.report.area.view')) {
            $this->markTestSkipped('core.report.area.view is not in Permissions yet (SHARED CHANGES).');
        }

        $this->signInStaff($this->business, 'data_entry');

        $this->get(route('panel.reports.sales_by_area'))->assertForbidden();
    }
}
