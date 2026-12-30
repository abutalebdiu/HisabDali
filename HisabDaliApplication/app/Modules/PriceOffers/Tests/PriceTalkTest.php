<?php

namespace App\Modules\PriceOffers\Tests;

use App\Models\AuditLog;
use App\Modules\PriceOffers\Models\PriceOffer;
use App\Modules\PriceOffers\Models\PriceTalk;
use App\Modules\PriceOffers\Support\PriceOffers;
use App\Modules\PriceOffers\Support\PriceOfferSettings;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Sellers\Models\ModerationRule;
use App\Modules\ShopChats\Models\ShopChat;
use App\Modules\ShopChats\Support\ChatBlocks;
use App\Modules\ShopOrders\Support\Cart;
use App\Modules\ShopOrders\Support\Checkout;
use App\Modules\ShopOrders\Support\CheckoutException;
use App\Support\Site\ShopBag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M16.05 Bargaining about one product: what the seller allows, the steps of both sides, the agreed price in bag and checkout, times and limits. Added by hand (batch 17). */
class PriceTalkTest extends TestCase
{
    use PriceOfferTestSetup, RefreshDatabase;

    public function test_the_seller_sets_the_rules_and_buyers_never_see_the_lowest_price(): void
    {
        $this->talk(on: false);
        $this->visitor();
        $this->get(route('shop.show', $this->listing->slug))->assertOk()->assertDontSee('দরদাম করুন');
        $this->asBuyer($this->buyer);
        $this->get(route('shop.offer.create', $this->listing->slug))->assertNotFound();
        $this->ask()->assertSessionHasErrors('variant');

        $this->asSeller();
        $this->get(route('panel.online_listings.show', $this->listing))->assertOk()->assertSee('এই পণ্যে দরদাম বন্ধ।');
        $this->get(route('panel.price_offers.talk', $this->listing))->assertOk();
        $save = fn (array $row) => $this->put(route('panel.price_offers.talk.save', $this->listing), ['rows' => [$this->variantId => $row]]);
        $save(['is_on' => '1', 'min_qty' => '১০', 'lowest' => '১২০'])->assertSessionHasErrors('rows.'.$this->variantId.'.lowest');
        $save(['is_on' => '1', 'min_qty' => '১০', 'auto_accept' => '1'])->assertSessionHasErrors('rows.'.$this->variantId.'.lowest');
        $save(['is_on' => '1', 'min_qty' => '১০', 'lowest' => '৮৭.৫০'])->assertSessionHasNoErrors()->assertRedirect(route('panel.online_listings.show', $this->listing));
        $talk = PriceTalk::query()->sole();
        $this->assertSame([true, '10.000', 8750, false], [$talk->is_on, $talk->min_qty, $talk->lowest_paisa, $talk->auto_accept]);

        $this->visitor();
        $html = $this->get(route('shop.show', $this->listing->slug))->assertOk()->assertSee('দরদাম করুন')->getContent();
        $this->get(route('shop.offer.create', $this->listing->slug))->assertRedirect(route('login'));
        $this->asBuyer($this->buyer);
        $html .= $this->get(route('shop.offer.create', $this->listing->slug))->assertOk()->assertSee('কমপক্ষে ১০ কেজি')->getContent();
        $offer = $this->offer('80');
        $html .= $this->get(route('account.offers.show', $offer->number))->assertOk()->getContent();
        foreach (['87.5', '৮৭.৫', '8750', '৮৭৫০'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
        $this->asSeller();
        $this->get(route('panel.price_offers.show', $offer->number))->assertOk()->assertSee('৮৭.৫');
    }

    public function test_asking_answering_and_naming_another_price(): void
    {
        $this->asBuyer($this->buyer);
        $this->ask('৯০', '৫')->assertSessionHasErrors('qty');
        $this->ask('১১০')->assertSessionHasErrors('rate');
        $this->ask('৯০', '২০.৫')->assertSessionHasErrors('qty');
        $this->ask('৯০', '২০', ['district' => ''])->assertSessionHasErrors('district');
        $offer = $this->offer();
        $this->assertSame([PriceOffer::OPEN, PriceOffer::SELLER, '20.000', 9000, 11000], [$offer->state, $offer->waits_on, $offer->lines->first()->qty, $offer->lines->first()->rate_paisa, $offer->lines->first()->shop_rate_paisa]);
        $this->ask('৮৫')->assertSessionHasErrors('offer');
        $this->assertSame(1, $this->heard($this->owner['user'], 'offer.for_seller'));

        // The seller: 100 a kg from 25 kg.
        $this->asSeller();
        $this->get(route('panel.price_offers.index'))->assertOk()->assertSee('করিম মিয়া')->assertSee($offer->number);
        $this->get(route('panel.price_offers.show', $offer->number))->assertOk()->assertSee('হোটেলের জন্য')->assertDontSee('55667788')->assertDontSee('৫৫৬৬৭৭৮৮');
        $this->post(route('panel.price_offers.answer', $offer->number), ['lines' => $this->figures($offer, '১২০', '২৫')])->assertSessionHasErrors();
        $this->post(route('panel.price_offers.answer', $offer->number), ['lines' => $this->figures($offer, '১০০', '২৫'), 'note' => '২৫ কেজি নিলে'])->assertSessionHasNoErrors();
        $this->assertSame([PriceOffer::BUYER, 10000], [$offer->refresh()->waits_on, $offer->lines()->sole()->rate_paisa]);
        $this->post(route('panel.price_offers.take', $offer->number))->assertSessionHasErrors('offer');
        $this->assertSame(1, $this->heard($this->buyer, 'offer.for_buyer'));

        // The buyer: 95. The seller agrees.
        $this->asBuyer($this->buyer);
        $this->get(route('account.offers.show', $offer->number))->assertOk()->assertSee('২৫ কেজি নিলে')->assertSee('এই দামে রাজি');
        $this->post(route('account.offers.counter', $offer->number), ['lines' => $this->figures($offer, '105', '25')])->assertSessionHasErrors();
        $this->post(route('account.offers.counter', $offer->number), ['lines' => $this->figures($offer, '৯৫', '২৫')])->assertSessionHasNoErrors();
        $this->assertSame([PriceOffer::SELLER, 2], [$offer->refresh()->waits_on, $offer->rounds]);
        $this->asSeller();
        $this->post(route('panel.price_offers.take', $offer->number))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertTrue($offer->refresh()->isLive());
        $this->assertSame(['asked', 'answered', 'countered', 'accepted'], $offer->steps()->pluck('action')->all());
        $this->assertSame(4, AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'commerce.price_offer.%')->where('business_id', $this->business->id)->count());
    }

    public function test_rounds_end_and_either_side_can_stop(): void
    {
        PriceOfferSettings::fake(['max_rounds' => 1]);
        $offer = $this->offer();
        PriceOffers::answer($this->business, $offer, [(string) $offer->lines->first()->id => ['qty' => 20000, 'rate' => 10000]], null, $this->ownerId);
        $this->get(route('account.offers.show', $offer->number))->assertOk()->assertSee('আর নতুন দাম বলা যাবে না।');
        $this->post(route('account.offers.counter', $offer->number), ['lines' => $this->figures($offer, '95')])->assertSessionHasErrors('offer');
        $this->post(route('account.offers.withdraw', $offer->number))->assertSessionHasNoErrors();
        $this->assertSame([PriceOffer::WITHDRAWN, 'buyer'], [$offer->refresh()->state, $offer->closed_by]);
        $this->post(route('account.offers.accept', $offer->number), ['pick' => [(string) $offer->lines->first()->id]])->assertSessionHasErrors('offer');

        $next = $this->offer('70');
        $this->asSeller();
        $this->post(route('panel.price_offers.refuse', $next->number), ['why' => ''])->assertSessionHasErrors('why');
        $this->post(route('panel.price_offers.refuse', $next->number), ['why' => 'এই দামে পোষায় না'])->assertSessionHasNoErrors();
        $this->asBuyer($this->buyer);
        $this->get(route('account.offers.show', $next->number))->assertOk()->assertSee('এই দামে পোষায় না');
    }

    public function test_the_agreed_price_goes_through_the_bag_and_is_used_once(): void
    {
        $offer = $this->offer();
        PriceOffers::take($this->business, $offer, $this->ownerId);
        $this->get(route('account.offers.show', $offer->number))->assertOk()->assertSee('এই দামে কিনুন');
        $this->post(route('account.offers.buy', $offer->number))->assertRedirect(route('shop.cart'));
        $this->assertSame('20.000', Cart::items()[$this->bagKey()]);
        $this->get(route('shop.cart'))->assertOk()->assertSee('ঠিক হওয়া দাম ('.$offer->number.')')->assertSee('১,৮০০');

        // Another quantity costs the usual price, and the bag says what to do.
        $this->post(route('shop.cart.update'), ['slug' => $this->bagKey(), 'qty' => '২১'])->assertSessionHasNoErrors();
        $this->get(route('shop.cart'))->assertOk()->assertSee('২০ কেজি নিলে ঠিক হওয়া দাম')->assertSee('২,৩১০');
        $this->post(route('shop.cart.update'), ['slug' => $this->bagKey(), 'qty' => '20']);

        // Nobody else has that price, and nobody can send one along.
        $this->asBuyer();
        $this->add('20');
        $this->assertSame(220000, ShopBag::make(Cart::items(), 'dhaka')['subtotal_paisa']);
        $this->asBuyer($this->buyer);
        $this->post(route('shop.checkout.store'), $this->form(2250))->assertSessionHasErrors('total');
        $part = $this->place(1850)->parts()->sole();
        $line = $part->lines()->sole();
        $this->assertSame([180000, 9000, 9000, 185000], [$part->items_paisa, $line->rate_paisa, $line->ordered_rate_paisa, $part->total_paisa]);
        $this->assertSame([PriceOffer::DONE, (string) $part->id], [$offer->refresh()->state, (string) $offer->lines()->sole()->seller_order_id]);
        $this->assertSame(['ordered', $part->number], [$offer->steps()->get()->last()->action, $offer->steps()->get()->last()->note]);

        // Once.
        $this->post(route('account.offers.buy', $offer->number))->assertSessionHasErrors('offer');
        $this->add('20');
        $this->assertSame(220000, ShopBag::make(Cart::items(), 'dhaka')['subtotal_paisa']);

        // The sale in the seller's books has the agreed price.
        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee('এই অর্ডারে ঠিক হওয়া দাম আছে:')->assertSee($offer->number);
        $this->deliverAll($part);
        $this->assertSame(180000, (int) $part->refresh()->sale->total_paisa);
    }

    public function test_the_agreed_price_comes_back_once_when_the_order_is_called_off(): void
    {
        // Batch 51.
        $offer = $this->offer();
        PriceOffers::take($this->business, $offer, $this->ownerId);
        $order = function (int $total) use ($offer): SellerOrder {
            $this->post(route('account.offers.buy', $offer->number))->assertSessionHasNoErrors();

            return $this->place($total)->parts()->sole();
        };
        $first = $order(1850);
        $this->assertSame(PriceOffer::DONE, $offer->refresh()->state);

        // The seller says no: the price can be used again.
        SellerOrders::refuse($this->business, $first, 'মাল ভিজে গেছে', $this->ownerId);
        $line = $offer->lines()->sole();
        $this->assertSame([PriceOffer::AGREED, null, true], [$offer->refresh()->state, $line->used_at, $line->back_at !== null]);
        $this->assertSame(['came_back', $first->number], [$offer->steps()->get()->last()->action, $offer->steps()->get()->last()->note]);
        $this->get(route('account.offers.show', $offer->number))->assertOk()->assertSee('এই দামে কিনুন')->assertSee('আবার অর্ডার করা যাবে');
        $this->withSession(['locale' => 'en'])->get(route('account.offers.show', $offer->number))->assertOk()->assertDontSee('price_offer.')->assertSee('can be ordered again');
        $this->withSession(['locale' => 'bn']);

        // Used again and called off by the buyer: not a second time.
        $second = $order(1850);
        $this->assertSame((string) $second->id, (string) $offer->lines()->sole()->seller_order_id);
        SellerOrders::cancel($this->business, $second, 'আর লাগবে না', (string) $this->buyer->getKey(), 'buyer');
        $this->assertSame(PriceOffer::DONE, $offer->refresh()->state);
        $this->post(route('account.offers.buy', $offer->number))->assertSessionHasErrors('offer');
    }

    public function test_an_agreed_price_does_not_come_back_after_its_day(): void
    {
        $offer = $this->offer();
        PriceOffers::take($this->business, $offer, $this->ownerId);
        $this->post(route('account.offers.buy', $offer->number))->assertSessionHasNoErrors();
        $part = $this->place(1850)->parts()->sole();
        $this->travelTo($offer->refresh()->valid_until->copy()->addMinute());
        SellerOrders::refuse($this->business, $part, 'মাল নেই', $this->ownerId);
        $this->assertSame([PriceOffer::DONE, true], [$offer->refresh()->state, $offer->lines()->sole()->used_at !== null]);
    }

    /** To the end, paid at the door. */
    private function deliverAll(SellerOrder $part): void
    {
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part, $this->ownerId);
        SellerOrders::handOver($this->business, $part, ['carrier_kind' => 'own'], $this->ownerId);
        SellerOrders::delivered($this->business, $part, $this->cash, $this->ownerId);
    }

    public function test_a_price_past_its_time_or_taken_away_meanwhile(): void
    {
        $offer = $this->offer();
        PriceOffers::take($this->business, $offer, $this->ownerId);
        $this->post(route('account.offers.buy', $offer->number));
        $this->travel(47)->hours();
        $this->assertSame(180000, ShopBag::make(Cart::items(), 'dhaka')['subtotal_paisa']);
        $this->travel(2)->hours();
        $this->assertSame(220000, ShopBag::make(Cart::items(), 'dhaka')['subtotal_paisa']);
        // The page still says 1,850: back to look again.
        $this->post(route('shop.checkout.store'), $this->form(1850))->assertSessionHasErrors('total');
        $this->assertSame(0, SellerOrder::query()->withoutGlobalScopes()->count());
        $this->assertSame(1, PriceOffers::run());
        $this->assertSame(PriceOffer::EXPIRED, $offer->refresh()->state);

        // The bag was made while the price was good, and it was used in another window meanwhile.
        $again = $this->offer();
        PriceOffers::take($this->business, $again, $this->ownerId);
        $cart = ShopBag::make([$this->bagKey() => '20.000'], 'dhaka', 'ধামরাই');
        $this->assertNotNull($cart['lines'][0]['deal']);
        PriceOffer::query()->whereKey($again->id)->update(['valid_until' => now()->subMinute()]);
        try {
            Checkout::place($this->form(1850), $cart, $this->buyer);
            $this->fail('The price was over.');
        } catch (CheckoutException $e) {
            $this->assertSame('deal_gone', $e->reason);
            $this->assertStringContainsString('ঠিক হওয়া দামের সময় শেষ', $e->userMessage());
        }
        $this->assertSame(0, SellerOrder::query()->withoutGlobalScopes()->count());
    }

    public function test_a_cheaper_shop_price_beats_the_agreed_one(): void
    {
        $offer = $this->offer();
        PriceOffers::take($this->business, $offer, $this->ownerId);
        $this->listing->variants()->update(['price_paisa' => 8500]);
        $line = ShopBag::make([$this->bagKey() => '20'], 'dhaka')['lines'][0];
        $this->assertSame([170000, null], [$line['total_paisa'], $line['deal']]);
    }

    public function test_an_offer_within_the_rule_is_taken_by_itself(): void
    {
        $this->talk('90', true);
        $low = $this->offer('89.99');
        $this->assertSame(PriceOffer::OPEN, $low->state);
        PriceOffers::answer($this->business, $low, [(string) $low->lines->first()->id => ['qty' => 20000, 'rate' => 10000]], null, $this->ownerId);
        $this->post(route('account.offers.counter', $low->number), ['lines' => $this->figures($low, '90')])->assertSessionHasNoErrors()->assertSessionHas('status', 'দাম ঠিক হয়েছে। এখন এই দামে কিনতে পারেন।');
        $this->assertTrue($low->refresh()->isLive());
        $this->ask('95')->assertSessionHas('status', 'দাম ঠিক হয়েছে। এখন এই দামে কিনতে পারেন।');
        $this->assertSame(2, PriceOffer::query()->where('state', PriceOffer::AGREED)->count());
    }

    public function test_nobody_answers_in_time(): void
    {
        $offer = $this->offer();
        $this->travel(49)->hours();
        $this->asSeller();
        $this->post(route('panel.price_offers.take', $offer->number))->assertSessionHasErrors('offer');
        $this->assertSame(1, PriceOffers::run());
        $this->assertSame(0, PriceOffers::run());
        $this->assertSame([PriceOffer::EXPIRED, 'system'], [$offer->refresh()->state, $offer->closed_by]);
        $this->assertSame(1, $this->heard($this->buyer, 'offer.for_buyer'));
    }

    public function test_limits_words_blocks_and_own_shop(): void
    {
        ModerationRule::query()->create(['title_bn' => 'মাদক', 'title_en' => 'Drugs', 'match_type' => 'words', 'terms' => 'ইয়াবা', 'action' => 'block', 'reason_bn' => 'না', 'reason_en' => 'no']);
        PriceOfferSettings::fake(['per_day' => 1]);
        $this->asBuyer($this->buyer);
        $this->ask('90', '20', ['note' => 'সাথে ইয়াবা'])->assertSessionHasErrors('note');
        $offer = $this->offer();
        PriceOffers::withdraw($offer, null);
        $this->ask()->assertSessionHasErrors('offer');
        PriceOfferSettings::fake(['max_open' => 1]);

        $chat = new ShopChat;
        $chat->forceFill(['business_id' => $this->business->id, 'user_id' => $this->buyer->id, 'kind' => 'shop', 'subject' => 'x', 'last_at' => now()])->save();
        ChatBlocks::block($chat, ShopChat::SELLER, $this->ownerId);
        $this->get(route('shop.offer.create', $this->listing->slug))->assertOk()->assertSee('অপর পক্ষ এখন মেসেজ নিচ্ছেন না।');
        $this->ask()->assertSessionHasErrors('offer');
        ChatBlocks::unblock($chat, ShopChat::SELLER);
        $this->ask()->assertSessionHasNoErrors();

        $this->asSeller();
        $this->get(route('shop.show', $this->listing->slug))->assertOk()->assertDontSee('দরদাম করুন');
        $this->ask()->assertSessionHasErrors('offer');
        PriceOfferSettings::fake(['enabled' => false]);
        $this->visitor();
        $this->get(route('shop.show', $this->listing->slug))->assertOk()->assertDontSee('দরদাম করুন');
    }

    public function test_only_the_two_of_them_and_the_right_staff(): void
    {
        $offer = $this->offer();
        $this->asBuyer();
        $this->get(route('account.offers.show', $offer->number))->assertNotFound();
        $this->post(route('account.offers.withdraw', $offer->number))->assertNotFound();

        $this->visitor();
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.price_offers.show', $offer->number))->assertOk();
        $this->post(route('panel.price_offers.take', $offer->number))->assertForbidden();
        $this->get(route('panel.price_offers.talk', $this->listing))->assertForbidden();

        $this->visitor();
        $this->seller();
        $this->get(route('panel.price_offers.index'))->assertOk()->assertDontSee($offer->number);
        $this->get(route('panel.price_offers.show', $offer->number))->assertNotFound();
        $this->post(route('panel.price_offers.take', $offer->number))->assertNotFound();
        $this->get(route('panel.price_offers.talk', $this->listing))->assertNotFound();
        $this->assertSame(PriceOffer::OPEN, $offer->refresh()->state);
    }
}
