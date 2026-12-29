<?php

namespace App\Modules\ChamberFees\Tests;

use App\Models\User;
use App\Modules\ChamberFees\Database\Seeders\ChamberDemoSeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M76 The demo chamber: twice the same, also after its tables were emptied; no patient, no SMS, books that agree, the first page. Added by hand (batch 44). */
class ChamberDemoTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = ['schedules', 'chamber_serials', 'chamber_fee_rates', 'chamber_fees', 'chamber_patients', 'chamber_messages', 'mosque_staff', 'parties', 'vouchers'];

    public function test_the_demo_chamber(): void
    {
        Http::preventStrayRequests();
        $owner = User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        $this->seed(ChamberDemoSeeder::class);
        $b = ChamberDemoSeeder::business();
        $this->assertNotNull($b);
        $this->assertNotContains('M79', $b->enabledModules());
        $count = fn () => array_combine(self::TABLES, array_map(fn (string $t) => DB::table($t)->where('business_id', $b->id)->count(), self::TABLES));
        $n = $count();
        $this->assertSame([2, 3, 0, 0, 1, 1], [$n['schedules'], $n['chamber_fee_rates'], $n['chamber_patients'], $n['chamber_messages'], $n['mosque_staff'], $n['parties']]);
        $this->assertGreaterThan(40, $n['chamber_serials']);
        $this->seed(ChamberDemoSeeder::class);
        $this->assertSame($n, $count());
        $sums = DB::table('ledger_lines')->where('business_id', $b->id)->selectRaw('sum(debit) as d, sum(credit) as c')->first();
        $this->assertSame((string) $sums->d, (string) $sums->c);
        $this->assertSame(['নমুনা সহকারী শফিক'], DB::table('parties')->where('business_id', $b->id)->pluck('name')->all());

        $home = $this->actingAs($owner)->withSession([CurrentBusiness::SESSION_KEY => $b->id])->get(route('panel.home'))->assertOk()->assertDontSee(__('panel.dashboard.q_sale'))->assertDontSee('বিক্রি ও খরচ');

        foreach (['panel.chamber_serials.index', 'panel.chamber_fees.index', 'panel.chamber_income.index'] as $route) {
            $home->assertSee(route($route), false);
        }

        // All first steps are done.
        $home->assertSee('width: 100%', false);

        // After a rollback of the tables the vouchers of the first run stand: nothing is written a second time.
        DB::statement('truncate chamber_serials, chamber_fee_rates cascade');
        DB::table('schedules')->where('business_id', $b->id)->delete();
        $this->seed(ChamberDemoSeeder::class);
        $this->assertSame([$n['vouchers'], 0], [$count()['vouchers'], $count()['chamber_serials']]);
    }
}
