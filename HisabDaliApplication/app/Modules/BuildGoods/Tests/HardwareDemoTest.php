<?php

namespace App\Modules\BuildGoods\Tests;

use App\Models\User;
use App\Models\Voucher;
use App\Modules\BuildGoods\Database\Seeders\HardwareDemoSeeder;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\Parties\Models\Party;
use App\Modules\SiteCredits\Models\CustomerSite;
use App\Modules\SiteDeliveries\Models\SiteDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The demo shop of building materials: made once, also when the seeder runs again or its tables were rolled back. Added by hand (batch 38). */
class HardwareDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_shop(): void
    {
        User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([\Database\Seeders\UnitSeeder::class, \App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder::class, \App\Modules\Categories\Database\Seeders\ProductCategorySeeder::class, \App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder::class, \App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder::class]);

        foreach ([1, 2] as $time) {
            $this->seed(HardwareDemoSeeder::class);
            $shop = HardwareDemoSeeder::business();
            $this->assertNotNull($shop);
            $of = fn (string $model) => $model::query()->withoutGlobalScope('business')->where('business_id', $shop->id);
            $this->assertSame([5, 3, 2], [$of(BuildGood::class)->count(), $of(CustomerSite::class)->count(), $of(SiteDelivery::class)->count()], "run $time");
            $this->assertSame(0, $of(Party::class)->where('name', 'not like', '%নমুনা%')->count());
            $this->assertSame(0, $of(Party::class)->whereNotNull('mobile')->count());
            $sums = DB::table('ledger_lines')->where('business_id', $shop->id)->selectRaw('sum(debit) as d, sum(credit) as c')->first();
            $this->assertSame((string) $sums->d, (string) $sums->c);
            // Batch 39 (M64.04, M64.05): one price change in force, one coming; a quotation that waits, an order and one not taken.
            $this->assertSame(['applied', 'planned'], DB::table('price_changes')->where('business_id', $shop->id)->orderBy('state')->pluck('state')->all(), "run $time");
            $this->assertSame(['ordered', 'rejected', 'sent'], DB::table('quotations')->join('build_quotes', 'build_quotes.quotation_id', '=', 'quotations.id')->where('build_quotes.business_id', $shop->id)->orderBy('status')->pluck('status')->all(), "run $time");
        }

        $n = Voucher::query()->withoutGlobalScope('business')->where('business_id', $shop->id)->count();
        DB::table('site_deliveries')->delete();
        DB::table('customer_sites')->delete();
        DB::table('build_goods')->delete();
        DB::table('build_quotes')->delete();
        $this->seed(HardwareDemoSeeder::class);
        $this->assertSame($n, Voucher::query()->withoutGlobalScope('business')->where('business_id', $shop->id)->count());
        $this->assertSame(3, DB::table('quotations')->where('business_id', $shop->id)->count());
    }
}
