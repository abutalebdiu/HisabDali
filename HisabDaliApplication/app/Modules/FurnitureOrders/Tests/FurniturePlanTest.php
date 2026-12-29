<?php

namespace App\Modules\FurnitureOrders\Tests;

use App\Models\Membership;
use App\Models\Voucher;
use App\Modules\FurnitureGoods\Models\FurnitureGood;
use App\Modules\FurnitureOrders\Database\Seeders\FurnitureOrderDemo;
use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\FurnitureOrders\Support\FurnitureMoney;
use App\Modules\FurnitureOrders\Support\OrderBook;
use App\Modules\Instalments\Support\InstalmentBook;
use App\Modules\Items\Models\Item;
use App\Modules\Notifications\Models\Notification;
use App\Modules\SalePlans\Models\SalePlan;
use App\Modules\SalePlans\Support\PlanMoney;
use App\Modules\SalePlans\Support\PlanNews;
use App\Modules\SalePlans\Support\PlanReport;
use App\Modules\SalePlans\Support\PlanShop;
use App\Modules\SalePlans\Support\SalePlans;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M71.04 Instalments of a furniture workshop: only its own keys, no word of phones, on the bill of an order and on goods of the showroom. Added by hand (batch 42). */
class FurniturePlanTest extends TestCase
{
    use OrderSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOrders();
    }

    /** A service stands for a finished piece: no stock is needed for it here. */
    private function sofa(): Item
    {
        $item = new Item(['item_type' => 'service', 'track_stock' => false, 'name' => 'শোরুমের সোফা', 'category_id' => DB::table('product_categories')->where('key', 'other')->value('id'), 'base_unit_id' => DB::table('units')->where('key', 'piece')->value('id')]);
        $item->forceFill(['business_id' => $this->shop->getKey()])->save();

        return $item;
    }

    public function test_the_rest_of_an_order_by_instalments(): void
    {
        $order = $this->order(['amount' => '20000']);
        FurnitureMoney::bill($order, $this->form(['delivered' => true]), $this->by);
        $sale = (string) $order->fresh()->voucher_id;
        $this->only(['commerce.furniture.order.view', 'commerce.furniture.money.view', 'commerce.furniture.money.take', 'commerce.furniture.plan.view', 'commerce.furniture.plan.manage', 'core.report.report.view', 'core.report.report.export']);
        $this->clean($this->get(route('panel.furniture_orders.show', $order)))->assertSee('বাকি কিস্তিতে নিন');
        $page = $this->clean($this->get(route('panel.sale_plans.create', ['sale' => $sale])));
        $this->assertStringNotContainsString('IMEI', (string) $page->getContent());
        $data = ['form_key' => (string) Str::uuid(), 'sale_id' => $sale, 'freq' => 'monthly', 'rows' => [['due_on' => '2027-02-16', 'amount' => '১৫০০০'], ['due_on' => '2027-03-16', 'amount' => '১৫,০০০']]];
        $this->post(route('panel.sale_plans.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('panel.sale_plans.store'), $data)->assertRedirect();
        $plan = SalePlan::query()->sole();
        $this->clean($this->get(route('panel.sale_plans.show', $plan)));
        $this->clean($this->get(route('panel.sale_plans.card', $plan)));
        $this->clean($this->get(route('panel.sale_plans.index')));
        $this->clean($this->get(route('panel.furniture_orders.show', $order)))->assertSee(route('panel.sale_plans.show', $plan), false)->assertDontSee('name="paid"', false);
        $this->post(route('panel.sale_plans.pay', $plan), ['form_key' => (string) Str::uuid(), 'amount' => '১৫০০০', 'account_id' => $this->cash])->assertSessionHasNoErrors();
        // Both pages and the books say the same.
        $this->assertSame([5000000, 3500000, 1500000, 0], $this->sums($order));
        $this->assertSame(1500000, $this->owed());
        $this->assertBooks();
        $this->assertSame(1500000, (int) OrderBook::owing($this->shop)->sum('due'));

        // Its own line in the list of reports, the audit log and the notice.
        $this->clean($this->get(route('panel.sale_plans.report')));
        $this->get(route('panel.sale_plans.figures', ['export' => 'xlsx']))->assertOk();
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'commerce.furniture.plan.created')->count());
        $this->clock('2027-03-16 09:00');
        CurrentBusiness::set($this->shop->fresh(), Membership::withoutGlobalScopes()->where('business_id', $this->shop->id)->where('user_id', $this->owner->id)->firstOrFail());
        $this->assertCount(1, array_filter(InstalmentBook::open(), fn (array $i) => $i['kind'] === 'sold' && $i['pay_url'] !== null));
        $this->assertSame(1, PlanNews::run());
        // The owner and the helper, once each.
        $this->assertSame([0, 2], [Notification::query()->where('type', 'phone_shop.plan_due')->count(), Notification::query()->where('type', 'furniture.plan_due')->where('channel', Notification::IN_APP)->count()]);

        // Money taken on the page of the order: the plan follows.
        FurnitureMoney::take($order->fresh(), $this->form(['amount' => '5000']), $this->by);
        $this->assertSame(1000000, PlanMoney::of([$plan->fresh(['sale', 'rows'])])[(string) $plan->id]['open']);
        FurnitureMoney::take($order->fresh(), $this->form(['amount' => '10000']), $this->by);
        $this->assertSame(SalePlan::DONE, $plan->fresh()->state);

        // The bill is taken back: the plan ends, and all money that came, by instalments too, stands as an advance.
        Vouchers::reverse(Voucher::query()->findOrFail($sale), 'ভুল করে বিল করা হয়েছে', $this->by);
        $this->assertSame(SalePlan::ENDED, $plan->fresh()->state);
        $this->assertSame(5000000, FurnitureMoney::figures($order->fresh())['free']);
        $this->assertBooks();
    }

    public function test_a_piece_of_the_showroom_by_instalments_without_a_word_of_phones(): void
    {
        $sofa = $this->sofa();

        if (class_exists(FurnitureGood::class)) {
            $this->assertArrayHasKey((string) $sofa->id, PlanShop::goods($this->shop));
        }

        foreach (['bn', 'en'] as $locale) {
            $this->owner->forceFill(['locale' => $locale])->save();
            app()->setLocale($locale);
            $page = (string) $this->clean($this->get(route('panel.sale_plans.create', ['item' => (string) $sofa->id])))->getContent();
            $this->assertStringNotContainsString('IMEI', $page);
            $this->assertStringNotContainsString('[number]', $page);
            $this->assertMatchesRegularExpression('/value="'.$sofa->id.'"\s+selected/', $page);
        }

        $data = ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->hasan->id, 'items' => [['item_id' => '', 'price' => '100', 'qty' => '1']], 'rows' => [['due_on' => '2027-02-16', 'amount' => '100']]];
        $this->post(route('panel.sale_plans.store'), $data)->assertSessionHasErrors(['items.0.item_id' => __('sale_plans.errors.goods')]);
        $this->post(route('panel.sale_plans.store'), ['items' => [['item_id' => (string) $sofa->id, 'price' => '30000', 'qty' => '1']], 'down' => '10000', 'account_id' => $this->cash, 'rows' => [['due_on' => '2027-02-16', 'amount' => '20000']]] + $data)->assertSessionHasNoErrors();
        $this->assertSame(1, SalePlan::query()->count());
        $this->assertSame(2000000, $this->owed());
        $this->clean($this->get(route('panel.sales.show', SalePlan::query()->sole()->voucher_id)));
    }

    public function test_each_shop_with_its_own_keys(): void
    {
        $this->only(['commerce.phone_shop.plan.view', 'commerce.phone_shop.plan.manage']);
        $this->get(route('panel.sale_plans.index'))->assertForbidden();
        $this->only(['commerce.furniture.plan.view']);
        $this->get(route('panel.sale_plans.index'))->assertOk();
        $this->get(route('panel.sale_plans.create'))->assertForbidden();

        // A phone shop is as before: the key of a furniture workshop opens nothing there.
        $this->modules(['M71'], false);
        $this->modules(['M63']);
        $this->get(route('panel.sale_plans.index'))->assertForbidden();
        $this->only(['commerce.phone_shop.plan.view', 'commerce.phone_shop.plan.manage']);
        $this->get(route('panel.sale_plans.create'))->assertOk()->assertSee('IMEI');
        $this->assertSame([PlanReport::REPORT, 'commerce.phone_shop'], ['commerce.phone_shop.sale_plans', PlanShop::key($this->shop->fresh())]);
        $this->modules(['M63'], false);
        $this->get(route('panel.sale_plans.index'))->assertRedirect(route('panel.home'));
        $this->assertSame(0, SalePlans::query($this->shop)->count());
    }

    public function test_the_demo_fills_once(): void
    {
        FurnitureOrderDemo::fill($this->shop, $this->by);
        FurnitureOrderDemo::fill($this->shop, $this->by);
        $this->assertSame(['orders' => 4, 'plans' => 1], FurnitureOrderDemo::count($this->shop));
        $this->assertEqualsCanonicalizing(['quote', 'making', 'ready', 'delivered'], FurnitureOrder::query()->pluck('state')->all());
        $this->assertSame('2027-01-16 11:00', now('Asia/Dhaka')->format('Y-m-d H:i'));
        $this->assertBooks();
    }
}
