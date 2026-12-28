<?php

namespace App\Modules\BookGoods\Tests;

use App\Models\User;
use App\Models\Voucher;
use App\Modules\BookGoods\Database\Seeders\BookShopDemoSeeder;
use App\Modules\BookGoods\Models\BookGood;
use App\Modules\SmallGoods\Models\SmallKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The demo shop of books: made once, also when the seeder runs again or its tables were rolled back. Added by hand (batch 39). */
class BookShopDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_shop(): void
    {
        $owner = User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([\Database\Seeders\UnitSeeder::class, \App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder::class, \App\Modules\Categories\Database\Seeders\ProductCategorySeeder::class, \App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder::class, \App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder::class]);

        foreach ([1, 2] as $time) {
            $this->seed(BookShopDemoSeeder::class);
            $shop = BookShopDemoSeeder::business();
            $this->assertNotNull($shop);
            $this->assertSame([10, 1, 4], [DB::table('book_goods')->where('business_id', $shop->id)->count(), DB::table('book_goods')->where('business_id', $shop->id)->whereNotNull('newer_item_id')->count(), SmallKey::query()->withoutGlobalScope('business')->where('business_id', $shop->id)->count()], "run $time");
            $this->assertSame(0, DB::table('parties')->where('business_id', $shop->id)->where('name', 'not like', '%নমুনা%')->count());
            $sums = DB::table('ledger_lines')->where('business_id', $shop->id)->selectRaw('sum(debit) as d, sum(credit) as c')->first();
            $this->assertSame((string) $sums->d, (string) $sums->c);
        }

        // The first page of such a shop: its buttons and first steps.
        $this->actingAs($owner)->withSession(['business_id' => $shop->id])->get(route('panel.home'))->assertOk()->assertSee(route('panel.book_goods.create'))->assertSee(route('panel.small_goods.index'));

        $n = Voucher::query()->withoutGlobalScope('business')->where('business_id', $shop->id)->count();
        DB::table('small_keys')->delete();
        DB::table('book_goods')->delete();
        $this->seed(BookShopDemoSeeder::class);
        $this->assertSame($n, Voucher::query()->withoutGlobalScope('business')->where('business_id', $shop->id)->count());
        $this->assertSame(0, BookGood::query()->withoutGlobalScope('business')->count());
    }
}
