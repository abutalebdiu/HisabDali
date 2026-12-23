<?php

namespace App\Modules\Reports\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Reports\Controllers\DashboardController;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

/**
 * M23.06 report registry (hub, visibility, export) and M23.03 dashboard.
 * Hand-written; not run in the build sandbox. The dashboard tests need the
 * SHARED CHANGE in routes/panel.php (panel.home → Reports DashboardController);
 * they are skipped until it is made.
 */
class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        $signed = $this->signInOwner('retail');
        $this->business = $signed['business'];
        $this->owner = $signed['user'];
        $this->module('M12', true);
        ReportRegistry::flush();
        ReportRegistry::extend(['Fixture' => [
            'module' => 'core.report',
            'reports' => [
                [
                    'key' => 'core.report.fixture_money', 'label_bn' => 'পরীক্ষার টাকার রিপোর্ট', 'label_en' => 'Fixture money report',
                    'description_bn' => 'শুধু পরীক্ষার জন্য', 'description_en' => 'Only for tests',
                    'group' => 'money', 'permission' => 'core.party.party.view', 'money_permission' => 'core.report.money.view',
                    'export_permission' => 'core.sales.sale.export', 'formats' => ['csv', 'xlsx', 'pdf'],
                    'route_web' => 'panel.cashbook.index', 'offline' => 'local', 'sort' => 10,
                ],
                [
                    'key' => 'core.report.fixture_sales', 'label_bn' => 'পরীক্ষার বিক্রির রিপোর্ট', 'label_en' => 'Fixture sales list',
                    'group' => 'trade', 'permission' => 'core.report.money.view', 'requires_modules' => ['core.sales'],
                    'route_web' => 'panel.sales.index', 'sort' => 10,
                ],
            ],
        ]]);
    }

    private function module(string $code, bool $on): void
    {
        BusinessModule::query()->updateOrCreate(['business_id' => $this->business->getKey(), 'module' => $code], ['enabled' => $on]);
        ModuleSwitch::flush();
    }

    private function postEntry(string $date, string $dr, string $cr, int $paisa): void
    {
        Posting::post($this->business, $date, [$dr => ['debit' => $paisa], $cr => ['credit' => $paisa]], ['type' => 'test', 'id' => (string) Str::uuid()]);
    }

    private function dashboardReady(): void
    {
        $route = Route::getRoutes()->getByName('panel.home');

        if (! $route || ! str_contains($route->getActionName(), DashboardController::class)) {
            $this->markTestSkipped('routes/panel.php still points panel.home to the old dashboard (SHARED CHANGES).');
        }
    }

    // ---- Hub (FR-M23.06-03) ---------------------------------------------

    public function test_owner_sees_every_fixture_report_in_its_group(): void
    {
        $this->get(route('panel.reports.index'))
            ->assertOk()
            ->assertSee('পরীক্ষার টাকার রিপোর্ট')
            ->assertSee('পরীক্ষার বিক্রির রিপোর্ট')
            ->assertSee('টাকা-পয়সা')
            ->assertSee('কেনা-বেচা ও মজুদ')
            ->assertSee('internet ছাড়াও চলে');
    }

    public function test_data_entry_sees_only_what_its_keys_open(): void
    {
        $this->signInStaff($this->business, 'data_entry');

        $this->get(route('panel.reports.index'))
            ->assertOk()
            ->assertSee('পরীক্ষার টাকার রিপোর্ট')
            ->assertSee('টাকার অঙ্ক ছাড়া')         // no core.report.money.view: amounts left out
            ->assertDontSee('পরীক্ষার বিক্রির রিপোর্ট');
    }

    public function test_a_report_leaves_the_hub_when_its_module_is_off(): void
    {
        $this->module('M12', false);

        $this->get(route('panel.reports.index'))->assertOk()->assertDontSee('পরীক্ষার বিক্রির রিপোর্ট');

        $entry = ReportRegistry::find('core.report.fixture_sales');
        $this->assertSame('module_disabled', ReportAccess::denial($this->business, $this->owner, $entry));
    }

    public function test_hub_search_and_group_chips(): void
    {
        $this->get(route('panel.reports.index', ['q' => 'sales list']))
            ->assertSee('পরীক্ষার বিক্রির রিপোর্ট')->assertDontSee('পরীক্ষার টাকার রিপোর্ট');

        $this->get(route('panel.reports.index', ['group' => 'money']))
            ->assertSee('পরীক্ষার টাকার রিপোর্ট')->assertDontSee('পরীক্ষার বিক্রির রিপোর্ট');

        $this->get(route('panel.reports.index', ['q' => 'নেই এমন']))
            ->assertSee('"নেই এমন" নামে কোনো রিপোর্ট পাওয়া যায়নি');
    }

    public function test_order_is_group_then_sort_then_key(): void
    {
        $keys = array_column(ReportRegistry::reports($this->business, $this->owner), 'key');

        $this->assertLessThan(array_search('core.report.fixture_sales', $keys, true), array_search('core.report.fixture_money', $keys, true));
    }

    // ---- Export (FR-M23.06-07, -09, -10) --------------------------------

    private function export(string $format, array $rows = [['name' => 'করিম মিয়া', 'amount' => '৳১,২৫০.৫০']])
    {
        $entry = ReportRegistry::find('core.report.fixture_money');
        $columns = [['key' => 'name', 'label' => 'নাম'], ['key' => 'amount', 'label' => 'টাকা', 'money' => true, 'align' => 'right']];
        $user = auth()->user();

        return TestResponse::fromBaseResponse(
            ReportExport::respond($this->business, $user, $entry, ReportPeriod::make('this_month'), $columns, $rows, ['name' => '', 'amount' => '৳১,২৫০.৫০'], $format, true)
        );
    }

    public function test_csv_export_has_bom_plain_numbers_and_an_audit_event(): void
    {
        $response = $this->export('csv');
        $body = $response->getContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $this->assertStringContainsString('করিম মিয়া', $body);
        $this->assertStringContainsString('1250.50', $body);
        $this->assertStringContainsString('হিসাবডালি দিয়ে তৈরি', $body);
        $this->assertDatabaseHas('audit_logs', ['event' => 'core.report.fixture_money.exported', 'business_id' => $this->business->getKey()]);
    }

    /** The pages write a loss as "−৳৫০০.২৫"; Excel took that for a text and left it out of every sum (batch 24). */
    public function test_a_negative_amount_is_a_number_in_csv_and_xlsx_and_a_formula_stays_text(): void
    {
        $rows = [['name' => 'লোকসান', 'amount' => \App\Modules\Ledger\Support\Money::signed(-1250025)], ['name' => '=1+1', 'amount' => '=1+1'], ['name' => '−৫ কেজি', 'amount' => '-cmd|calc']];

        $csv = $this->export('csv', $rows)->getContent();
        $this->assertStringContainsString('লোকসান,-12500.25', $csv);
        $this->assertStringContainsString("'=1+1,'=1+1", $csv);
        $this->assertStringContainsString("'-cmd|calc", $csv);

        $path = tempnam(sys_get_temp_dir(), 'xl');
        file_put_contents($path, $this->export('xlsx', $rows)->getContent());
        $zip = new ZipArchive;
        $zip->open($path);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);
        $this->assertStringContainsString('<v>-12500.25</v>', $sheet);
        $this->assertStringContainsString('<t xml:space="preserve">=1+1</t>', $sheet);
        $this->assertStringNotContainsString('<f>', $sheet);

        $this->assertSame(['-500', '-1234.5', '-3', null, null], array_map(ReportExport::plain(...), ['−৳৫০০', '-৳1,234.5', '−৩', '−', '−৫%']));
    }

    public function test_export_leaves_out_money_columns_without_the_money_key(): void
    {
        $this->signInStaff($this->business, 'data_entry');

        $body = $this->export('csv')->getContent();

        $this->assertStringContainsString('করিম মিয়া', $body);
        $this->assertStringNotContainsString('1250.50', $body);
    }

    public function test_xlsx_export_is_a_spreadsheet_with_numeric_cells(): void
    {
        $body = $this->export('xlsx')->getContent();
        $this->assertSame('PK', substr($body, 0, 2));

        $path = tempnam(sys_get_temp_dir(), 'hdt');
        file_put_contents($path, $body);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($path);

        $this->assertStringContainsString('<v>1250.50</v>', $sheet);
        $this->assertStringContainsString('করিম মিয়া', $sheet);
    }

    public function test_pdf_is_the_print_page(): void
    {
        $this->export('pdf')->assertOk()->assertSee('হিসাবডালি দিয়ে তৈরি')->assertSee('window.print', false);
    }

    public function test_a_format_the_report_does_not_list_is_refused(): void
    {
        $entry = ReportRegistry::find('core.report.fixture_money');
        $entry['formats'] = ['csv'];

        $response = ReportExport::respond($this->business, $this->owner, $entry, ReportPeriod::make('this_month'), [['key' => 'name', 'label' => 'নাম']], [], null, 'xlsx', true);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('এই রিপোর্ট XLSX হিসেবে নামানো যায় না', session('report_error'));
    }

    public function test_too_many_rows_are_refused_without_an_audit_event(): void
    {
        config(['hisabdali.report.export_max_rows' => 1]);

        $response = $this->export('csv', [['name' => 'ক', 'amount' => '১'], ['name' => 'খ', 'amount' => '২']]);

        $this->assertInstanceOf(RedirectResponse::class, $response->baseResponse);
        $this->assertStringContainsString('সর্বোচ্চ ১টি সারি', (string) session('report_error'));
        $this->assertDatabaseMissing('audit_logs', ['event' => 'core.report.fixture_money.exported']);
    }

    // ---- Period (BR-M23.06-04 rule 1) -----------------------------------

    public function test_period_presets(): void
    {
        $p = ReportPeriod::make('last_month', today: '2026-03-15');
        $this->assertSame(['2026-02-01', '2026-02-28'], [$p->from->toDateString(), $p->to->toDateString()]);

        $p = ReportPeriod::make('this_week', today: '2026-12-13');   // a Sunday: the week started on Saturday the 12th
        $this->assertSame('2026-12-12', $p->from->toDateString());

        $this->assertSame('2025-07-01', ReportPeriod::make('this_fy', today: '2026-03-15')->from->toDateString());
        $this->assertSame('2026-01-01', ReportPeriod::make('this_year', today: '2026-03-15')->from->toDateString());
        $this->assertSame('2026-03-14', ReportPeriod::make('yesterday', today: '2026-03-15')->to->toDateString());
        $this->assertSame('this_month', ReportPeriod::make('nonsense', today: '2026-03-15')->preset);

        $p = ReportPeriod::make('custom', '০১/১২/২০২৫', '2025-12-10');
        $this->assertSame(['custom', '2025-12-01', '2025-12-10', null], [$p->preset, $p->from->toDateString(), $p->to->toDateString(), $p->error]);
        $this->assertSame(['period' => 'custom', 'from' => '2025-12-01', 'to' => '2025-12-10'], $p->query());
    }

    public function test_a_wrong_custom_period_falls_back_with_an_error(): void
    {
        $this->assertSame('future', ReportPeriod::make('custom', '2020-01-01', now('Asia/Dhaka')->addDays(3)->toDateString())->error);
        $this->assertSame('to_before_from', ReportPeriod::make('custom', '2025-12-10', '2025-12-01')->error);
        $this->assertSame('span_too_long', ReportPeriod::make('custom', '2010-01-01', '2025-12-01')->error);

        $p = ReportPeriod::make('custom', null, '2025-12-01');
        $this->assertSame(['dates_needed', 'this_month'], [$p->error, $p->preset]);
    }

    // ---- Module switch ---------------------------------------------------

    public function test_module_switch(): void
    {
        $this->assertTrue(ModuleSwitch::on($this->business, 'core.report'));
        $this->assertTrue(ModuleSwitch::on($this->business, 'core.ledger'));
        $this->assertTrue(ModuleSwitch::on($this->business, 'core.sales'));
        $this->assertSame('M12', ModuleSwitch::code('core.sales'));

        $this->module('M12', false);
        $this->assertFalse(ModuleSwitch::on($this->business, 'core.sales'));
        $this->assertFalse(ModuleSwitch::on($this->business, 'M12'));
        $this->assertFalse(ModuleSwitch::on($this->business, 'nothing.here'));
        $this->assertTrue(ModuleSwitch::on($this->business, 'core.unknown_thing'));
    }

    // ---- Dashboard (M23.03) ----------------------------------------------

    public function test_owner_dashboard_shows_the_core_cards_from_the_ledger(): void
    {
        $this->dashboardReady();
        $today = now('Asia/Dhaka')->toDateString();
        $this->postEntry($today, '1010', '4090', 500000);   // ৳5,000 income into cash
        $this->postEntry($today, '5290', '1010', 120000);   // ৳1,200 expense from cash

        $this->get(route('panel.home'))
            ->assertOk()
            ->assertSee('আয়, খরচ, লাভ')
            ->assertSee('৳৫,০০০.০০')
            ->assertSee('৳১,২০০.০০')
            ->assertSee('৳৩,৮০০.০০')
            ->assertSee('নগদ ও ব্যাংক')
            ->assertSee('পাবো ও দেবো')
            ->assertSee('পাবো (০ জন)')
            ->assertDontSee('মজুদ কম');            // empty: hide
    }

    public function test_period_chips_change_the_period_cards(): void
    {
        $this->dashboardReady();
        $old = now('Asia/Dhaka')->subMonthsNoOverflow(2)->startOfMonth()->toDateString();
        $this->postEntry($old, '3020', '4090', 700000);   // income with no cash: only the period card shows it

        $this->get(route('panel.home', ['period' => 'today']))->assertOk()->assertDontSee('৳৭,০০০.০০');
        $this->get(route('panel.home', ['period' => 'custom', 'from' => $old, 'to' => $old]))->assertOk()->assertSee('৳৭,০০০.০০');
    }

    public function test_a_loss_reads_loss(): void
    {
        $this->dashboardReady();
        $this->postEntry(now('Asia/Dhaka')->toDateString(), '5290', '1010', 30000);

        $this->get(route('panel.home', ['period' => 'today']))->assertSee('ক্ষতি');
    }

    public function test_data_entry_dashboard_has_no_money_cards(): void
    {
        $this->dashboardReady();
        $this->postEntry(now('Asia/Dhaka')->toDateString(), '1010', '4090', 500000);
        $this->signInStaff($this->business, 'data_entry');

        $this->get(route('panel.home'))
            ->assertOk()
            ->assertDontSee('আয়, খরচ, লাভ')
            ->assertDontSee('পাবো ও দেবো')
            ->assertSee('সাম্প্রতিক লেনদেন');
    }

    // ---- Admin (platform list and catalogue) ------------------------------

    public function test_admin_sees_the_catalogue(): void
    {
        $this->signInAdmin(['super']);

        $this->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('রিপোর্ট ও কার্ডের তালিকা')
            ->assertSee('core.report.cash_bank');
    }

    public function test_finance_sees_the_page_without_the_catalogue_and_support_is_refused(): void
    {
        $this->signInAdmin(['finance']);
        $this->get(route('admin.reports.index'))->assertOk()->assertDontSee('রিপোর্ট ও কার্ডের তালিকা');

        $this->signInAdmin(['support']);
        $this->get(route('admin.reports.index'))->assertForbidden();
    }
}
