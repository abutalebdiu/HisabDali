<?php

namespace App\Modules\BigListings\Tests;

use App\Models\ProductCategory;
use App\Modules\BigListings\Models\BigListing;
use App\Modules\BigListings\Support\BigListings;
use App\Modules\Listings\Models\OnlineListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M15.14 The migrations go back and forth with rows in place, and take over what stood under "vehicles" before. Added by hand (batch 17). */
class BigMigrationTest extends TestCase
{
    use BigTestSetup;
    use RefreshDatabase;

    public function test_down_and_up_again_with_rows(): void
    {
        $listing = $this->inShop();
        $this->post(route('shop.big.viewing', $listing->slug), ['day' => '2026-12-24', 'time' => '11:00', 'name' => 'করিম মিয়া', 'mobile' => '01811223344'])->assertSessionHasNoErrors();
        $held = $this->draft(['name' => 'ফি বাকি']);
        $held->forceFill(['status' => 'live', 'hold_reason' => 'fee'])->save();
        $rice = $this->onSale('মিনিকেট চাল');
        $files = glob(app_path('Modules/BigListings/Database/Migrations/*.php'));

        foreach (array_reverse($files) as $file) {
            (require $file)->down();
        }
        $this->assertFalse(Schema::hasTable('big_listings') || Schema::hasColumn('online_listings', 'kind') || Schema::hasColumn('product_categories', 'is_big'));
        // One without rows to order is not left in the shop as goods.
        $this->assertSame('paused', DB::table('online_listings')->where('id', $listing->id)->value('status'));

        // A shop of the last batch: a car put online as ordinary goods, in the shop.
        DB::table('online_listings')->where('id', $rice->id)->update(['category_id' => ProductCategory::query()->where('key', 'vehicles')->value('id'), 'name' => 'পুরোনো কার']);

        foreach ($files as $file) {
            (require $file)->up();
        }
        $car = OnlineListing::query()->withoutGlobalScope('business')->findOrFail($rice->id);
        $big = BigListings::of($car);
        $this->assertSame(['big', 'pickup', 'other', 'fixed', 6800], [$car->kind, $car->sale_scope, $big->bigKind->key, $big->price_kind, $big->price_paisa]);
        $this->assertTrue($car->isOnSale() && $big->isRunning() && $big->item_id !== null);
        $this->assertSame(3, BigListing::query()->count());
        $this->visitor();
        $this->get(route('shop.show', $car->slug))->assertOk()->assertSee('পুরোনো কার')->assertDontSee(__('site.shop.add_to_cart'));
    }
}
