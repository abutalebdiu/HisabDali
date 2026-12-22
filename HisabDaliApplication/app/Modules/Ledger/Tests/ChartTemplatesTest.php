<?php

namespace App\Modules\Ledger\Tests;

use App\Models\Account;
use App\Modules\AccountHeads\Models\DefaultHead;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\ChartTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M04.06 Business-type chart templates (SRS R1 Part 1 §5.6,
 * BR-M04.06-01 to 03, BR-M13.01-05). Written by hand in batch 2; not run yet.
 */
class ChartTemplatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_template_is_valid(): void
    {
        foreach (ChartTemplates::keys() as $key) {
            $this->assertSame([], ChartTemplates::problems(ChartTemplates::accounts($key)), "template {$key}");
        }
    }

    public function test_the_farm_template_is_the_srs_chart(): void
    {
        $farm = ChartTemplates::accounts('farm');

        $this->assertCount(46, $farm);
        $this->assertContains('5175', array_column($farm, 'code'));
        $this->assertContains('5900', array_column($farm, 'code'));

        foreach (['1010', '1100', '1200', '2010', '3010', '3030', '4010', '5010', '5140', '5910', '5920'] as $code) {
            $this->assertContains($code, ChartTemplates::systemCodes('farm'), "{$code} is a system account");
        }
    }

    public function test_every_template_has_the_accounts_the_posting_rules_need(): void
    {
        foreach (ChartTemplates::keys() as $key) {
            $codes = array_column(ChartTemplates::accounts($key), 'code');

            foreach (['1010', '1100', '2010', '3010', '3020', '3030', '4010', '4900', '5140', '5220', '5910', '5920'] as $code) {
                $this->assertContains($code, $codes, "{$key} has {$code}");
            }
        }
    }

    public function test_business_types_map_to_templates(): void
    {
        $this->assertSame('farm', ChartTemplates::templateFor('farm'));
        $this->assertSame('farm', ChartTemplates::templateFor('poultry'));
        $this->assertSame('shop', ChartTemplates::templateFor('retail'));
        $this->assertSame('shop', ChartTemplates::templateFor('pharmacy'));
        $this->assertSame('service', ChartTemplates::templateFor('salon'));
        $this->assertSame('general', ChartTemplates::templateFor('mosque'));
        $this->assertSame('general', ChartTemplates::templateFor(null));
        $this->assertSame('general', ChartTemplates::templateFor('no_such_type'));
    }

    public function test_set_up_writes_the_chart_once(): void
    {
        $business = $this->signInOwner('farm')['business'];

        // Opening the business wrote the chart already; start again from no books.
        Account::query()->delete();
        $count = BusinessBooks::setUp($business);

        $this->assertSame(46, $count);
        $this->assertSame(46, Account::query()->count());
        $this->assertSame(0, BusinessBooks::setUp($business), 'running again adds nothing');

        $cash = Account::query()->where('code', '1010')->first();
        $this->assertTrue($cash->is_system);
        $this->assertSame('1010', $cash->template_code);
        $this->assertSame('farm', $cash->template_key);
    }

    public function test_admin_default_headings_replace_the_code_headings(): void
    {
        DefaultHead::create(['template_key' => 'shop', 'account_type' => 'expense', 'code' => '5250', 'name_bn' => 'জেনারেটর খরচ', 'name_en' => 'Generator', 'sort' => 250]);
        $business = $this->signInOwner('retail')['business'];

        BusinessBooks::setUp($business);

        $this->assertTrue(Account::query()->where('code', '5250')->exists());
        $this->assertFalse(Account::query()->where('code', '5100')->exists(), 'only the admin list is used for non-system headings');
        $this->assertTrue(Account::query()->where('code', '5140')->where('is_system', true)->exists(), 'system headings stay');
    }

    public function test_adding_a_default_heading_to_existing_businesses(): void
    {
        $business = $this->signInOwner('retail')['business'];
        BusinessBooks::setUp($business);

        $head = DefaultHead::create(['template_key' => 'shop', 'account_type' => 'expense', 'code' => '5260', 'name_bn' => 'সিসি ক্যামেরা', 'name_en' => 'CCTV', 'sort' => 260]);
        $result = BusinessBooks::addHead($head);

        $this->assertSame(1, $result['businesses']);
        $this->assertTrue(Account::query()->where('code', '5260')->exists());
        $this->assertSame(0, BusinessBooks::addHead($head)['businesses'], 'a second run adds nothing');
    }
}
