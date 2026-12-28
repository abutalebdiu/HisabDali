<?php

namespace App\Modules\MfsFloats\Tests;

use App\Models\User;
use App\Models\Voucher;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\MfsDays\Models\MfsDay;
use App\Modules\MfsEntries\Models\MfsEntry;
use App\Modules\MfsFloats\Database\Seeders\MfsAgentDemoSeeder;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\MfsFloats\Support\FloatBook;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The demo counter: made once, also when the seeder runs again or its tables were rolled back. Added by hand (batch 39). */
class MfsAgentDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_counter(): void
    {
        User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        $n = null;

        foreach ([1, 2] as $time) {
            $this->seed(MfsAgentDemoSeeder::class);
            $agent = MfsAgentDemoSeeder::business();
            $this->assertNotNull($agent);
            $of = fn (string $model) => $model::query()->withoutGlobalScope('business')->where('business_id', $agent->id);
            $this->assertSame([5, 1], [$of(MfsFloat::class)->count(), $of(MfsDay::class)->count()], "run $time");
            $this->assertGreaterThanOrEqual(15, $of(MfsEntry::class)->count());
            $this->assertSame($n ?? $of(Voucher::class)->count(), $n = $of(Voucher::class)->count(), 'nothing twice');
            $this->assertSame(0, $of(MfsFloat::class)->where('name', 'not like', '%নমুনা%')->count());
            $this->assertSame(1, collect(FloatBook::rows($agent))->where('is_low', true)->count(), 'one runs low');
            $sums = DB::table('ledger_lines')->where('business_id', $agent->id)->selectRaw('sum(debit) as d, sum(credit) as c')->first();
            $this->assertSame((string) $sums->d, (string) $sums->c);
        }

        foreach (['mfs_day_lines', 'mfs_days', 'recharge_loads', 'mfs_commissions', 'mfs_commission_rates', 'mfs_float_rules', 'mfs_entries', 'mfs_drawers', 'mfs_floats'] as $table) {
            DB::table($table)->delete();
        }
        $this->seed(MfsAgentDemoSeeder::class);
        $this->assertSame($n, Voucher::query()->withoutGlobalScope('business')->where('business_id', $agent->id)->count());
    }
}
