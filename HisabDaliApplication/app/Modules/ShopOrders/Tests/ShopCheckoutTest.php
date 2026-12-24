<?php

namespace App\Modules\ShopOrders\Tests;

use App\Models\User;
use App\Models\Voucher;
use App\Modules\Addresses\Models\UserAddress;
use App\Modules\BuyerEntries\Support\BuyerEntries;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\Notifications\Models\Notification;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Settings\ShopRules;
use App\Modules\ShopOrders\Models\CartLine;
use App\Modules\ShopOrders\Models\ShopOrder;
use App\Modules\Stock\Support\Stores;
use App\Support\Site\ShopCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M17.01, M17.02 From the shop to a placed order: lentils at ৳110 a kg from Savar, delivery in the district ৳50. Added by hand (batch 13). */
class ShopCheckoutTest extends TestCase
{
    use RefreshDatabase;
    use ShopOrderTestSetup;

    public function test_the_whole_way_from_the_shop_page_to_the_sellers_books(): void
    {
        // A visitor finds the product, puts it in the bag and orders without an account.
        $this->visitor();
        $this->get(route('shop.show', $this->listing->slug))->assertOk()->assertSee('মসুর ডাল');
        $this->add('৫');
        $this->get(route('shop.cart'))->assertOk()->assertSee('মসুর ডাল')->assertSee('৳৫৫০')->assertSee(route('shop.checkout'), false);
        $this->get(route('shop.checkout'))->assertOk()->assertSee(__('shop_order.guest'))->assertSee(__('shop_order.methods.pickup'))->assertDontSee('bKash');
        $this->post(route('shop.checkout.quote'), ['district' => 'dhaka', 'thana' => 'ধামরাই'])->assertOk()->assertSee('৳৬০০')->assertSee('value="60000"', false)->assertDontSee('<html', false);
        $this->assertSame([100, 0], $this->stock());

        $this->followingRedirects()->post(route('shop.checkout.store'), $this->form(600))->assertOk()
            ->assertSee(__('site.checkout.thanks_title'))->assertSee('বাসা ৫, কলেজ রোড')->assertSee(__('seller_order.public.state.new'));
        $order = ShopOrder::query()->sole();
        $part = $order->parts()->sole();
        $this->assertMatchesRegularExpression('/^HD-\d{6}-0001$/', $order->number);
        $this->assertSame([1, 55000, 0, 5000, 60000, '+8801712345678', null], [$order->sellers, $order->items_paisa, $order->vat_paisa, $order->delivery_paisa, $order->total_paisa, $order->buyer_mobile, $order->buyer_user_id]);
        $this->assertSame([60000, SellerOrder::DUE, 'বিকালে দেবেন'], [$part->total_paisa, $part->payment_state, $part->buyer_note]);
        $this->assertSame([100, 5], $this->stock());
        $this->get(route('shop.cart'))->assertOk()->assertSee(__('site.shop.cart_empty'));

        // The seller is told, takes it, packs it and sends it.
        $this->assertSame(1, Notification::query()->withoutGlobalScopes()->where('user_id', $this->ownerId)->where('type', 'order.new')->where('channel', 'in_app')->count());
        $this->asSeller();
        $this->get(route('panel.seller_orders.index'))->assertOk()->assertSee($part->number);
        foreach (['accept', 'pack'] as $step) {
            $this->post(route('panel.seller_orders.'.$step, $part))->assertSessionHas('success');
        }
        $this->post(route('panel.seller_orders.hand_over', $part), ['carrier_kind' => 'own'])->assertSessionHas('success');
        $this->assertSame([[95, 0], 0], [$this->stock(), Voucher::query()->where('voucher_type', 'sale')->count()]);

        // The buyer says it came; the seller closes it with the money.
        $this->visitor();
        $this->get(route('shop.order', $order->number))->assertOk()->assertSee(__('shop_order.got'));
        $this->post(route('shop.order.got', [$order->number, $part->number]))->assertSessionHas('status');
        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee(__('seller_order.delivered_title'))->assertSee('ক্রেতা');
        $this->post(route('panel.seller_orders.delivered', $part), ['account_id' => $this->cash])->assertSessionHasNoErrors()->assertSessionHas('success');

        $part->refresh();
        $this->assertSame([SellerOrder::DELIVERED, SellerOrder::PAID, 55000, 5000], [$part->state, $part->payment_state, (int) $part->sale->total_paisa, (int) $part->deliverySale->total_paisa]);
        $this->assertSame([95, 0], $this->stock());
        $this->assertSame(1, $this->listing->refresh()->sold_count);
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee($part->sale->number)->assertSee(__('seller_order.pay_state.paid'));
        $this->get(route('panel.seller_orders.index', ['status' => 'done']))->assertOk()->assertSee($part->number);

        // And the buyer has a finished order with its invoice.
        $this->visitor();
        $this->get(route('shop.order', $order->number))->assertOk()->assertSee(__('seller_order.public.state.delivered'))->assertSee(__('order_return.buyer.title'));
        $this->get(route('shop.order.invoice', [$order->number, $part->number]))->assertOk();
    }

    /** A second verified shop beside the first, with its own product for sale at ৳110; the first one stays open. */
    private function secondShop(int $kg = 100): OnlineListing
    {
        $keep = [$this->owner, $this->business, $this->ownerId, $this->item, $this->store, $this->listing];
        $this->owner = $this->seller();
        $this->business = $this->owner['business'];
        $this->business->forceFill(['name' => 'দ্বিতীয় দোকান', 'district' => 'dhaka', 'upazila' => 'ধামরাই'])->save();
        $this->ownerId = (string) $this->owner['user']->id;
        BusinessBooks::setUp($this->business);
        $this->store = Stores::ensureDefault($this->business);
        $this->approveSeller($this->business, $this->owner['user'], User::factory()->create());
        $listing = $this->makeListing($this->makeItem('ছোলা', $kg));
        [$this->owner, $this->business, $this->ownerId, $this->item, $this->store, $this->listing] = $keep;

        return $listing;
    }

    public function test_two_sellers_are_two_orders_or_none(): void
    {
        $other = $this->secondShop(10);
        $this->visitor();
        $this->add('5');
        $this->add('4', $other);
        $this->get(route('shop.cart'))->assertOk()->assertSee('দ্বিতীয় দোকান');

        // Somebody else buys the second shop empty between the page and the press: nothing at all is ordered.
        $kept = SellerOrders::place($other->business, $this->data(8, ['lines' => [$this->line(8, $other)]]));
        $this->post(route('shop.checkout.store'), $this->form(1090))->assertRedirect(route('shop.cart'))->assertSessionHasErrors('slug');
        $this->assertSame([0, 1], [ShopOrder::query()->count(), SellerOrder::query()->withoutGlobalScope('business')->count()]);
        $this->assertSame([100, 0], $this->stock());
        SellerOrders::cancel($other->business, $kept, 'আর লাগবে না', null, 'buyer');

        // 550 + 50 and 440 + 50.
        $order = $this->place(1090);
        $this->assertSame([2, 109000], [$order->sellers, $order->total_paisa]);
        $this->assertCount(2, $order->parts->pluck('business_id')->unique());
        $this->get(route('shop.order', $order->number))->assertOk()->assertSee('মসুর ডাল')->assertSee('ছোলা');
    }

    public function test_the_same_page_sent_twice_is_one_order(): void
    {
        $this->visitor();
        $this->add('5');
        $form = $this->form(600);
        $this->post(route('shop.checkout.store'), $form)->assertSessionHasNoErrors();
        $order = ShopOrder::query()->sole();
        $this->post(route('shop.checkout.store'), $form)->assertRedirect(route('shop.order', $order->number));

        // The first answer never reached this browser, so it does not know the order; the page and the mobile do.
        session()->forget('shop.orders');
        $this->get(route('shop.order', $order->number))->assertNotFound();
        $this->post(route('shop.checkout.store'), $form)->assertRedirect(route('shop.order', $order->number));
        $this->get(route('shop.order', $order->number))->assertOk();

        // Somebody else with this page's key gets nothing of it.
        session()->forget('shop.orders');
        $this->post(route('shop.checkout.store'), ['mobile' => '01812345678'] + $form)->assertSessionHasErrors('order');
        $this->assertSame([1, [100, 5]], [ShopOrder::query()->count(), $this->stock()]);
    }

    public function test_a_price_or_place_that_changed_is_shown_before_anything_is_ordered(): void
    {
        $this->visitor();
        $this->add('5');
        $this->listing->variants()->update(['price_paisa' => 12000]);
        $this->listing->refresh();
        $this->post(route('shop.checkout.store'), $form = $this->form(600))->assertRedirect(route('shop.checkout'))->assertSessionHasErrors('total');
        $this->assertSame(0, ShopOrder::query()->count());
        $this->get(route('shop.checkout'))->assertOk()->assertSee('৳৬৫০')->assertSee($form['key'], false)->assertSee('value="করিম মিয়া"', false);
        $this->assertSame(65000, $this->place(650, ['key' => $form['key']])->total_paisa);
    }

    public function test_pickup_needs_no_address_and_costs_nothing(): void
    {
        $this->visitor();
        $this->add('2');
        $key = (string) ShopCatalog::product($this->listing)['seller_key'];
        $this->post(route('shop.checkout.store'), $this->form(220, ['address' => '', 'district' => '', 'thana' => '']))->assertSessionHasErrors(['district', 'thana', 'address']);
        $order = $this->place(220, ['method' => [$key => 'pickup'], 'address' => '', 'district' => '', 'thana' => '']);
        $part = $order->parts()->sole();
        $this->assertSame(['pickup', 0, 22000, null], [$part->method, $part->delivery_paisa, $order->total_paisa, $order->buyer_address]);
        $this->get(route('shop.order', $order->number))->assertOk()->assertSee('কলেজ রোড, সাভার');
    }

    public function test_the_form_is_checked(): void
    {
        $this->visitor();
        $this->add('1');
        $this->post(route('shop.checkout.store'), [])->assertSessionHasErrors(['key', 'total', 'name', 'mobile', 'district', 'thana', 'address', 'payment']);
        foreach (['mobile' => '123', 'thana' => 'সাতক্ষীরা সদর', 'payment' => 'bkash', 'book' => 'x', 'method' => ['x' => 'rocket'], 'name' => '৫৫'] as $field => $value) {
            $this->post(route('shop.checkout.store'), $this->form(160, [$field => $value]))->assertSessionHasErrors($field === 'method' ? 'method.x' : $field);
        }
        $this->assertSame(0, ShopOrder::query()->count());
    }

    public function test_a_place_the_seller_does_not_reach_stops_at_the_bag(): void
    {
        $this->listing->forceFill(['sale_scope' => 'district'])->save();
        PublicListings::forget();
        $this->visitor();
        $this->add('1');
        $this->post(route('shop.checkout.store'), $this->form(260, ['district' => 'sylhet', 'thana' => 'গোলাপগঞ্জ']))->assertRedirect(route('shop.cart'))->assertSessionHasErrors('slug');
        $this->post(route('shop.checkout.quote'), ['district' => 'sylhet'])->assertOk()->assertSee(__('site.shop.not_your_area'));
    }

    public function test_the_admins_rules_for_visitors_and_for_many_orders(): void
    {
        ShopRules::fake(['max_open_orders' => 2]);
        $this->visitor();
        foreach ([1, 2] as $i) {
            $this->add('1');
            $this->place(160);
        }
        $this->add('1');
        $this->post(route('shop.checkout.store'), $this->form(160))->assertSessionHasErrors('mobile');
        $this->assertSame(2, ShopOrder::query()->count());

        ShopRules::fake(['guest_orders' => false]);
        $this->get(route('shop.checkout'))->assertRedirect(route('login'));
        $this->post(route('shop.checkout.store'), $this->form(160))->assertSessionHasErrors('order');
        $this->asBuyer();
        $this->get(route('shop.checkout'))->assertOk();
    }

    public function test_the_bag_moves_into_the_account_and_is_the_same_on_every_device(): void
    {
        $this->visitor();
        $this->add('3');
        $buyer = $this->asBuyer();
        $this->get(route('shop.cart'))->assertOk()->assertSee('৳৩৩০');
        $this->assertSame([[$this->bagKey(), '3.000']], CartLine::query()->get()->map(fn ($l) => [$l->line_key, $l->qty])->all());
        $this->assertNull(session('shop.cart'));

        // Another device: a new session with the same account.
        session()->flush();
        $this->actingAs($buyer, 'web');
        $this->add('2');
        $this->assertSame('5.000', CartLine::query()->sole()->qty);
        $this->post(route('shop.cart.update'), ['slug' => $this->bagKey(), 'qty' => '০'])->assertSessionHasNoErrors();
        $this->assertSame(0, CartLine::query()->count());
    }

    public function test_a_buyer_with_an_account_keeps_the_address_and_sees_every_order(): void
    {
        $buyer = $this->asBuyer();
        $this->add('1');
        $order = $this->place(160, ['save_address' => '1']);
        $this->assertSame(['বাসা ৫, কলেজ রোড', 'dhaka'], [($a = UserAddress::query()->sole())->address_line, $a->district]);
        $this->get(route('account.orders'))->assertOk()->assertSee($order->number);
        $this->get(route('account.orders', ['status' => 'waiting']))->assertOk()->assertSee($order->number);
        $this->get(route('account.orders', ['status' => 'done']))->assertOk()->assertDontSee($order->number);
        $this->get(route('account.home'))->assertOk()->assertSee($order->number);

        // The next checkout is filled in already.
        $this->add('1');
        $this->get(route('shop.checkout'))->assertOk()->assertSee('বাসা ৫, কলেজ রোড')->assertSee('value="'.e($buyer->name).'"', false);

        // Nobody else sees it, not even with its number.
        $this->asBuyer();
        $this->get(route('shop.order', $order->number))->assertNotFound();
        $this->get(route('shop.order', 'HD-000000-0000'))->assertNotFound();
        $this->get(route('account.orders'))->assertOk()->assertDontSee($order->number);
        $this->post(route('shop.order.cancel', [$order->number, $order->parts()->value('number')]), ['reason' => 'mind'])->assertNotFound();
    }

    public function test_the_order_is_written_in_the_buyers_own_books_when_they_ask(): void
    {
        $mine = $this->signInOwner();
        BusinessBooks::setUp($mine['business']);
        $this->asBuyer($mine['user']);
        $this->add('5');
        $this->get(route('shop.checkout'))->assertOk()->assertSee(__('buyer_entries.ask'))->assertSee($mine['business']->id.':expense', false);
        $part = $this->place(600, ['book' => $mine['business']->id.':expense'])->parts()->sole();
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part, $this->ownerId);
        SellerOrders::handOver($this->business, $part, ['carrier_kind' => 'own'], $this->ownerId);
        SellerOrders::delivered($this->business, $part, $this->cash, $this->ownerId);

        $entry = BuyerEntries::of($part);
        $this->assertSame([(string) $mine['business']->id, 60000], [(string) $entry->voucher->business_id, (int) $entry->voucher->total_paisa]);
        $this->get(route('shop.order', $part->shopOrder->number))->assertOk()->assertSee($entry->voucher->number);
    }

    public function test_the_pages_open_in_english_too(): void
    {
        $this->visitor();
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        $this->add('2');
        $this->get(route('shop.cart'))->assertOk()->assertSee('Your bag');
        $this->get(route('shop.checkout'))->assertOk()->assertSee('Delivered to you');
        $order = $this->place(270);
        $page = $this->get(route('shop.order', $order->number))->assertOk()->assertSee('Order placed');
        foreach (['shop_order.', 'seller_order.', 'order_return.', 'site.checkout.'] as $key) {
            $page->assertDontSee($key);
        }
    }
}
