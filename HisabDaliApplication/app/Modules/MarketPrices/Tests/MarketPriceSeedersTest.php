<?php

namespace App\Modules\MarketPrices\Tests;

use App\Models\Crop;
use App\Models\User;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use App\Modules\Farm\Database\Seeders\FarmDemoSeeder;
use App\Modules\MarketPrices\Database\Seeders\MarketPriceDemoSeeder;
use App\Modules\MarketPrices\Database\Seeders\PriceSubjectSeeder;
use App\Modules\MarketPrices\Models\MarketPrice;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Models\PriceSubject;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M29.01 The first list of products, and the made-up rows of a local copy. */
class MarketPriceSeedersTest extends TestCase
{
    use MakesPlaces;
    use RefreshDatabase;

    public function test_the_seeders_run_twice_and_invent_no_price_outside_the_demo(): void
    {
        $this->seedPlace();
        $this->seed([UnitSeeder::class, CropSeeder::class, PriceSubjectSeeder::class]);
        $this->assertSame(Crop::query()->active()->count() + 3, PriceSubject::query()->count());
        $this->assertSame(0, MarketPrice::query()->count() + PriceMarket::query()->count());
        PriceSubject::query()->where('key', 'milk_cow')->delete();
        $this->seed(PriceSubjectSeeder::class);
        $this->assertFalse(PriceSubject::query()->where('key', 'milk_cow')->exists());

        User::factory()->create(['mobile' => '+88'.FarmDemoSeeder::OWNER_MOBILE]);
        $this->seed(MarketPriceDemoSeeder::class);
        $count = MarketPrice::query()->count();
        $this->assertGreaterThan(50, $count);
        $this->seed(MarketPriceDemoSeeder::class);
        $this->assertSame($count, MarketPrice::query()->count());
        $this->assertSame(0, PriceMarket::query()->where('name_bn', 'not like', '%(নমুনা)')->count());
        $this->assertSame(1, MarketPrice::query()->where('state', 'waiting')->count());
    }
}
