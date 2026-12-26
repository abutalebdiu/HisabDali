<?php

namespace App\Modules\ClothGoods\Tests;

use App\Models\Voucher;
use App\Modules\ClothGoods\Database\Seeders\ClothShopDemoSeeder;
use App\Modules\ClothGoods\Models\ClothGood;
use App\Modules\ClothGoods\Models\ClothVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The demo shop of clothes: made once, also when the seeder runs again. Added by hand (batch 37). */
class ClothShopDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_shop(): void
    {
        \App\Models\User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([\Database\Seeders\UnitSeeder::class, \App\Modules\Categories\Database\Seeders\ProductCategorySeeder::class, \App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder::class, \App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder::class]);

        foreach ([1, 2] as $time) {
            $this->seed(ClothShopDemoSeeder::class);
            $shop = ClothShopDemoSeeder::business();
            $this->assertNotNull($shop);
            $this->assertSame(2, ClothGood::query()->withoutGlobalScope('business')->where('business_id', $shop->id)->count(), "run $time");
            $this->assertSame(21, ClothVariant::query()->withoutGlobalScope('business')->where('business_id', $shop->id)->count());
            $this->assertSame(0, \App\Modules\ClothGoods\Models\ClothGood::query()->withoutGlobalScope('business')->where('business_id', $shop->id)->where('name', 'not like', '%নমুনা%')->count());
            $this->assertSame(1, Voucher::query()->withoutGlobalScope('business')->where('business_id', $shop->id)->where('voucher_type', 'sale')->where('notes', 'নমুনা')->where('voucher_date', now('Asia/Dhaka')->subDays(3)->toDateString())->count());
        }
    }
}
