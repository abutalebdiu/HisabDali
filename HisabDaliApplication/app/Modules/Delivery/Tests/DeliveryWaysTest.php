<?php

namespace App\Modules\Delivery\Tests;

use App\Models\ProductCategory;
use App\Modules\Delivery\Database\Seeders\DeliveryClassSeeder;
use App\Modules\Delivery\Models\DeliveryClass;
use App\Modules\Delivery\Support\DeliveryClasses;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\DeliveryOptions;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Settings\ShopRules;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use App\Support\Site\ShopBag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M19.01 Kinds of goods decide how they reach the buyer. The seller is in Savar, Dhaka. Added by hand (batch 14). */
class DeliveryWaysTest extends TestCase
{
    use RefreshDatabase;
    use ShopOrderTestSetup {
        setUp as setUpShop;
    }

    protected function setUp(): void
    {
        $this->setUpShop();
        $this->seed(DeliveryClassSeeder::class);
        // The admin's sale areas (M15.13) wide open, so that only the kind of goods decides here.
        ShopRules::fake(['category_scope' => array_map(fn () => 'country', (array) ShopRules::get('category_scope')), 'door_code' => false]);
    }

    private function in(string $category, string $name): OnlineListing
    {
        return $this->makeListing($this->makeItem($name), ['category_id' => ProductCategory::query()->where('key', $category)->value('id')]);
    }

    private function why(array $listings, ?string $district): ?string
    {
        return DeliveryOptions::whyNoDelivery($this->business, $listings, $district);
    }

    private function change(string $key, array $data): void
    {
        $class = DeliveryClass::query()->where('key', $key)->sole();
        DeliveryClasses::save($class, $data + ['apart' => $class->apart]);
    }

    public function test_without_kinds_everything_goes_as_before(): void
    {
        DeliveryClass::query()->delete();
        DeliveryClasses::forget();
        $this->assertNull($this->why([$this->listing], 'sylhet'));
        $this->assertSame(['delivery', 'pickup'], array_keys(DeliveryOptions::for($this->business, $this->listing, 'sylhet')));
    }

    public function test_perishable_goods_stay_in_the_sellers_district(): void
    {
        $veg = $this->in('vegetables', 'লাল শাক');
        $this->assertNull($this->why([$veg], 'dhaka'));
        $this->assertNull($this->why([$veg], null));
        $this->assertSame('class_far', $this->why([$veg], 'sylhet'));
        $this->assertSame(['pickup'], array_keys(DeliveryOptions::for($this->business, $veg, 'sylhet')));

        // One such product keeps the whole order near.
        $this->assertNull($this->why([$this->listing], 'sylhet'));
        $this->assertSame('class_far', $this->why([$this->listing, $veg], 'sylhet'));

        // The product page says it and an order is refused.
        $this->visitor();
        $this->withSession(['locale' => 'bn'])->get(route('shop.show', $veg->slug).'?district=sylhet')->assertOk();
        try {
            SellerOrders::place($this->business, $this->data(5, ['lines' => [$this->line(5, $veg)], 'buyer' => ['name' => 'করিম', 'mobile' => '01712345678', 'district' => 'sylhet', 'upazila' => null, 'address' => 'বাসা ৫']]));
            $this->fail('Sent too far.');
        } catch (SellerOrderException $e) {
            $this->assertSame('no_delivery', $e->reason);
            $this->assertStringContainsString(__('seller_order.no_delivery.class_far'), $e->userMessage());
        }
    }

    public function test_a_sub_category_is_as_its_parent_until_it_has_its_own_kind(): void
    {
        $parent = ProductCategory::query()->where('key', 'vegetables')->sole();
        $child = ProductCategory::query()->create(['key' => 'potato', 'name_bn' => 'আলু', 'name_en' => 'Potato', 'parent_id' => $parent->id, 'sections' => ['shop'], 'sort' => 1]);
        $potato = $this->makeListing($this->makeItem('আলু'), ['category_id' => $child->id]);
        $this->assertSame('class_far', $this->why([$potato], 'sylhet'));
        DeliveryClasses::setCategories([(string) $child->id => (string) DeliveryClass::query()->where('key', 'normal')->value('id')]);
        $this->assertNull($this->why([$potato->refresh()], 'sylhet'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.delivery.categories_updated']);
    }

    public function test_pesticide_is_not_sent_and_never_with_food(): void
    {
        $poison = $this->in('pesticide', 'কীটনাশক');
        $rice = $this->in('rice_grain', 'চাল');
        $this->assertSame('class', $this->why([$poison], 'dhaka'));
        $this->assertSame('class', $this->why([$poison], null));

        // Once the admin allows sending, food still goes apart.
        $this->change('pesticide', ['own' => 'yes', 'courier' => 'no', 'other' => 'no', 'pickup' => true]);
        $this->assertNull($this->why([$poison], 'dhaka'));
        $this->assertNull($this->why([$rice], 'dhaka'));
        $this->assertSame('class_together', $this->why([$poison, $rice], 'dhaka'));
        $this->assertArrayHasKey('pickup', DeliveryOptions::for($this->business, [$poison, $rice], 'dhaka'));

        // Not to be fetched either: no way at all.
        $this->change('pesticide', ['own' => 'no', 'courier' => 'no', 'other' => 'no', 'pickup' => false]);
        $this->assertSame([], DeliveryOptions::for($this->business, $poison, 'dhaka'));
    }

    public function test_the_bag_and_the_checkout_follow(): void
    {
        $veg = $this->in('vegetables', 'লাল শাক');
        $this->visitor();
        $this->add('2', $veg);
        $bag = fn (string $district) => ShopBag::make([$this->bagKey($veg) => '2'], $district, null)['groups'];
        $this->assertSame(['delivery', 'pickup'], array_keys(array_values($bag('dhaka'))[0]['methods']));
        $this->assertSame(['pickup'], array_keys(array_values($bag('gazipur'))[0]['methods']));
        $this->post(route('shop.checkout.quote'), ['district' => 'gazipur', 'thana' => 'কালিয়াকৈর'])->assertOk()->assertDontSee(__('shop_order.methods.delivery'))->assertSee(__('shop_order.methods.pickup'));
        $order = $this->place(270);
        $this->assertSame('delivery', $order->parts()->sole()->method);
    }

    public function test_a_courier_may_not_take_perishable_goods(): void
    {
        $veg = $this->in('vegetables', 'লাল শাক');
        $order = SellerOrders::place($this->business, $this->data(5, ['lines' => [$this->line(5, $veg)]]));
        SellerOrders::accept($this->business, $order, $this->ownerId);
        $order = SellerOrders::pack($this->business, $order, $this->ownerId);
        $this->assertSame(['own', 'other'], DeliveryClasses::carriers($order));

        $this->backAs($this->owner);
        $this->post(route('panel.seller_orders.hand_over', $order), ['carrier_kind' => 'courier', 'carrier_name' => 'কুরিয়ার'])->assertRedirect();
        $this->assertSame(SellerOrder::PACKED, $order->refresh()->state);
        $this->post(route('panel.seller_orders.hand_over', $order), ['carrier_kind' => 'own'])->assertSessionHas('success');
        $this->assertSame(SellerOrder::HANDED_OVER, $order->refresh()->state);
    }

    public function test_a_heavy_order_is_too_much_for_a_courier(): void
    {
        $feed = $this->in('feed', 'গরুর খাদ্য');
        $packed = function (int $kg) use ($feed) {
            $order = SellerOrders::place($this->business, $this->data($kg, ['lines' => [$this->line($kg, $feed)]]));
            SellerOrders::accept($this->business, $order, $this->ownerId);

            return SellerOrders::pack($this->business, $order, $this->ownerId);
        };
        $this->assertContains('courier', DeliveryClasses::carriers($packed(30)));
        $order = $packed(31);
        $this->assertNotContains('courier', DeliveryClasses::carriers($order));
        try {
            DeliveryClasses::mustAllow($order, 'courier');
            $this->fail('Too heavy.');
        } catch (SellerOrderException $e) {
            $this->assertSame(['class_weight', '৩০'], [$e->reason, $e->values['max']]);
        }
    }

    public function test_the_seeder_keeps_what_the_admin_changed(): void
    {
        $this->change('perishable', ['own' => 'yes', 'courier' => 'near', 'other' => 'yes', 'pickup' => true]);
        DeliveryClasses::setCategories([(string) ProductCategory::query()->where('key', 'fruits')->value('id') => null]);
        $this->seed(DeliveryClassSeeder::class);
        $this->assertSame('near', DeliveryClass::query()->where('key', 'perishable')->value('courier'));
        $this->assertNull($this->why([$this->in('fruits', 'আম')], 'sylhet'));
        $this->assertDatabaseCount('delivery_classes', 7);
    }
}
