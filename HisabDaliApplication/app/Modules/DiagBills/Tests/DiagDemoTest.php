<?php

namespace App\Modules\DiagBills\Tests;

use App\Models\User;
use App\Modules\DiagBills\Database\Seeders\DiagDemoSeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M77 The demo centre: twice the same, also after its tables were emptied; no patient, no money of doctors, no SMS, books that agree, the first page. Added by hand (batch 45). */
class DiagDemoTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = ['diag_tests', 'diag_test_prices', 'diag_bills', 'diag_bill_lines', 'diag_bill_money', 'chamber_patients', 'sms_messages', 'vouchers'];

    public function test_the_demo_centre(): void
    {
        Http::preventStrayRequests();
        $owner = User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        $this->seed(DiagDemoSeeder::class);
        $b = DiagDemoSeeder::business();
        $this->assertNotNull($b);
        $this->assertSame([], array_values(array_intersect(['M11', 'M12', 'M14', 'M79'], $b->enabledModules())));
        $count = fn () => array_combine(self::TABLES, array_map(fn (string $t) => DB::table($t)->where('business_id', $b->id)->count(), self::TABLES));
        $n = $count();
        $this->assertSame([8, 8, 0, 0], [$n['diag_tests'], $n['diag_test_prices'], $n['chamber_patients'], $n['sms_messages']]);
        $this->assertGreaterThan(40, $n['diag_bills']);
        $this->assertGreaterThan(0, DB::table('diag_bill_money')->where('business_id', $b->id)->where('kind', 'back')->count());
        $this->assertSame(0, DB::table('vouchers')->where('business_id', $b->id)->whereIn('voucher_type', ['referral_fee', 'referral_fee_pay'])->count());
        $this->seed(DiagDemoSeeder::class);
        $this->assertSame($n, $count());
        $sums = DB::table('ledger_lines')->where('business_id', $b->id)->selectRaw('sum(debit) as d, sum(credit) as c')->first();
        $this->assertSame((string) $sums->d, (string) $sums->c);

        $home = $this->actingAs($owner)->withSession([CurrentBusiness::SESSION_KEY => $b->id])->get(route('panel.home'))->assertOk()->assertDontSee(__('panel.dashboard.q_sale'))->assertDontSee('বিক্রি ও খরচ');

        foreach (['panel.diag_bills.index', 'panel.diag_tests.index', 'panel.diag_income.index'] as $route) {
            $home->assertSee(route($route), false);
            $this->get(route($route))->assertOk();
        }

        // After a rollback of the tables the vouchers of the first run stand: nothing is written a second time.
        DB::statement('truncate diag_tests cascade');
        $this->seed(DiagDemoSeeder::class);
        $this->assertSame([$n['vouchers'], 0], [$count()['vouchers'], $count()['diag_tests']]);
    }
}
