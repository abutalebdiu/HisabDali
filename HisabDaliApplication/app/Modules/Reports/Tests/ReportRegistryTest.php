<?php

namespace App\Modules\Reports\Tests;

use App\Modules\Reports\Support\Cards\DuesCard;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M23.06 BR-M23.06-02: every module's reports.php follows the registry rules.
 * This is the CI stand-in for "php artisan modules:validate": it fails the
 * build when any declaration breaks a rule, and prints every failure.
 * Hand-written; not run in the build sandbox.
 */
class ReportRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_declaration_follows_the_registry_rules(): void
    {
        ReportRegistry::flush();

        $this->assertSame([], ReportRegistry::errors(), "Report registry errors:\n".implode("\n", ReportRegistry::errors()));
    }

    public function test_the_core_cards_are_declared(): void
    {
        $cards = array_column(ReportRegistry::all()['cards'], 'key');

        foreach (['core.report.period_totals', 'core.report.cash_bank', 'core.report.dues', 'core.report.low_stock', 'core.report.recent_vouchers', 'core.report.sales_expense'] as $key) {
            $this->assertContains($key, $cards);
        }

        $this->assertSame('core.report', ReportRegistry::find('core.report.cash_bank')['module']);
        $this->assertNull(ReportRegistry::find('core.report.nothing_here'));
    }

    public function test_each_rule_is_checked(): void
    {
        $report = fn (array $over) => array_merge([
            'key' => 'core.report.fixture_ok', 'label_bn' => 'পরীক্ষার রিপোর্ট', 'label_en' => 'Test report',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'core.report.money.view', 'export_permission' => 'core.report.report.export',
            'formats' => ['csv'], 'offline' => 'none', 'sort' => 10,
        ], $over);

        $errors = ReportRegistry::check([
            'Fixture' => ['module' => 'core.report', 'reports' => [
                $report([]),
                $report(['key' => 'agri.harvest.fixture_wrong_module']),                          // key_module
                $report(['key' => 'core.report.fixture_layer', 'requires_modules' => ['agri.harvest']]), // layer_rule
                $report(['key' => 'core.report.fixture_formats', 'export_permission' => null]),  // formats_export
                $report(['key' => 'core.report.fixture_png', 'formats' => ['png']]),             // formats_document_only
                $report(['key' => 'core.report.fixture_group', 'group' => 'platform']),          // group_scope
                $report(['key' => 'core.report.fixture_perm', 'permission' => 'core.report.no_such.view']), // permission_unknown
                $report(['key' => 'core.report.fixture_admin', 'permission' => 'admin.report.view']), // permission_scope
                $report(['key' => 'core.report.fixture_labels', 'label_en' => '']),              // labels
                $report(['key' => 'Core.Report.Bad']),                                           // key_pattern
                $report(['key' => 'core.report.fixture_doc', 'doc_id' => 'RPT-1']),              // doc_id_pattern
                $report(['key' => 'core.report.fixture_api', 'api' => '/me/sales']),             // api_prefix
            ], 'cards' => [
                ['key' => 'core.report.fixture_ok', 'label_bn' => 'কার্ড', 'label_en' => 'Card', 'widget' => 'list', 'provider' => DuesCard::class], // key_unique
                ['key' => 'core.report.fixture_card', 'label_bn' => 'কার্ড', 'label_en' => 'Card', 'widget' => 'chart', 'max_rows' => 20, 'provider' => \stdClass::class],
            ]],
        ]);

        $joined = implode("\n", $errors);

        foreach ([
            'key_module · agri.harvest.fixture_wrong_module',
            'layer_rule · core.report.fixture_layer',
            'formats_export · core.report.fixture_formats',
            'formats_document_only · core.report.fixture_png',
            'group_scope · core.report.fixture_group',
            'permission_unknown · core.report.fixture_perm',
            'permission_scope · core.report.fixture_admin',
            'labels · core.report.fixture_labels',
            'key_pattern · Core.Report.Bad',
            'doc_id_pattern · core.report.fixture_doc',
            'api_prefix · core.report.fixture_api',
            'key_unique · core.report.fixture_ok',
            'widget · core.report.fixture_card',
            'max_rows · core.report.fixture_card',
            'provider · core.report.fixture_card',
        ] as $expected) {
            $this->assertStringContainsString($expected, $joined);
        }

        // The good entry itself raises nothing but its duplicate.
        $this->assertCount(1, array_filter($errors, fn ($e) => str_contains($e, 'core.report.fixture_ok')));
    }

    public function test_a_file_without_a_module_key_is_an_error(): void
    {
        $errors = ReportRegistry::check(['Broken' => ['reports' => []]]);

        $this->assertContains('module_key · Broken/reports.php', $errors);
    }
}
