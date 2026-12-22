<?php

namespace App\Modules\ShopReviews\Tests;

use App\Models\User;
use App\Modules\OrderReturns\Support\OrderReturns;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\ShopReviews\Models\RatingSum;
use App\Modules\ShopReviews\Models\SellerRating;
use App\Modules\ShopReviews\Models\ShopReview;
use App\Modules\ShopReviews\Models\ShopReviewPhoto;
use App\Modules\ShopReviews\Models\ShopReviewVersion;
use App\Modules\ShopReviews\Support\RatingSums;
use App\Modules\ShopReviews\Support\Reviews;
use App\Modules\ShopReviews\Support\ReviewSettings;
use App\Support\Site\ShopCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M20.03 Who may review, once, in time; changing it; pictures; the seller's stars; what everybody reads; the reminder. Added by hand (batch 17). */
class BuyerReviewsTest extends TestCase
{
    use RefreshDatabase, ReviewTestSetup;

    public function test_only_after_the_goods_came_one_review_with_photos_and_everybody_reads_it(): void
    {
        $this->asBuyer($this->buyer);
        $part = $this->sent([], 1);
        $this->get(route('shop.order', $part->shopOrder->number))->assertOk()->assertDontSee('রিভিউ লিখুন');
        $this->review($part)->assertSessionHasErrors('review');
        $this->assertSame(0, ShopReview::query()->count());

        SellerOrders::delivered($this->business, $part, $this->cash, $this->ownerId);
        $part->refresh();
        $this->get(route('shop.order', $part->shopOrder->number))->assertOk()->assertSee('রিভিউ লিখুন');
        $this->get(route('account.reviews'))->assertOk()->assertSee('মসুর ডাল')->assertSee('রিভিউ লিখুন');
        $this->get(route('shop.order.review', [$part->shopOrder->number, $part->number]))->assertOk()->assertSee('পণ্যটা কেমন')->assertSee('কথাবার্তা')->assertHeader('Cache-Control', 'no-store, private');

        $review = $this->reviewed(['photos' => [$this->picture(), $this->picture('two.png')]], $part);
        $this->assertSame([4, 'করিম', 'dhaka', (string) $this->buyer->id, (string) $this->listing->id], [$review->stars, $review->shown_name, $review->district, (string) $review->user_id, (string) $review->online_listing_id]);
        $this->assertSame([2, 4], [$review->photos()->count(), $this->files()]);
        $this->assertSame(1, $this->heard($this->ownerId, 'review.for_seller'));

        $this->visitor();
        $page = $this->get(route('shop.show', $this->listing->slug))->assertOk()->assertSee('ডালটা পরিষ্কার')->assertSee('এখান থেকে কেনা')->assertSee('করিম, ঢাকা')->assertDontSee('করিম মিয়া')->assertDontSee('01712345678')->assertDontSee('০১৭১২');
        // One review is too few for an average.
        $page->assertSee('গড় দেখানো হবে ৩ টি রিভিউ হলে');
        $photo = ShopReviewPhoto::query()->firstOrFail();
        $this->get(route('shop.reviews.photo', [$review->id, $photo->id, 'large']))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame(900, getimagesizefromstring($this->get(route('shop.reviews.photo', [$review->id, $photo->id, 'large']))->streamedContent())[0]);
        $this->get(route('shop.product_reviews', $this->listing->slug))->assertOk()->assertSee('ডালটা পরিষ্কার');
    }

    public function test_a_second_one_changes_the_first_for_some_days_and_the_old_words_are_kept(): void
    {
        $part = $this->got($this->buyer);
        $review = $this->reviewed(['photos' => [$this->picture()]], $part);
        $photo = (string) $review->photos()->value('id');
        $this->travel(2)->days();

        // The same again changes nothing.
        $this->reviewed([], $part);
        $this->assertSame([0, null], [ShopReviewVersion::query()->count(), $review->refresh()->changed_at]);

        $this->reviewed(['stars' => 2, 'body' => 'রান্নার পর দেখি পাথর আছে', 'photos' => [$this->picture(), $this->picture()], 'drop' => [$photo]], $part);
        $this->assertSame([1, 2, 'রান্নার পর দেখি পাথর আছে'], [ShopReview::query()->count(), $review->refresh()->stars, $review->body]);
        $old = ShopReviewVersion::query()->sole();
        $this->assertSame([4, 'ডালটা পরিষ্কার, ওজনও ঠিক ছিল', 1], [$old->stars, $old->body, $old->photos]);
        $this->assertSame([2, 4], [$review->photos()->count(), $this->files()]);
        $sum = RatingSums::ofListing($this->listing);
        $this->assertSame([1, 2, 1, 0], [$sum->reviews, $sum->stars, $sum->s2, $sum->s4]);

        // Too many pictures altogether.
        $this->review($part, ['stars' => 2, 'photos' => [$this->picture(), $this->picture()]])->assertSessionHasErrors('photos');
        $this->assertSame([2, 4], [$review->photos()->count(), $this->files()]);

        $this->travel(6)->days();
        $this->review($part, ['stars' => 5])->assertSessionHasErrors('review');
        $this->assertSame(2, $review->refresh()->stars);
        $this->get(route('shop.order.review', [$part->shopOrder->number, $part->number]))->assertOk()->assertDontSee('রিভিউ বদলান')->assertSee('রান্নার পর দেখি পাথর আছে');
    }

    public function test_a_visitor_reviews_in_the_browser_of_the_order_and_a_stranger_does_not(): void
    {
        $part = $this->got();
        $review = $this->reviewed(['stars' => 5], $part);
        $this->assertNull($review->user_id);

        session()->flush();
        $this->get(route('shop.order.review', [$part->shopOrder->number, $part->number]))->assertNotFound();
        $this->review($part)->assertNotFound();
        $this->asBuyer();
        $this->review($part)->assertNotFound();
        $this->post(route('shop.order.rate', [$part->shopOrder->number, $part->number]), ['as_described' => 1, 'sending' => 1, 'talking' => 1])->assertNotFound();
        $this->assertSame([1, 0], [ShopReview::query()->count(), SellerRating::query()->count()]);

        // A line of somebody else's order does not fit into one's own.
        $mine = $this->got($this->buyer);
        $this->post(route('shop.order.review.save', [$mine->shopOrder->number, $mine->number, $part->lines->first()->id]), ['stars' => 1])->assertSessionHasErrors('review');
        $this->assertSame(1, ShopReview::query()->count());
    }

    public function test_people_of_the_shop_do_not_review_it_not_even_as_a_visitor(): void
    {
        $part = $this->got($this->owner['user']);
        $this->review($part)->assertSessionHasErrors(['review' => 'আপনি এই দোকানের লোক, তাই এর রিভিউ দিতে পারবেন না।']);

        $part = $this->got(null, ['mobile' => $this->owner['user']->localMobile()]);
        $this->review($part)->assertSessionHasErrors('review');
        $this->post(route('shop.order.rate', [$part->shopOrder->number, $part->number]), ['as_described' => 5, 'sending' => 5, 'talking' => 5])->assertSessionHasErrors('review');
        $this->assertSame([0, 0], [ShopReview::query()->count(), SellerRating::query()->count()]);
    }

    public function test_wrong_stars_long_words_and_files_that_are_no_pictures_are_refused_and_late_is_late(): void
    {
        $part = $this->got($this->buyer);
        $this->review($part, ['stars' => null])->assertSessionHasErrors('stars');
        $this->review($part, ['stars' => '৬'])->assertSessionHasErrors('stars');
        $this->review($part, ['stars' => 0])->assertSessionHasErrors('stars');
        $this->review($part, ['body' => str_repeat('ক', 1001)])->assertSessionHasErrors('body');
        $this->review($part, ['photos' => [UploadedFile::fake()->create('page.html', 5, 'text/html')]])->assertSessionHasErrors('photos.0');
        $this->review($part, ['photos' => array_fill(0, 4, $this->picture())])->assertSessionHasErrors('photos');
        $this->assertSame([0, 0], [ShopReview::query()->count(), $this->files()]);

        $this->travel(61)->days();
        $this->review($part, ['photos' => [$this->picture()]])->assertSessionHasErrors('review');
        $this->assertSame([0, 0], [ShopReview::query()->count(), $this->files()]);
        $this->get(route('shop.order.review', [$part->shopOrder->number, $part->number]))->assertOk()->assertSee('পণ্য পাওয়ার ৬০ দিন পর আর রিভিউ লেখা যায় না');
        $this->get(route('account.reviews'))->assertOk()->assertSee('রিভিউ দেওয়ার মতো কোনো কেনাকাটা এখন নেই');
    }

    public function test_the_average_shows_from_three_on_cards_pages_and_in_the_order_of_the_list(): void
    {
        $other = $this->makeListing($this->makeItem('ছোলার ডাল'));
        $this->another(5);
        $this->another(5);
        $this->assertNull(ShopCatalog::find($this->listing->slug)['rating']);
        $this->visitor();
        config(['hisabdali.storefront.sample_products' => false]);
        $this->assertNotContains('rating', ShopCatalog::sorts());

        $this->another(4);
        Cache::flush();
        $sum = RatingSums::ofListing($this->listing);
        // 14 / 3 = 4.66: cut, not rounded up.
        $this->assertSame([3, 14, 46, '৪.৬'], [$sum->reviews, $sum->stars, $sum->tenths(), $sum->average()]);
        $product = ShopCatalog::find($this->listing->slug);
        $this->assertSame([4.6, 3], [$product['rating'], $product['reviews']]);

        $this->assertContains('rating', ShopCatalog::sorts());
        $other->forceFill(['sold_count' => 900])->save();
        $this->assertSame([$this->listing->slug, $other->slug], array_column(ShopCatalog::search(null, null, ['sort' => 'rating'])->items(), 'slug'));
        $this->assertSame($other->slug, ShopCatalog::search(null, null, ['sort' => 'popular'])->items()[0]['slug']);
        $this->visitor();
        $this->get(route('shop.products', ['sort' => 'rating']))->assertOk()->assertSee('৪.৬');
        $this->get(route('shop.show', $this->listing->slug))->assertOk()->assertSee('৪.৬')->assertSee('৩ টি রিভিউ');
        $this->get(route('shop.product_reviews', [$this->listing->slug, 'stars' => '৪']))->assertOk()->assertSee('শুধু ৪ তারার রিভিউ');
    }

    public function test_stars_for_the_seller_once_for_a_part(): void
    {
        $part = $this->got($this->buyer);
        $to = route('shop.order.rate', [$part->shopOrder->number, $part->number]);
        $this->post($to, ['as_described' => 5, 'sending' => '৩'])->assertSessionHasErrors('talking');
        $this->post($to, ['as_described' => 5, 'sending' => '৩', 'talking' => 4])->assertSessionHasNoErrors();
        $this->post($to, ['as_described' => 5, 'sending' => 2, 'talking' => 4])->assertSessionHasNoErrors();
        $row = SellerRating::query()->sole();
        $this->assertSame([5, 2, 4], [$row->as_described, $row->sending, $row->talking]);
        $sum = RatingSums::ofShop($this->business);
        $this->assertSame([1, 5, 2, 4, null], [$sum->ratings, $sum->as_described, $sum->sending, $sum->talking, $sum->part('sending')]);

        $this->travel(8)->days();
        $this->post($to, ['as_described' => 1, 'sending' => 1, 'talking' => 1])->assertSessionHasErrors('review');
        $this->assertSame(2, $row->refresh()->sending);
    }

    public function test_a_review_of_returned_goods_stays_with_a_mark(): void
    {
        $part = $this->got($this->buyer);
        $review = $this->reviewed(['stars' => 1], $part);
        $return = OrderReturns::ask($part, [(string) $part->lines->first()->id => 1000], 'wrong', null, (string) $this->buyer->id);
        $this->assertSame([], Reviews::returned([$review]));
        DB::table('order_returns')->where('id', $return->id)->update(['state' => 'done', 'closed_at' => now()]);
        $this->assertCount(1, Reviews::returned([$review]));
        $this->visitor();
        $this->get(route('shop.show', $this->listing->slug))->assertOk()->assertSee('পণ্যটা পরে ফেরত দেওয়া হয়েছে');
    }

    public function test_one_reminder_in_the_app_unless_switched_off_reviewed_or_complained(): void
    {
        $part = $this->got($this->buyer);
        $quiet = User::factory()->create();
        $this->got($quiet);
        $this->post(route('account.reviews.reminder'))->assertRedirect(route('account.reviews'));
        $this->another(5);
        $this->got();
        $this->assertSame(0, Reviews::remind());

        $this->travel(3)->days();
        $this->travel(1)->minutes();
        $this->assertSame(1, Reviews::remind());
        $this->assertSame(0, Reviews::remind());
        $this->assertSame([1, 0], [$this->heard((string) $this->buyer->id, 'review.remind'), $this->heard((string) $quiet->id, 'review.remind')]);
        $this->assertSame(0, DB::table('notifications')->where('type', 'review.remind')->where('channel', 'push')->count());

        // It is read on the website by somebody without a business, and leads to the form.
        $this->asBuyer($this->buyer);
        $this->get(route('account.home'))->assertOk()->assertSee('আমার খবর');
        $notice = DB::table('notifications')->where('user_id', $this->buyer->id)->where('type', 'review.remind')->sole();
        $this->get(route('account.notices'))->assertOk()->assertSee('কেমন ছিল?');
        $this->get(route('account.notices.open', $notice->id))->assertRedirect(route('shop.order.review', [$part->shopOrder->number, $part->number], absolute: false));
        $this->asBuyer($quiet);
        $this->get(route('account.notices.open', $notice->id))->assertNotFound();
        $this->get(route('account.notices'))->assertOk()->assertDontSee('কেমন ছিল?');
        $this->post(route('account.reviews.reminder'), ['remind' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(Reviews::reminds($quiet));

        ReviewSettings::fake(['remind_days' => 0]);
        $this->assertSame(0, Reviews::remind());
    }

    public function test_the_figures_are_counted_again_and_the_first_name_alone_is_shown(): void
    {
        foreach (['মোঃ করিম মিয়া' => 'করিম', 'মো. আবু তালেব' => 'আবু', 'Md. Rahim Uddin' => 'Rahim', 'সালমা' => 'সালমা', '01712345678' => '', '' => '', 'মোঃ' => ''] as $name => $first) {
            $this->assertSame($first, Reviews::firstName((string) $name));
        }

        $this->another(5);
        RatingSum::query()->update(['reviews' => 99, 'stars' => 1]);
        $this->another(3);
        $sum = RatingSums::ofListing($this->listing);
        $this->assertSame([2, 8, 1, 1, 0], [$sum->reviews, $sum->stars, $sum->s5, $sum->s3, $sum->hidden]);
        $this->assertSame(2, RatingSum::query()->count());
    }

    public function test_every_page_in_english_without_a_missing_word(): void
    {
        $part = $this->got($this->buyer);
        $this->reviewed(['photos' => [$this->picture()]], $part);
        $this->post(route('shop.order.rate', [$part->shopOrder->number, $part->number]), ['as_described' => 5, 'sending' => 4, 'talking' => 4]);
        ReviewSettings::fake(['shown_from' => 1]);
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        $this->buyer->forceFill(['locale' => 'en'])->save();

        foreach ([route('shop.order.review', [$part->shopOrder->number, $part->number]), route('shop.order', $part->shopOrder->number), route('account.reviews'), route('account.notices'), route('account.home'), route('shop.show', $this->listing->slug),
            route('shop.product_reviews', $this->listing->slug), route('shop.reviews.rules')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/(shop_review|my_notices|wishlist)\.[a-z_]+/', strip_tags($html), $url);
        }
        $this->get(route('shop.reviews.rules'))->assertSee('Few stars are never a reason')->assertSee('within 60 days');
    }
}
