<?php

namespace App\Modules\PhoneGoods\Tests;

use App\Models\Voucher;
use App\Modules\PhoneGoods\Database\Seeders\PhoneShopDemoSeeder;
use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Warranties\Models\WarrantyClaim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The demo phone shop: made once, also when the seeder runs again. Added by hand (batch 38). */
class PhoneShopDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_shop(): void
    {
        \App\Models\User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([\Database\Seeders\UnitSeeder::class, \App\Modules\Categories\Database\Seeders\ProductCategorySeeder::class, \App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder::class, \App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder::class]);

        foreach ([1, 2] as $time) {
            $this->seed(PhoneShopDemoSeeder::class);
            $shop = PhoneShopDemoSeeder::business();
            $this->assertNotNull($shop);
            $of = fn (string $model) => $model::query()->withoutGlobalScope('business')->where('business_id', $shop->id);
            $this->assertSame(3, $of(PhoneGood::class)->whereHas('item', fn ($q) => $q->withoutGlobalScope('business')->where('name', 'like', '%(নমুনা)'))->count(), "run $time");
            $this->assertSame(1, $of(WarrantyClaim::class)->where('state', 'sent')->count());
            $this->assertSame(0, $of(SerialUnit::class)->where('number', 'not like', '00%')->count());
            $this->assertSame(1, $of(Voucher::class)->where('voucher_type', 'purchase')->where('notes', 'নমুনা')->where('voucher_date', now('Asia/Dhaka')->subDays(40)->toDateString())->count());
        }
    }
}
