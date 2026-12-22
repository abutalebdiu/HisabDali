<?php

namespace App\Modules\Classifieds\Tests;

use App\Modules\BigListings\Tests\BigTestSetup;
use App\Modules\Classifieds\Database\Seeders\AdCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M80.04, M80.16 Both migrations go back and forth with ads and vehicles in the tables. Added by hand (batch 20). */
class PublicAdsMigrationTest extends TestCase
{
    use BigTestSetup;
    use LiveAds;
    use RefreshDatabase;

    public function test_down_and_up_again_with_rows_in_place(): void
    {
        $this->seed(AdCategorySeeder::class);
        $this->liveAd('ফ্রিজ', over: ['details' => ['litres' => '252']]);
        $listing = $this->inShop(['gear' => 'auto', 'cc' => '1500', 'past' => 'accident']);
        $indexes = fn () => DB::table('pg_indexes')->where('tablename', 'ads')->whereIn('indexname', ['ads_live_category_index', 'ads_live_district_index', 'ads_live_price_index', 'ads_live_user_index', 'ads_market_index', 'ads_details_index'])->count();
        $ads = require base_path('app/Modules/Classifieds/Database/Migrations/2026_12_25_102000_index_the_public_list_of_ads.php');
        $big = require base_path('app/Modules/BigListings/Database/Migrations/2026_12_25_102100_add_gear_cc_and_past_to_big_listings.php');
        $this->assertSame(6, $indexes());

        $ads->down();
        $big->down();
        $this->assertSame(0, $indexes());
        $this->assertFalse(Schema::hasColumn('big_listings', 'gear'));
        $big->up();
        $ads->up();
        $this->assertSame(6, $indexes());
        $this->assertNull($this->big($listing)->gear);
    }
}
