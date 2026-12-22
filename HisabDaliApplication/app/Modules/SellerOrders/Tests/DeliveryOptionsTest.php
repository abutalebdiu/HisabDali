<?php

namespace App\Modules\SellerOrders\Tests;

use App\Models\ProductCategory;
use App\Modules\Delivery\Database\Seeders\DeliveryClassSeeder;
use App\Modules\Delivery\Support\DeliveryClasses;
use App\Modules\SellerOrders\Models\SellerDeliveryRule;
use App\Modules\SellerOrders\Support\DeliveryOptions;
use App\Modules\SellerOrders\Support\DeliveryRules;
use App\Modules\Sellers\Models\SellerStore;
use App\Modules\Settings\ShopRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M15.06 The page and what a buyer is offered. The seller is in Savar, Dhaka; charges ৳50 / ৳100 / ৳150. Added by hand (batch 12). */
class DeliveryOptionsTest extends TestCase
{
    use RefreshDatabase;
    use SellerOrderTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSeller();
    }

    private function form(array $over = []): array
    {
        return array_replace(['sends' => '1', 'widest_scope' => 'country', 'ready_hours' => '24', 'pickup' => '1', 'pickup_place' => 'কলেজ রোড, সাভার'], $over);
    }

    private function saveRules(array $over = []): void
    {
        DeliveryRules::save($this->business, array_replace(['sends' => true, 'widest_scope' => 'country', 'ready_hours' => 24, 'pickup' => false], $over), $this->ownerId);
    }

    private function delivery(?string $district, int $subtotal = 10000, ?string $upazila = null): ?array
    {
        return DeliveryOptions::for($this->business, $this->listing->refresh(), $district, $upazila, $subtotal)['delivery'] ?? null;
    }

    public function test_a_seller_who_never_saved_the_page_uses_the_hisabdali_charges(): void
    {
        $this->assertSame(['district', 5000], [$this->delivery('dhaka')['tier'], $this->delivery('dhaka')['charge_paisa']]);
        $this->assertSame(['division', 10000], [$this->delivery('gazipur')['tier'], $this->delivery('gazipur')['charge_paisa']]);
        $this->assertSame(['country', 15000], [$this->delivery('sylhet')['tier'], $this->delivery('sylhet')['charge_paisa']]);
        $this->assertTrue($this->delivery(null)['needs_place']);
        $this->assertNull($this->delivery(null)['charge_paisa']);
    }

    public function test_the_page_is_saved_with_bangla_digits_and_keeps_the_store_page_in_step(): void
    {
        (new SellerStore)->forceFill(['business_id' => $this->business->id, 'name' => 'রহিম স্টোর', 'slug' => 'rahim-store', 'district' => 'dhaka', 'upazila' => 'সাভার', 'has_pickup' => false])->save();
        $this->get(route('panel.seller_delivery.edit'))->assertOk()->assertSee(__('seller_delivery_rules.charge_shop', ['amount' => '৫০']));

        $this->put(route('panel.seller_delivery.update'), $this->form(['ready_hours' => '৪৮', 'free_from' => '২০০০', 'not_served' => ['sylhet', 'sylhet'], 'pickup_days' => ['sat'], 'pickup_opens' => '০৯:০০', 'pickup_closes' => '২১:০০']))
            ->assertSessionHasNoErrors()->assertRedirect(route('panel.seller_delivery.edit'));

        $rule = SellerDeliveryRule::query()->sole();
        $this->assertSame([48, 2000, ['sylhet'], '09:00', true], [$rule->ready_hours, $rule->free_from, $rule->not_served, $rule->pickup_opens, $rule->pickup]);
        $this->assertTrue(SellerStore::query()->sole()->has_pickup);
        $this->assertDatabaseHas('audit_logs', ['event' => 'commerce.seller.delivery.updated']);

        // Switched off on the store page: this page and the buyer follow.
        SellerStore::query()->update(['has_pickup' => false]);
        $this->assertFalse(DeliveryRules::for($this->business)->pickup);
        $this->assertArrayNotHasKey('pickup', DeliveryOptions::for($this->business, $this->listing, 'dhaka'));
    }

    public function test_an_own_charge_may_only_be_lower(): void
    {
        $this->put(route('panel.seller_delivery.update'), $this->form(['charge_district' => '৬০']))->assertSessionHasErrors('charge_district');
        $this->put(route('panel.seller_delivery.update'), $this->form(['charge_district' => '৩০', 'charge_country' => '0']))->assertSessionHasNoErrors();
        $this->assertSame(3000, $this->delivery('dhaka')['charge_paisa']);
        $this->assertSame(10000, $this->delivery('gazipur')['charge_paisa']);
        $this->assertSame(0, $this->delivery('sylhet')['charge_paisa']);

        // The admin lowers the charge later: never more than that.
        ShopRules::fake(['charges' => ['district' => 20]]);
        $this->assertSame(2000, $this->delivery('dhaka')['charge_paisa']);
    }

    public function test_only_places_the_shop_and_the_product_reach_get_delivery(): void
    {
        $this->saveRules(['widest_scope' => 'division', 'not_served' => ['gazipur']]);
        $this->assertNotNull($this->delivery('tangail'));
        $this->assertNull($this->delivery('sylhet'));
        $this->assertNull($this->delivery('gazipur'));
        $this->assertSame('area', DeliveryOptions::whyNoDelivery($this->business, [$this->listing], 'sylhet'));
        $this->assertSame('not_served', DeliveryOptions::whyNoDelivery($this->business, [$this->listing], 'gazipur'));

        $this->listing->forceFill(['sale_scope' => 'district'])->save();
        $this->assertNull($this->delivery('tangail'));
        $this->assertSame('listing', DeliveryOptions::whyNoDelivery($this->business, [$this->listing], 'tangail'));
        $this->assertNotNull($this->delivery('dhaka'));

        $this->saveRules(['sends' => false, 'pickup' => true]);
        $this->assertSame(['pickup'], array_keys(DeliveryOptions::for($this->business, $this->listing, 'dhaka')));
    }

    public function test_a_shop_only_product_can_only_be_picked_up(): void
    {
        $this->listing->forceFill(['sale_scope' => 'pickup'])->save();
        $this->assertSame([], DeliveryOptions::for($this->business, $this->listing, 'dhaka'));

        $this->saveRules(['pickup' => true, 'pickup_place' => 'কলেজ রোড', 'pickup_days' => ['sat', 'sun']]);
        $options = DeliveryOptions::for($this->business, $this->listing, 'sylhet');
        $this->assertSame(['pickup'], array_keys($options));
        $this->assertSame([0, 'কলেজ রোড', ['sat', 'sun']], [$options['pickup']['charge_paisa'], $options['pickup']['place'], $options['pickup']['days']]);
    }

    public function test_free_delivery_of_the_admin_or_the_seller_and_the_charge_per_product(): void
    {
        ShopRules::fake(['free_enabled' => true, 'free_min' => 1000]);
        $this->assertSame([0, 'shop'], [$this->delivery('dhaka', 100000)['charge_paisa'], $this->delivery('dhaka', 100000)['free_by']]);
        $this->assertSame(5000, $this->delivery('dhaka', 99999)['charge_paisa']);

        $this->saveRules(['free_from' => 500]);
        $free = $this->delivery('dhaka', 50000);
        $this->assertSame([0, 'seller', 5000], [$free['charge_paisa'], $free['free_by'], $free['full_paisa']]);

        ShopRules::fake(['basis' => 'item', 'free_enabled' => false]);
        $this->saveRules();
        $two = DeliveryOptions::for($this->business, [$this->listing, $this->listing], 'dhaka');
        $this->assertSame(10000, $two['delivery']['charge_paisa']);
    }

    public function test_the_same_upazila_has_its_own_charge_when_the_admin_switched_it_on(): void
    {
        ShopRules::fake(['upazila_enabled' => true, 'charges' => ['upazila' => 30]]);
        $this->assertSame(['upazila', 3000], [$this->delivery('dhaka', 100, 'সাভার')['tier'], $this->delivery('dhaka', 100, 'সাভার')['charge_paisa']]);
        $this->assertSame('district', $this->delivery('dhaka', 100, 'ধামরাই')['tier']);
        $this->saveRules(['charge_upazila' => 10]);
        $this->assertSame(1000, $this->delivery('dhaka', 100, 'Savar')['charge_paisa']);
    }

    /** M19.01 The kind of goods is asked last, after the shop's own places and the product's own scope (batch 14). */
    public function test_the_kind_of_goods_can_keep_a_product_near(): void
    {
        $this->seed(DeliveryClassSeeder::class);
        $this->assertNotNull($this->delivery('sylhet'));
        $this->listing->forceFill(['category_id' => ProductCategory::query()->where('key', 'vegetables')->value('id')])->save();
        DeliveryClasses::forget();
        $this->assertNotNull($this->delivery('dhaka'));
        $this->assertNull($this->delivery('sylhet'));
        $this->assertSame('class_far', DeliveryOptions::whyNoDelivery($this->business, [$this->listing], 'sylhet'));

        $this->saveRules(['widest_scope' => 'district']);
        $this->assertSame('area', DeliveryOptions::whyNoDelivery($this->business, [$this->listing], 'sylhet'));
    }

    public function test_the_form_refuses_what_would_leave_nobody_able_to_order(): void
    {
        $this->put(route('panel.seller_delivery.update'), $this->form(['sends' => '', 'pickup' => '']))->assertSessionHasErrors('sends');
        $this->put(route('panel.seller_delivery.update'), $this->form(['not_served' => ['dhaka']]))->assertSessionHasErrors('not_served');
        $this->put(route('panel.seller_delivery.update'), $this->form(['pickup_place' => '']))->assertSessionHasErrors('pickup_place');
        $this->put(route('panel.seller_delivery.update'), $this->form(['pickup_opens' => '০৯:০০', 'pickup_closes' => '09:00']))->assertSessionHasErrors('pickup_closes');
        $this->put(route('panel.seller_delivery.update'), $this->form(['ready_hours' => '400', 'widest_scope' => 'pickup']))->assertSessionHasErrors(['ready_hours', 'widest_scope']);
        $this->assertSame(0, SellerDeliveryRule::query()->count());
    }

    public function test_only_people_with_the_key_change_the_page(): void
    {
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.seller_delivery.edit'))->assertOk();
        $this->put(route('panel.seller_delivery.update'), $this->form())->assertForbidden();
    }
}
