<?php

namespace App\Modules\EventCosts\Tests;

use App\Models\User;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\EventBookings\Database\Seeders\CateringDemoSeeder;
use App\Modules\EventCosts\Models\EventBuyRow;
use App\Modules\EventTeams\Models\EventTeam;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\Parties\Models\Party;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M68.04 The demo community centre also has costs and teams; again and after the tables were emptied without a second copy of a voucher or a name. Added by hand (batch 40). */
class EventCostDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_centre_has_costs(): void
    {
        User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);

        foreach ([1, 2, 3] as $time) {
            $time === 3 && DB::statement('truncate event_team_jobs, event_teams, event_hires, event_buy_rows');
            $this->seed(CateringDemoSeeder::class);
            $id = (string) CateringDemoSeeder::business()->id;
            $of = fn (string $model) => $model::query()->withoutGlobalScope('business')->where('business_id', $id);
            $this->assertSame([4, 2, 3], [$of(Voucher::class)->where('voucher_type', 'expense')->count(), $of(EventTeam::class)->count(), $of(EventBuyRow::class)->count()], "run $time");
            $this->assertSame(1, $of(Party::class)->where('name', 'হালিম বাবুর্চি (নমুনা)')->count());
        }
    }
}
