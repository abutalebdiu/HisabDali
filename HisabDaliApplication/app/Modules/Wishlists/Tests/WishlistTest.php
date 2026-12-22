<?php

namespace App\Modules\Wishlists\Tests;

use App\Models\User;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingRefresh;
use App\Modules\Storefront\Tests\ShopTestSetup;
use App\Modules\Wishlists\Models\WishlistItem;
use App\Modules\Wishlists\Support\Wishlist;
use App\Modules\Wishlists\Support\WishlistNews;
use App\Modules\Wishlists\Support\WishlistSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M16.04 Saving products as a visitor and with an account, what the list says of each, news of them, the limit, the seller's count and the admin's page. Added by hand (batch 17). */
class WishlistTest extends TestCase
{
    use RefreshDatabase, ShopTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        WishlistSettings::fake();
        $this->openShop();
    }

    protected function tearDown(): void
    {
        WishlistSettings::fake(null);
        parent::tearDown();
    }

    private function buyer(array $with = []): User
    {
        return User::factory()->create($with + ['district' => null, 'upazila' => null]);
    }

    private function save(OnlineListing $listing)
    {
        return $this->post(route('shop.wishlist.toggle'), ['slug' => $listing->slug]);
    }

    /** Another price or stock, as a change of the product would leave it. @param array<string, mixed> $new */
    private function now(OnlineListing $listing, array $new): void
    {
        $listing->forceFill($new)->saveQuietly();
        if (isset($new['price_paisa'])) {
            $listing->variants()->update(['price_now_paisa' => $new['price_paisa']]);
        }
        Cache::flush();
    }

    private function heard(User $user): int
    {
        return DB::table('notifications')->where('user_id', $user->id)->where('type', 'wishlist.news')->count();
    }

    public function test_a_visitors_list_moves_into_the_account_with_the_price_of_that_day(): void
    {
        $rice = $this->onSale('কালিজিরা চাল');
        $lentil = $this->onSale('মসুর ডাল');
        $page = $this->get(route('shop.products'))->assertOk()->assertSee(route('shop.wishlist.toggle'))->getContent();
        $this->assertSame(0, substr_count($page, 'aria-pressed="true"'));
        $this->save($rice)->assertSessionHas('shop.wishlist', [$rice->slug]);
        $this->save($lentil);
        $this->get(route('shop.show', $rice->slug))->assertOk()->assertSee('পছন্দে রাখা আছে');
        $this->assertSame(2, substr_count($this->get(route('shop.products'))->getContent(), 'aria-pressed="true"'));
        $this->get(route('shop.wishlist'))->assertOk()->assertSee('কালিজিরা চাল')->assertSee('এই ব্রাউজারে');
        $this->assertSame(0, WishlistItem::query()->count());

        $this->now($rice, ['price_paisa' => 6000]);
        $buyer = $this->buyer();
        $this->actingAs($buyer, 'web');
        $this->get(route('shop.wishlist'))->assertRedirect(route('account.wishlist'));
        $page = $this->get(route('account.wishlist'))->assertOk()->assertSee('কালিজিরা চাল')->assertSee('মসুর ডাল');
        $page->assertSee('দাম কমেছে, রাখার সময় ছিল ৳৬৮')->assertSessionMissing('shop.wishlist');
        $this->assertSame([$rice->slug => 6800, $lentil->slug => 6800], WishlistItem::query()->orderBy('created_at')->orderBy('id')->pluck('price_paisa', 'slug')->all());
        $this->get(route('account.home'))->assertOk()->assertSee('২ টি');

        // Twice is off again; another person's list is another list.
        $this->save($lentil)->assertSessionHas('status', 'পছন্দের তালিকা থেকে সরানো হয়েছে।');
        $this->assertSame(1, WishlistItem::query()->count());
        $this->actingAs($this->buyer(), 'web');
        $this->get(route('account.wishlist'))->assertOk()->assertDontSee('কালিজিরা চাল')->assertSee('পছন্দের তালিকা খালি');
        $this->visitor();
        $this->get(route('account.wishlist'))->assertRedirect(route('login'));
    }

    public function test_the_list_says_sold_out_not_sold_and_not_to_your_district_and_one_press_puts_it_into_the_bag(): void
    {
        $rice = $this->onSale('কালিজিরা চাল');
        $out = $this->onSale('নাজিরশাইল চাল');
        $gone = $this->onSale('চিনিগুঁড়া চাল');
        $near = $this->onSale('লাউ', 'vegetables');
        $this->actingAs($buyer = $this->buyer(['district' => 'bogura']), 'web');
        foreach ([$rice, $out, $gone, $near] as $listing) {
            $this->save($listing)->assertSessionHasNoErrors();
        }
        $this->now($out, ['hold_reason' => 'stock']);
        $this->now($gone, ['status' => OnlineListing::PAUSED]);

        $page = $this->get(route('account.wishlist'))->assertOk()->assertSee('নাজিরশাইল চাল')->assertSee('এখন স্টকে নেই')->assertSee('চিনিগুঁড়া চাল')->assertSee('এখন আর বিক্রি হচ্ছে না')->assertSee('আপনার এলাকায় যায় না');
        // Newest first.
        $page->assertSeeInOrder(['লাউ', 'চিনিগুঁড়া চাল', 'নাজিরশাইল চাল', 'কালিজিরা চাল']);
        $this->post(route('shop.cart.add'), ['slug' => $rice->slug])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('cart_lines')->where('user_id', $buyer->id)->count());

        // One that is gone can be taken off, and not be put back.
        $this->save($gone)->assertSessionHasNoErrors();
        $this->save($gone)->assertNotFound();
        $this->post(route('shop.wishlist.toggle'), ['slug' => 'nothing-here'])->assertNotFound();
        $this->post(route('shop.wishlist.toggle'), ['slug' => ['a']])->assertSessionHasErrors('slug');
    }

    public function test_the_limit_for_visitors_and_accounts(): void
    {
        WishlistSettings::fake(['max' => 2]);
        [$a, $b, $c] = [$this->onSale('চাল এক'), $this->onSale('চাল দুই'), $this->onSale('চাল তিন')];
        $this->save($a);
        $this->save($b);
        $this->save($c)->assertSessionHasErrors(['slug' => 'সর্বোচ্চ ২ টি পণ্য রাখা যায়। আগে একটা সরান।']);

        $this->visitor();
        $buyer = $this->buyer();
        $this->actingAs($buyer, 'web');
        $this->save($c);
        $this->withSession(['shop.wishlist' => [$a->slug, $b->slug, $c->slug, 'no-such-thing'], 'shop.wishlist_prices' => [$a->slug => 100]]);
        $this->get(route('account.wishlist'))->assertOk();
        $this->assertEqualsCanonicalizing([$a->slug, $c->slug], WishlistItem::query()->where('user_id', $buyer->id)->pluck('slug')->all());
    }

    public function test_news_when_it_is_cheaper_or_back_once_a_day_and_only_to_those_who_want_it(): void
    {
        $rice = $this->onSale('কালিজিরা চাল', price: '100');
        $buyer = $this->buyer();
        $quiet = $this->buyer();
        foreach ([$buyer, $quiet] as $person) {
            $this->actingAs($person, 'web');
            $this->save($rice);
        }
        $this->post(route('account.wishlist.news'))->assertSessionHas('status', 'পছন্দের পণ্যের খবর আর যাবে না।');
        $this->assertSame(0, WishlistNews::run());

        // 4 percent is not enough, 5 is.
        $this->now($rice, ['price_paisa' => 9600]);
        $this->assertSame(0, WishlistNews::run());
        $this->now($rice, ['price_paisa' => 9500]);
        $this->assertSame([1, 0], [WishlistNews::run(), WishlistNews::run()]);
        $notice = DB::table('notifications')->where('user_id', $buyer->id)->where('type', 'wishlist.news')->sole();
        $this->assertSame(['in_app', 'কালিজিরা চাল এখন ৳৯৫, আগে ছিল ৳১০০।', route('shop.show', $rice->slug, absolute: false)], [$notice->channel, $notice->body, $notice->url]);

        // Half the price the same day waits for tomorrow.
        $this->now($rice, ['price_paisa' => 5000]);
        $this->assertSame(0, WishlistNews::run());
        $this->travel(25)->hours();
        Cache::flush();
        $this->assertSame([1, 0], [WishlistNews::run(), WishlistNews::run()]);

        // Sold out, and back two days later.
        $this->now($rice, ['hold_reason' => 'stock']);
        $this->assertSame(0, WishlistNews::run());
        $this->travel(48)->hours();
        $this->now($rice, ['hold_reason' => null]);
        $this->assertSame([1, 0], [WishlistNews::run(), WishlistNews::run()]);
        $this->assertSame([3, 0], [$this->heard($buyer), $this->heard($quiet)]);
        $this->assertStringContainsString('আবার স্টকে আছে, দাম ৳৫০', (string) DB::table('notifications')->where('user_id', $buyer->id)->orderByDesc('created_at')->orderByDesc('id')->value('body'));

        // On again; and off for everybody by the admin.
        $this->post(route('account.wishlist.news'), ['news' => 1]);
        $this->assertTrue(WishlistNews::wanted($quiet));
        WishlistSettings::fake(['tell_news' => 0]);
        $this->assertSame(0, WishlistNews::run());
        WishlistSettings::fake();
        $this->assertSame(1, WishlistNews::run());
        // Not sold: no news.
        $this->travel(48)->hours();
        $this->now($rice, ['price_paisa' => 100, 'status' => OnlineListing::PAUSED]);
        $this->assertSame(0, WishlistNews::run());
    }

    public function test_the_news_follow_a_real_change_of_the_product(): void
    {
        $rice = $this->onSale('কালিজিরা চাল', price: '100');
        $buyer = $this->buyer();
        $this->actingAs($buyer, 'web');
        $this->save($rice);
        $item = $rice->variants()->with('item')->first()->item;
        $item->forceFill(['sell_price' => '80'])->save();
        ListingRefresh::items((string) $rice->business_id, [(string) $item->id]);
        $this->assertSame(8000, $rice->refresh()->price_paisa);
        Cache::flush();
        $this->assertSame(1, WishlistNews::run());
    }

    public function test_the_seller_sees_a_number_and_the_admin_the_most_saved(): void
    {
        $rice = $this->onSale('কালিজিরা চাল');
        $buyers = [$this->buyer(['name' => 'সালমা বেগম']), $this->buyer()];
        foreach ($buyers as $buyer) {
            $this->actingAs($buyer, 'web');
            $this->save($rice);
        }
        $this->assertSame(2, Wishlist::countOf($rice));
        $this->backAs($this->owner);
        $this->get(route('panel.online_listings.show', $rice))->assertOk()->assertSee('২ জন এটা পছন্দের তালিকায় রেখেছেন')->assertDontSee('সালমা');

        $this->signInAdmin(['content']);
        $this->get(route('admin.wishlists.index'))->assertOk()->assertSee('কালিজিরা চাল')->assertDontSee('সালমা');
        $this->put(route('admin.wishlists.save'), ['max' => 5, 'drop_percent' => 5])->assertForbidden();
        $this->signInAdmin(['support']);
        $this->get(route('admin.wishlists.index'))->assertForbidden();
        $this->signInAdmin();
        $this->put(route('admin.wishlists.save'), ['max' => '০', 'drop_percent' => '৫'])->assertSessionHasErrors('max');
        $this->put(route('admin.wishlists.save'), ['max' => '৫০', 'drop_percent' => '১০'])->assertSessionHasNoErrors();
        WishlistSettings::fake(null);
        $this->assertSame([50, 10, 0], [WishlistSettings::get('max'), WishlistSettings::get('drop_percent'), WishlistSettings::get('tell_news')]);
    }

    public function test_the_list_goes_with_the_account_and_is_in_its_export(): void
    {
        $rice = $this->onSale('কালিজিরা চাল');
        $buyer = $this->buyer();
        $this->actingAs($buyer, 'web');
        $this->save($rice);
        $this->post(route('account.wishlist.news'));
        $this->assertSame('কালিজিরা চাল', collect(ExportSets::personal($buyer))->firstWhere('key', 'wishlist')['query']->first()->name);
        $request = AccountDeletion::request($buyer, 'web', null);
        $this->travel(60)->days();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $this->assertSame([0, 0], [WishlistItem::query()->count(), DB::table('wishlist_stops')->count()]);
    }

    public function test_the_pages_in_english(): void
    {
        $rice = $this->onSale('কালিজিরা চাল', fields: ['name_en' => 'Kalijira rice']);
        $out = $this->onSale('নাজিরশাইল চাল');
        $this->actingAs($this->buyer(['locale' => 'en']), 'web');
        $this->save($rice);
        $this->save($out);
        $this->now($out, ['hold_reason' => 'stock']);
        $this->now($rice, ['price_paisa' => 7000]);
        $html = $this->withSession(['locale' => 'en'])->get(route('account.wishlist'))->assertOk()->assertSee('Kalijira rice')->assertSee('Sold out now')->assertSee('Dearer: it was ৳68')->getContent();
        $this->assertDoesNotMatchRegularExpression('/wishlist\.[a-z_]+/', strip_tags($html));
        $this->signInAdmin();
        $html = $this->withSession(['locale' => 'en'])->get(route('admin.wishlists.index'))->assertOk()->assertSee('Saved by the most people')->getContent();
        $this->assertDoesNotMatchRegularExpression('/wishlist\.[a-z_]+/', strip_tags($html));
    }
}
