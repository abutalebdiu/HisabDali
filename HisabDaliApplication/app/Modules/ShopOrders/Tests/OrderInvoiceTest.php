<?php

namespace App\Modules\ShopOrders\Tests;

use App\Models\Role;
use App\Models\User;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\PrintTemplates\Models\PrintTemplate;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\DeliveryRules;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\SellerOrders\Tests\SellerOrderTestSetup;
use App\Modules\ShopOrders\Models\ShopOrder;
use App\Modules\Vat\Models\VatRate;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M17.05 The invoice of one seller's part: a slip before the goods are sold,
 * the invoice with the sale's number after; the buyer's own only; the
 * seller's template, phone and VAT number; both languages; no cost.
 * Added by hand (batch 13).
 */
class OrderInvoiceTest extends TestCase
{
    use RefreshDatabase;
    use SellerOrderTestSetup;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSeller();
        DeliveryRules::save($this->business, ['sends' => true, 'widest_scope' => 'country', 'ready_hours' => 12, 'pickup' => true, 'pickup_place' => 'কলেজ রোড, সাভার'], $this->ownerId);
        $this->buyer = User::factory()->create();
    }

    /** @param array<string, mixed> $over */
    private function bought(array $over = [], bool $guest = false): SellerOrder
    {
        $data = $this->data(5, $over);
        $data['buyer']['user_id'] = $guest ? null : (string) $this->buyer->id;
        $part = SellerOrders::place($this->business, $data);
        $whole = new ShopOrder;
        $whole->forceFill([
            'number' => 'HD-261222-'.random_int(1000, 9999), 'client_key' => (string) Str::uuid(), 'buyer_user_id' => $guest ? null : $this->buyer->id, 'buyer_name' => $part->buyer_name, 'buyer_mobile' => $part->buyer_mobile,
            'sellers' => 1, 'items_paisa' => $part->items_paisa, 'vat_paisa' => $part->vat_paisa, 'delivery_paisa' => $part->delivery_paisa, 'total_paisa' => $part->total_paisa, 'placed_at' => now(),
        ])->save();
        $part->forceFill(['shop_order_id' => $whole->id])->save();

        return $part->refresh();
    }

    private function pickedUp(SellerOrder $part): SellerOrder
    {
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part, $this->ownerId);

        return SellerOrders::pickedUp($this->business, $part, (string) array_key_first(MoneyAccounts::options()), $this->ownerId);
    }

    private function url(SellerOrder $part): string
    {
        return route('shop.order.invoice', [$part->shopOrder->number, $part->number]);
    }

    public function test_before_it_is_sold_it_is_an_order_slip(): void
    {
        $part = $this->bought();
        $this->get(route('panel.seller_orders.invoice', $part))->assertOk()->assertSee('অর্ডারের কাগজ')
            ->assertSee(__('order_invoice.not_paid_invoice'))->assertSee('মসুর ডাল')->assertSee('৫ কেজি')->assertSee('৳৫৫০.০০')->assertSee('৳৫০.০০')->assertSee('৳৬০০.০০')
            ->assertSee(__('order_invoice.pay_on_delivery'))->assertSee('করিম মিয়া')->assertSee('কলেজ রোড')->assertSee('window.print()', false);
    }

    public function test_after_the_sale_it_is_the_invoice_with_the_sales_number_and_no_cost(): void
    {
        $part = $this->pickedUp($this->bought(['method' => 'pickup']));
        $page = $this->get(route('panel.seller_orders.invoice', $part))->assertOk()->assertSee('চালান')->assertDontSee(__('order_invoice.not_paid_invoice'));
        $page->assertSee(Display::digits((string) $part->sale->number))->assertSee(Display::digits((string) $part->number))->assertSee(Display::digits((string) $part->shopOrder->number));
        // ৳80 is what the lentils cost the seller: 5 kg = ৳400, profit ৳150.
        $page->assertDontSee('৳৮০.০০')->assertDontSee('৳৪০০.০০')->assertDontSee('৳১৫০.০০');

        // Sold without a sale in the books is not an invoice.
        $part->forceFill(['sale_voucher_id' => null])->save();
        $this->get(route('panel.seller_orders.invoice', $part))->assertOk()->assertSee(__('order_invoice.slip'));
    }

    public function test_the_buyer_sees_only_their_own(): void
    {
        $part = $this->bought();
        $this->get($this->url($part))->assertNotFound();
        $this->actingAs($this->buyer)->get($this->url($part))->assertOk()->assertSee('৳৬০০.০০');
        $other = $this->order(1);
        $this->get(route('shop.order.invoice', [$part->shopOrder->number, $other->number]))->assertNotFound();
        $this->actingAs(User::factory()->create())->get($this->url($part))->assertNotFound();
        auth()->logout();
        $this->get($this->url($part))->assertNotFound();
    }

    public function test_a_visitor_sees_the_one_placed_in_this_browser(): void
    {
        $part = $this->bought(guest: true);
        auth()->logout();
        $this->get($this->url($part))->assertNotFound();
        $this->withSession(['shop.orders' => [(string) $part->shop_order_id]])->get($this->url($part))->assertOk();
    }

    public function test_an_order_that_came_to_nothing_has_none(): void
    {
        $part = $this->bought();
        $this->actingAs($this->buyer);

        foreach (SellerOrder::LOST as $state) {
            $part->forceFill(['state' => $state])->save();
            $this->get($this->url($part))->assertNotFound();
        }
    }

    public function test_another_sellers_order_and_a_person_without_the_right_are_refused(): void
    {
        $part = $this->bought();
        Role::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('key', 'viewer')->firstOrFail()->syncPermissions([]);
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.seller_orders.invoice', $part))->assertForbidden();
        $this->seller();
        $this->get(route('panel.seller_orders.invoice', $part))->assertNotFound();
    }

    public function test_the_sellers_template_and_never_the_owners_own_mobile(): void
    {
        $part = $this->bought();
        $mobile = Display::digits($this->owner['user']->localMobile());
        $this->get(route('panel.seller_orders.invoice', $part))->assertOk()->assertDontSee($mobile);

        $template = new PrintTemplate;
        $template->forceFill(['business_id' => $this->business->id, 'name' => 'চালান', 'doc_type' => 'invoice', 'paper' => 'a5', 'language' => 'bn', 'business_name' => 'রহিম ট্রেডার্স লিমিটেড', 'address' => 'নিউ মার্কেট, সাভার',
            'phone' => '01999888777', 'footer_text' => 'আবার আসবেন', 'show_logo' => false, 'show_signature' => false, 'is_default' => true, 'active' => true])->save();
        $this->get(route('panel.seller_orders.invoice', $part))->assertOk()->assertSee('রহিম ট্রেডার্স লিমিটেড')->assertSee('নিউ মার্কেট, সাভার')->assertSee('০১৯৯৯৮৮৮৭৭৭')->assertSee('আবার আসবেন')->assertSee('paper-a5', false);
        $this->get(route('panel.seller_orders.invoice', [$part, 'paper' => 'thermal80']))->assertOk()->assertSee('<body class="paper-thermal80">', false);
    }

    public function test_vat_and_the_vat_number_only_with_vat_on(): void
    {
        $this->business->forceFill(['settings' => array_replace((array) $this->business->settings, ['bin' => '0001234560101'])])->save();
        $this->get(route('panel.seller_orders.invoice', $this->bought()))->assertOk()->assertDontSee('০০০১২৩৪৫৬০১০১');

        $this->vat(false);
        $this->get(route('panel.seller_orders.invoice', $this->bought()))->assertOk()->assertSee('০০০১২৩৪৫৬০১০১')->assertSee('৳৮২.৫০')->assertSee('৳৬৮২.৫০')->assertSee(__('order_invoice.not_tax_invoice'));

        // Prices with VAT inside: only told, once the sale has worked it out.
        $this->vat(true);
        $part = $this->pickedUp($this->bought(['method' => 'pickup']));
        $this->get(route('panel.seller_orders.invoice', $part))->assertOk()->assertSee('৳৭১.৭৪');
    }

    public function test_it_follows_the_language_of_the_page(): void
    {
        $part = $this->bought();
        $this->actingAs($this->buyer)->withSession(['locale' => 'en'])->get($this->url($part))->assertOk()
            ->assertSee('Order slip')->assertSee('৳600.00')->assertSee('To pay when you get the goods')->assertDontSee('অর্ডারের কাগজ');
    }

    private function vat(bool $inside): void
    {
        $rate = VatRate::query()->first() ?? VatRate::create(['name' => 'সাধারণ ১৫%', 'kind' => 'standard', 'percent' => 15, 'active' => true]);
        $this->business->forceFill(['settings' => array_replace((array) $this->business->settings, ['vat' => [
            'enabled' => true, 'registration' => 'registered', 'prices_include_vat' => $inside, 'purchase_vat' => true, 'default_rate_id' => (string) $rate->id,
        ]])])->save();
    }
}
