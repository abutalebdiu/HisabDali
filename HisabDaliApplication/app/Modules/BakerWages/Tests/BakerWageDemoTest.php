<?php

namespace App\Modules\BakerWages\Tests;

use App\Models\User;
use App\Modules\BakeGoods\Database\Seeders\BakeryDemoSeeder;
use App\Modules\BakerWages\Models\BakerWageLine;
use App\Modules\BakerWages\Models\BakerWagePayment;
use App\Modules\BakerWages\Models\BakerWageRate;
use App\Modules\BakerWages\Models\BakerWageRun;
use App\Modules\BakerWages\Support\WageBook;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\Parties\Models\Party;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M67.05 The demo bakery also has two makers with wages; again and after the tables were emptied without a second copy. Added by hand (batch 40). */
class BakerWageDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_bakery_has_wages(): void
    {
        User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        $count = fn (string $model, string $shop) => $model::query()->withoutGlobalScope('business')->where('business_id', $shop)->count();

        foreach ([1, 2, 3] as $time) {
            // As after a rollback of these tables: the vouchers and the people are still there.
            $time === 3 && DB::statement('truncate baker_wage_payments, baker_wage_lines, baker_wage_runs, baker_wage_shares, baker_wage_rates');
            $this->seed(BakeryDemoSeeder::class);
            $shop = (string) BakeryDemoSeeder::business()->id;
            $this->assertSame(2, $count(BakerWageRate::class, $shop), "run $time");
            $this->assertSame([1, 1], [$count(BakerWageRun::class, $shop), $count(BakerWagePayment::class, $shop)], "run $time");
            $this->assertGreaterThan(0, $count(BakerWageLine::class, $shop));
            $this->assertSame(2, Party::query()->withoutGlobalScope('business')->where('business_id', $shop)->where('name', 'like', '%কারিগর (নমুনা)')->count());
        }

        $this->assertNotSame([], WageBook::owed($shop));
    }
}
