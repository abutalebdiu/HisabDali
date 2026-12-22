<?php

namespace App\Modules\PriceOffers\Tests;

use App\Modules\DataExports\Support\ExportSets;
use App\Modules\PriceOffers\Models\PriceOffer;
use App\Modules\PriceOffers\Support\PriceOffers;
use App\Modules\PriceOffers\Support\PriceOfferSettings;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Sellers\Support\SellerStores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M16.05 The price of several goods at once, with a quotation, some lines taken, the admin's rules, exports and the pages in English. Added by hand (batch 17). */
class PriceQuoteTest extends TestCase
{
    use PriceOfferTestSetup, RefreshDatabase;

    private string $second;

    private function openQuotes(): void
    {
        $this->second = (string) $this->other()->variants()->value('id');
        SellerStores::save($this->business, ['is_published' => true, 'name' => 'রহিমের দোকান', 'slug' => 'rahim-shop', 'district' => 'dhaka', 'upazila' => null, 'show_phone' => false, 'has_pickup' => true], [], []);
        $this->asSeller();
        $this->put(route('panel.price_offers.quotes'), ['on' => 1])->assertSessionHas('success');
    }

    /** @param array<string, mixed> $over */
    private function askQuote(array $over = []): TestResponse
    {
        return $this->post(route('shop.quote.store'), $over + [
            'seller' => 'rahim-shop', 'district' => 'dhaka', 'note' => 'বিয়ের জন্য',
            'lines' => [['variant_id' => $this->variantId, 'qty' => '৩০', 'rate' => ''], ['variant_id' => $this->second, 'qty' => '২০', 'rate' => '৯৫'], ['variant_id' => '', 'qty' => '', 'rate' => '']],
            'words' => ['', '৫০ কেজি আতপ চাল'],
        ]);
    }

    private function quote(): PriceOffer
    {
        $this->openQuotes();
        $this->asBuyer($this->buyer);
        $this->askQuote()->assertSessionHasNoErrors()->assertRedirect();

        return PriceOffer::query()->sole();
    }

    public function test_only_a_shop_that_wants_it_is_asked(): void
    {
        $this->visitor();
        $this->get(route('shop.show', $this->listing->slug))->assertOk()->assertDontSee('বেশি নিলে দাম জানতে চান');
        $this->asBuyer($this->buyer);
        $this->get(route('shop.quote', ['listing' => $this->listing->slug]))->assertNotFound();
        $this->openQuotes();
        $this->visitor();
        $this->get(route('shop.show', $this->listing->slug))->assertOk()->assertSee('বেশি নিলে দাম জানতে চান');
        $this->get(route('shop.store', 'rahim-shop'))->assertOk()->assertSee('বেশি নিলে দাম জানতে চান');
        $this->asBuyer($this->buyer);
        $this->get(route('shop.quote', ['listing' => $this->listing->slug]))->assertOk()->assertSee('মুগ ডাল');
        $this->askQuote(['lines' => [], 'words' => []])->assertSessionHasErrors('lines');
        $this->askQuote(['lines' => [['variant_id' => $this->variantId, 'qty' => '', 'rate' => '']]])->assertSessionHasErrors('lines.0.qty');
        $this->askQuote(['lines' => [['variant_id' => $this->variantId, 'qty' => '5'], ['variant_id' => $this->variantId, 'qty' => '6']]])->assertSessionHasErrors('lines.1.variant_id');
        $this->askQuote(['lines' => [['variant_id' => $this->variantId, 'qty' => '5', 'rate' => '200']]])->assertSessionHasErrors('lines.0.rate');
        $this->askQuote(['seller' => 'nai'])->assertNotFound();
        $this->askQuote()->assertSessionHasNoErrors();
        $this->askQuote()->assertSessionHasErrors('offer');
        $this->assertSame(3, PriceOffer::query()->sole()->lines()->count());
    }

    public function test_the_seller_answers_with_a_quotation_and_the_buyer_takes_a_part(): void
    {
        $offer = $this->quote();
        [$lentils, $mung, $rice] = $offer->lines->all();
        $this->assertSame([null, '৫০ কেজি আতপ চাল', null], [$rice->online_listing_variant_id, $rice->words, $lentils->rate_paisa]);
        $line = fn (string $qty, string $rate, array $more = []) => $more + ['give' => '1', 'qty' => $qty, 'rate' => $rate];

        $this->asSeller();
        $this->get(route('panel.price_offers.show', $offer->number))->assertOk()->assertSee('আতপ চাল')->assertDontSee('ক্রেতার দামে রাজি');
        $this->post(route('panel.price_offers.take', $offer->number))->assertSessionHasErrors('offer');
        $this->post(route('panel.price_offers.answer', $offer->number), ['lines' => [(string) $lentils->id => ['give' => '0', 'qty' => '30', 'rate' => '100']]])->assertSessionHasErrors('lines');
        $this->post(route('panel.price_offers.answer', $offer->number), ['lines' => [(string) $rice->id => $line('50', '60')]])->assertSessionHasErrors('lines.'.$rice->id.'.variant_id');
        $this->post(route('panel.price_offers.answer', $offer->number), ['quotation' => '1', 'note' => 'চাল নেই', 'lines' => [
            (string) $lentils->id => $line('৩০', '১০০.৫০'), (string) $mung->id => $line('২০', '৯৮'), (string) $rice->id => ['give' => '0', 'qty' => '', 'rate' => ''],
        ]])->assertSessionHasNoErrors();
        $paper = Quotation::query()->withoutGlobalScopes()->sole();
        $this->assertSame([Quotation::SENT, 301500 + 196000, 'করিম মিয়া', (string) $paper->id], [$paper->status, $paper->total_paisa, $paper->prospect_name, (string) $offer->refresh()->quotation_id]);
        $this->assertFalse($rice->refresh()->can_give);

        // The buyer opens the paper without the panel, and takes the lentils only.
        $this->asBuyer($this->buyer);
        $html = $this->get(route('account.offers.show', $offer->number))->assertOk()->assertSee('এটা দেওয়া যাবে না')->assertSee('কোটেশনের কাগজ দেখুন')->getContent();
        $this->assertSame(1, preg_match('~href="([^"]+/quotation/[^"]+)"~', $html, $m));
        $this->get(html_entity_decode($m[1]))->assertOk()->assertSee('করিম মিয়া');
        $this->post(route('account.offers.accept', $offer->number), ['pick' => []])->assertSessionHasErrors('pick');
        $this->post(route('account.offers.accept', $offer->number), ['pick' => [(string) $rice->id]])->assertSessionHasErrors('pick');
        $this->post(route('account.offers.accept', $offer->number), ['pick' => [(string) $lentils->id]])->assertSessionHasNoErrors();
        $this->assertSame([true, false, Quotation::SENT], [$lentils->refresh()->agreed, $mung->refresh()->agreed, $paper->refresh()->status]);

        $this->post(route('account.offers.buy', $offer->number))->assertRedirect(route('shop.cart'));
        $part = $this->place(3015 + 50)->parts()->sole();
        $this->assertSame([301500, 1], [$part->items_paisa, $part->lines()->count()]);
        // The paper is over, so the same goods are not sold twice.
        $this->assertSame([Quotation::CANCELLED, PriceOffer::DONE], [$paper->refresh()->status, $offer->refresh()->state]);
        $this->assertStringContainsString($part->number, (string) $paper->status_reason);
    }

    public function test_the_paper_follows_the_offer(): void
    {
        $offer = $this->quote();
        $answer = fn (string $rate) => ['quotation' => '1', 'lines' => $offer->lines->take(2)->mapWithKeys(fn ($l) => [(string) $l->id => ['give' => '1', 'qty' => '20', 'rate' => $rate]])->all()];
        $this->asSeller();
        $this->post(route('panel.price_offers.answer', $offer->number), $answer('100'))->assertSessionHasNoErrors();
        $this->asBuyer($this->buyer);
        $this->post(route('account.offers.counter', $offer->number), ['lines' => $answer('90')['lines']])->assertSessionHasNoErrors();
        $this->asSeller();
        // New prices go onto the same paper.
        $this->post(route('panel.price_offers.answer', $offer->number), $answer('95'))->assertSessionHasNoErrors();
        $paper = Quotation::query()->withoutGlobalScopes()->sole();
        $this->assertSame(380000, $paper->total_paisa);
        $this->asBuyer($this->buyer);
        $this->post(route('account.offers.accept', $offer->number), ['pick' => $offer->lines->take(2)->pluck('id')->all()])->assertSessionHasNoErrors();
        $this->assertSame(Quotation::ACCEPTED, $paper->refresh()->status);
        // Never ordered: the price and the paper are over.
        $this->travel(49)->hours();
        PriceOffers::run();
        $this->assertSame([PriceOffer::EXPIRED, Quotation::REJECTED], [$offer->refresh()->state, $paper->refresh()->status]);
    }

    public function test_something_in_words_becomes_a_product_of_the_shop(): void
    {
        $offer = $this->quote();
        $rice = $offer->lines->last();
        $third = $this->makeListing($this->makeItem('আতপ চাল'));
        $this->asSeller();
        $this->post(route('panel.price_offers.answer', $offer->number), ['lines' => [(string) $rice->id => ['give' => '1', 'variant_id' => (string) $third->variants()->value('id'), 'qty' => '50', 'rate' => '105']]])->assertSessionHasNoErrors();
        $this->assertSame(['আতপ চাল', '50.000', 10500], [$rice->refresh()->name, $rice->qty, $rice->rate_paisa]);
        $this->asBuyer($this->buyer);
        $this->post(route('account.offers.accept', $offer->number), ['pick' => [(string) $rice->id]])->assertSessionHasNoErrors();
        $this->post(route('account.offers.buy', $offer->number))->assertRedirect(route('shop.cart'));
        $this->assertSame(525000, $this->place(5300)->items_paisa);
    }

    public function test_the_rules_of_the_admin(): void
    {
        PriceOfferSettings::fake(null);
        $form = ['enabled' => '1', 'max_rounds' => '৫', 'offer_hours' => '২৪', 'buy_hours' => '৭২', 'max_open' => '৩', 'per_day' => '৪'];
        $this->signInAdmin(['operations']);
        $this->get(route('admin.price_offers.settings'))->assertOk();
        $this->put(route('admin.price_offers.settings.save'), $form)->assertForbidden();
        $this->signInAdmin(['content']);
        $this->get(route('admin.price_offers.settings'))->assertForbidden();
        $this->signInAdmin();
        $this->put(route('admin.price_offers.settings.save'), ['max_rounds' => '0'] + $form)->assertSessionHasErrors('max_rounds');
        $this->put(route('admin.price_offers.settings.save'), $form)->assertSessionHasNoErrors();
        PriceOfferSettings::fake(null);
        $this->assertSame([true, 5, 24, 72, 3, 4], array_map(PriceOfferSettings::get(...), array_keys(PriceOfferSettings::EDITABLE)));
        $html = $this->withSession(['locale' => 'en'])->get(route('admin.price_offers.settings'))->assertOk()->assertSee('Rules of price offers')->getContent();
        $this->assertStringNotContainsString('price_offer.', strip_tags($html));
    }

    public function test_the_exports_have_them_and_no_secret_of_the_seller_goes_to_the_buyer(): void
    {
        $this->talk('80', true);
        $offer = $this->offer('79');
        $sets = collect(ExportSets::business($this->business)['sets'])->keyBy('key');
        $this->assertSame([1, 1, 1], [$sets['price_talks']['query']->count(), $sets['price_offers']['query']->count(), $sets['price_offer_lines']['query']->count()]);
        $mine = collect(ExportSets::personal($this->buyer))->keyBy('key');
        $this->assertSame($offer->number, $mine['price_offers']['query']->value('number'));
        $this->assertArrayNotHasKey('price_talks', $mine->all());
    }

    public function test_every_page_in_english(): void
    {
        $offer = $this->quote();
        $see = function (string $url, string $key) {
            $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->assertSee(__($key, [], 'en'))->getContent();
            $this->assertStringNotContainsString('price_offer.', strip_tags((string) preg_replace('~<script.*?</script>~s', '', $html)), $url);
        };
        $see(route('shop.offer.create', $this->listing->slug), 'price_offer.rate_help');
        $see(route('shop.quote', ['seller' => 'rahim-shop']), 'price_offer.not_in_list');
        $see(route('account.offers.index'), 'price_offer.buyer_intro');
        $this->asSeller();
        $see(route('panel.price_offers.index'), 'price_offer.panel.intro');
        $see(route('panel.price_offers.show', $offer->number), 'price_offer.panel.answer');
        $see(route('panel.price_offers.talk', $this->listing), 'price_offer.talk.auto_help');
        PriceOffers::answer($this->business, $offer, [(string) $offer->lines->first()->id => ['qty' => 30000, 'rate' => 10000]], null, $this->ownerId);
        $this->asBuyer($this->buyer);
        $see(route('account.offers.show', $offer->number), 'price_offer.accept');
        PriceOffers::accept($offer, [(string) $offer->lines->first()->id], (string) $this->buyer->id);
        $see(route('account.offers.show', $offer->number), 'price_offer.buy');
        $this->post(route('account.offers.buy', $offer->number));
        $see(route('shop.cart'), 'site.shop.cart_title');
    }

    /** Both new sets of tables down and up again with a talk, a used price and its order there. */
    public function test_the_tables_go_and_come_back_with_rows_in_place(): void
    {
        $offer = $this->offer();
        PriceOffers::take($this->business, $offer, $this->ownerId);
        $this->post(route('account.offers.buy', $offer->number));
        $part = $this->place(1850)->parts()->sole();
        $this->post(route('account.chats.store'), ['order' => $part->number, 'body' => 'কবে আসবে?'])->assertSessionHasNoErrors();
        $tables = [require app_path('Modules/ShopChats/Database/Migrations/2026_12_22_904000_create_shop_chats_tables.php'), require app_path('Modules/PriceOffers/Database/Migrations/2026_12_22_904100_create_price_offers_tables.php')];
        array_map(fn ($m) => $m->down(), array_reverse($tables));
        $this->assertFalse(Schema::hasTable('price_offers') || Schema::hasTable('shop_chats'));
        array_map(fn ($m) => $m->up(), $tables);
        $this->assertSame(0, PriceOffer::query()->count());
        $this->assertSame(9000, $part->lines()->sole()->rate_paisa);
    }
}
