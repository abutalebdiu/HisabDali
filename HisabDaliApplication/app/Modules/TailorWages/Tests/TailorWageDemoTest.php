<?php

namespace App\Modules\TailorWages\Tests;

use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\ClothGoods\Database\Seeders\ClothShopDemoSeeder;
use App\Modules\EidSeasons\Models\EidDiscount;
use App\Modules\EidSeasons\Models\EidSeason;
use App\Modules\EidSeasons\Support\SeasonReport;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\Parties\Models\Party;
use App\Modules\TailorWages\Models\TailorWageLine;
use App\Modules\TailorWages\Models\TailorWagePayment;
use App\Modules\TailorWages\Models\TailorWageRate;
use App\Modules\TailorWages\Models\TailorWageRun;
use App\Modules\TailorWages\Support\WageBook;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M62.04, M62.05 The demo shop also has wages of two tailors and a season; again and after the tables were emptied without a second copy. Added by hand (batch 38). */
class TailorWageDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_shop_has_wages_and_a_season(): void
    {
        User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        $count = fn (string $model, string $shop) => $model::query()->withoutGlobalScope('business')->where('business_id', $shop)->count();

        foreach ([1, 2, 3] as $time) {
            // As after a rollback of these tables: the vouchers and the people are still there.
            $time === 3 && DB::statement('truncate tailor_wage_payments, tailor_wage_lines, tailor_wage_runs, tailor_wage_parts, tailor_wage_rates, eid_discounts, eid_seasons');
            $this->seed(ClothShopDemoSeeder::class);
            $shop = (string) ClothShopDemoSeeder::business()->id;
            $this->assertSame([1, 1, 2, 2], array_map(fn ($m) => $count($m, $shop), [TailorWageRun::class, TailorWagePayment::class, EidSeason::class, EidDiscount::class]), "run $time");
            $this->assertGreaterThan(2, $count(TailorWageRate::class, $shop));
            $this->assertGreaterThan(0, $count(TailorWageLine::class, $shop));
            $this->assertSame(2, Party::query()->withoutGlobalScope('business')->where('business_id', $shop)->where('name', 'like', '%দর্জি (নমুনা)')->count());
        }

        $this->assertNotSame([], WageBook::owed($shop));
        $season = EidSeason::query()->withoutGlobalScope('business')->where('name', 'ঈদ (নমুনা)')->sole();
        $this->assertSame('running', $season->state());
        $this->assertNotNull(SeasonReport::span($season));
        $this->assertSame(0, EidSeason::query()->withoutGlobalScope('business')->where('name', 'not like', '%নমুনা%')->count());
    }
}
