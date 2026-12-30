<?php

namespace App\Modules\ModuleRegistry\Tests;

use App\Modules\Cod\Models\CodRecord;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\BusinessModules;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Tests\SellerOrderTestSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M31.03 The online shop (M15) of a business with goods on sale and an order that is not over. Added by hand (batch 49). */
class ModuleWithOrdersTest extends TestCase
{
    use RefreshDatabase;
    use SellerOrderTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlatformModuleSeeder::class);
        ModuleCatalog::flush();
        $this->setUpSeller();
    }

    public function test_the_shop_does_not_go_while_a_buyer_waits_and_then_the_goods_go_at_once(): void
    {
        $order = $this->order(2);
        $slug = (string) $this->listing->slug;
        $this->assertNotNull(PublicListings::find($slug));
        $this->assertSame(1, BusinessModules::state($this->business->fresh(), 'M15')['held']);

        $this->get(route('panel.modules.index'))->assertOk()->assertSee('১টা কাজ এখনো শেষ হয়নি')->assertDontSee(route('panel.modules.ask', 'M15'));
        $this->get(route('panel.modules.ask', 'M15'))->assertRedirect(route('panel.modules.index'))->assertSessionHas('error');
        $this->put(route('panel.modules.update', 'M15'), ['on' => '0'])->assertSessionHas('error');
        $this->assertSame('held', BusinessModules::switch($this->business->fresh(), 'M15', false)['why']);

        SellerOrder::query()->withoutGlobalScope('business')->whereKey($order->getKey())->update(['state' => SellerOrder::CANCELLED]);
        $this->assertContains((string) $this->business->id, PublicListings::sellerIds());

        // The order is over, but the money with the courier, a fee owed to HisabDali and an open return are not.
        $cod = CodRecord::query()->withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->first() ?? new CodRecord;
        $cod->forceFill(['seller_order_id' => $order->getKey(), 'business_id' => $this->business->id, 'state' => CodRecord::CARRIED, 'carrier_kind' => 'courier', 'amount_paisa' => 5000, 'since' => now()])->save();
        SellerLedger::adjust($this->business, 1200, 'পরীক্ষার ফি', null);
        $this->assertSame(2, BusinessModules::state($this->business->fresh(), 'M15')['held']);
        $this->put(route('panel.modules.update', 'M15'), ['on' => '0'])->assertSessionHas('error');
        $cod->forceFill(['state' => CodRecord::RECEIVED, 'received_paisa' => 5000])->save();
        SellerLedger::adjust($this->business, -1200, 'পরীক্ষার ফি', null);

        $this->put(route('panel.modules.update', 'M15'), ['on' => '0'])->assertSessionHas('success');
        $this->assertNull(PublicListings::find($slug));
        $this->assertNotContains((string) $this->business->id, PublicListings::sellerIds());

        // On again: everything is as before, without a new application.
        $this->put(route('panel.modules.update', 'M15'), ['on' => '1', 'confirm_dependencies' => '1'])->assertSessionHas('success');
        $this->assertNotNull(PublicListings::find($slug));
    }
}
