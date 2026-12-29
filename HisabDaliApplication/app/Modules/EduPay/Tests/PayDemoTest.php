<?php

namespace App\Modules\EduPay\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\EduBatches\Database\Seeders\CoachingDemoSeeder;
use App\Modules\EduPay\Database\Seeders\EduPayDemo;
use App\Modules\EduPay\Support\Pays;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M74.04 The demo coaching centre: rates, a month written and part of it given, once; and the tables gone and there again. Added by hand (batch 44). */
class PayDemoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2027-02-12 11:00', 'Asia/Dhaka')->utc());
        User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
    }

    /** @return list<int> */
    private function rows(): array
    {
        return array_map(fn (string $t) => DB::table($t)->count(), ['edu_pay_rates', 'edu_pay_slips', 'edu_pay_payments']);
    }

    public function test_the_demo_once_and_the_tables_go_and_come_back(): void
    {
        $this->seed(CoachingDemoSeeder::class);
        $rows = $this->rows();
        $this->assertSame([3, 1], [$rows[0], $rows[2]]);
        $this->assertGreaterThan(0, $rows[1]);
        /** @var Business $centre */
        $centre = CoachingDemoSeeder::business();
        $owed = array_sum(array_column(Pays::balances($centre), 'owed'));
        $this->assertGreaterThan(0, $owed);
        $books = (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $centre->id)->where('a.code', '2020')->selectRaw('sum(l.credit) - sum(l.debit) as n')->value('n');
        $this->assertSame($books, $owed);
        $this->seed(CoachingDemoSeeder::class);
        EduPayDemo::fill($centre, (string) $centre->owner_id);
        $this->assertSame($rows, $this->rows());

        $migration = require base_path('app/Modules/EduPay/Database/Migrations/2027_01_18_123000_create_edu_pay_tables.php');
        $migration->down();
        $migration->up();
        $this->assertSame([0, 0, 0], $this->rows());
    }
}
