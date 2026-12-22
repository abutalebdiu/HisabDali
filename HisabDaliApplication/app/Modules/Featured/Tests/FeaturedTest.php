<?php

namespace App\Modules\Featured\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\User;
use App\Modules\Featured\Models\FeaturedListing;
use App\Modules\Featured\Support\FeaturedListings;
use App\Modules\Featured\Support\FeaturedSettings;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingRefresh;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\Notifications\Models\Notification;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Modules\Storefront\Tests\ShopTestSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M21.03 Products in front: asking and paying, the admin's check, who is shown and how it is labelled, what may never be, the figures. Added by hand (batch 18). */
class FeaturedTest extends TestCase
{
    use RefreshDatabase;
    use ShopTestSetup;

    private const PAID = ['method' => 'bkash', 'sender_account' => '০১৮১১২২৩৩৪৪', 'txn_id' => 'fe7a2c9x1q', 'paid_on' => '2026-12-22'];

    private const ON = ['on' => true, 'sell' => true, 'price_home' => 5000, 'price_category' => 2050];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        // A Tuesday, 12:00 in Dhaka.
        Carbon::setTestNow(Carbon::parse('2026-12-22 06:00:00'));
        FeaturedSettings::fake(self::ON);
        $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 13)');
        $this->openShop();
    }

    protected function tearDown(): void
    {
        FeaturedSettings::fake(null);
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function choice(OnlineListing $listing, array $over = []): array
    {
        return $over + ['listing' => (string) $listing->id, 'place' => 'home', 'from' => '2026-12-22', 'days' => '৫'];
    }

    private function ask(OnlineListing $listing, array $over = []): TestResponse
    {
        return $this->post(route('panel.featured.store'), $this->choice($listing, $over) + ['seen_paisa' => '25000'] + self::PAID);
    }

    /** Free ones by the admin, the quick way. */
    private function free(OnlineListing $listing, string $place = 'home', int $days = 5, string $from = '2026-12-22'): FeaturedListing
    {
        return FeaturedListings::free($listing, $place, $from, $days, 'পরীক্ষা', (string) $this->admin->id);
    }

    private function heard(User $user, string $type = 'featured.for_seller'): int
    {
        return Notification::query()->where('user_id', $user->id)->where('type', $type)->where('channel', 'in_app')->count();
    }

    private function figures(FeaturedListing $row): array
    {
        $sum = DB::table('featured_days')->where('featured_listing_id', $row->id)->selectRaw('coalesce(sum(views), 0) as v, coalesce(sum(presses), 0) as p')->first();

        return [(int) $sum->v, (int) $sum->p];
    }

    /** Both languages, no word missing. */
    private function reads(string $url): TestResponse
    {
        foreach (['en', 'bn'] as $locale) {
            $page = $this->withSession(['locale' => $locale])->get($url)->assertOk();
            $this->assertDoesNotMatchRegularExpression('/\b(featured|sms_payments|invoice_payments|ui)\.[a-z_]+(\.[a-z_]+)*\b/', strip_tags((string) preg_replace('/<script.*?<\/script>/s', '', $page->getContent())), $url);
        }

        return $page;
    }

    public function test_it_starts_off_and_cannot_be_sold_without_a_price(): void
    {
        FeaturedSettings::fake(null);
        $rice = $this->onSale('মিনিকেট চাল');
        $this->assertFalse(FeaturedSettings::get('on') || FeaturedSettings::get('sell'));
        $this->backAs($this->owner);
        $this->reads(route('panel.featured.index'))->assertSee(__('featured.panel.off', [], 'bn'))->assertDontSee(route('panel.featured.create'));
        $this->get(route('panel.featured.create'))->assertRedirect(route('panel.featured.index'));
        $this->ask($rice)->assertSessionHasErrors('place');
        $this->assertSame(0, FeaturedListing::query()->count());

        $this->signInAdmin();
        $this->reads(route('admin.featured.settings'));
        $form = ['slots_home' => '২', 'slots_category' => '3', 'slots_search' => '3', 'days_min' => '3', 'days_max' => '30', 'days_ahead' => '14', 'max_open' => '10'];
        $save = route('admin.featured.settings.save');
        $this->put($save, $form + ['on' => 1, 'sell' => 1])->assertSessionHasErrors('sell');
        $this->put($save, $form + ['sell' => 1, 'price_home' => '50'])->assertSessionHasErrors('sell');
        $this->put($save, ['days_min' => '40'] + $form)->assertSessionHasErrors('days_max');
        $this->put($save, $form + ['on' => 1, 'sell' => 1, 'price_home' => '৫০.৫০', 'never' => ['x']])->assertSessionHasErrors('never.0');
        $this->put($save, $form + ['on' => 1, 'sell' => 1, 'price_home' => '৫০.৫০'])->assertSessionHasNoErrors();
        FeaturedSettings::fake(null);
        $this->assertSame([true, 5050, null, 2], [FeaturedSettings::get('on'), FeaturedSettings::price('home'), FeaturedSettings::price('search'), FeaturedSettings::get('slots_home')]);
        $this->assertSame(['home' => 5050], FeaturedSettings::offered());
        $this->assertDatabaseHas('audit_logs', ['event' => 'platform.featured.settings.updated']);
        // One who only looks.
        $this->signInAdmin(['content']);
        $this->get(route('admin.featured.settings'))->assertOk()->assertSee(__('featured.settings.only'));
        $this->put($save, $form)->assertForbidden();
        $this->signInAdmin(['support']);
        $this->get(route('admin.featured.index'))->assertForbidden();
    }

    public function test_a_seller_asks_pays_and_the_admin_checks_the_money(): void
    {
        $rice = $this->onSale('মিনিকেট চাল');
        $this->backAs($this->owner);
        $this->reads(route('panel.featured.create'))->assertSee('মিনিকেট চাল')->assertDontSee('id="pay"', false);
        $page = $this->reads(route('panel.featured.create', $this->choice($rice)))->assertSee('id="pay"', false)->assertSee('৳২৫০.০০');
        $this->get(route('panel.featured.create', $this->choice($rice, ['days' => '2'])))->assertOk()->assertDontSee('id="pay"', false)->assertSee(__('featured.errors.days', ['min' => '৩', 'max' => '৩০']));
        $this->get(route('panel.featured.create', $this->choice($rice, ['place' => 'search'])))->assertSee(__('featured.errors.not_offered'));
        $this->get(route('panel.featured.create', $this->choice($rice, ['from' => '2026-12-21'])))->assertDontSee('id="pay"', false);
        $this->get(route('panel.featured.create', $this->choice($rice, ['from' => '2027-02-21'])))->assertDontSee('id="pay"', false);
        $this->get(route('panel.featured.create', ['listing' => ['x'], 'days' => 'y']))->assertOk();

        // Another sum than the one that was shown, a bad ID, then right.
        $this->post(route('panel.featured.store'), $this->choice($rice) + ['seen_paisa' => '100'] + self::PAID)->assertSessionHasErrors('txn_id');
        $this->ask($rice, ['txn_id' => 'x'])->assertSessionHasErrors('txn_id');
        $this->ask($rice)->assertSessionHasNoErrors()->assertSessionHas('success');
        $row = FeaturedListing::query()->sole();
        $this->assertSame(['waiting', 'FE7A2C9X1Q', 5000, 25000, 5, '2026-12-26', '3344'], [$row->state, $row->txn_id, $row->day_paisa, $row->fee_paisa, $row->days, $row->to_on->toDateString(), $row->sender_last4]);
        $this->assertStringNotContainsString('1811223344', (string) DB::table('featured_listings')->value('sender_account'));
        $this->ask($rice, ['txn_id' => 'FE7A2C9X2Q'])->assertSessionHasErrors('place');
        $this->ask($rice, ['place' => 'category', 'seen_paisa' => '10250'])->assertSessionHasErrors('txn_id');
        $this->assertTrue(SmsOrders::txnUsed('bkash', 'FE7A2C9X1Q'));
        $this->visitor();
        $this->get(route('shop.index'))->assertOk()->assertDontSee('/shop/ad/')->assertDontSee(__('featured.site.title'));

        // The admin comes three days late: not a day is lost.
        Carbon::setTestNow(now()->addDays(3));
        $this->signInAdmin(['finance']);
        $this->assertSame(1, $this->heard($this->admin, 'payment.for_finance'));
        $this->reads(route('admin.featured.index'))->assertSee('FE7A2C9X1Q');
        $this->reads(route('admin.featured.show', $row))->assertSee(__('sms_payments.approve_button', [], 'bn'));
        $approve = route('admin.featured.approve', $row);
        $this->patch($approve, ['amount_received' => '২৪০'])->assertSessionHasErrors('note');
        $this->patch($approve, ['amount_received' => '২৪০', 'note' => 'চার্জ কেটেছে', 'txn_id_corrected' => 'fe7a 2c9x 3q'])->assertSessionHasNoErrors();
        $row->refresh();
        $this->assertSame(['approved', 24000, 'FE7A2C9X3Q', 'FE7A2C9X1Q', '2026-12-25', '2026-12-29', 'running'], [$row->state, $row->received_paisa, $row->txn_id, $row->txn_id_claimed, $row->from_on->toDateString(), $row->to_on->toDateString(), $row->stage()]);
        $this->assertTrue(SmsOrders::txnUsed('bkash', 'FE7A2C9X1Q') && SmsOrders::txnUsed('bkash', 'FE7A2C9X3Q'));
        $this->patch($approve, ['amount_received' => '250'])->assertSessionHasErrors('state');
        $this->patch(route('admin.featured.stop', $row), ['stop_reason' => 'এমনি'])->assertForbidden();
        $this->assertSame(1, $this->heard($this->owner['user']));

        $this->visitor();
        $this->get(route('shop.index'))->assertOk()->assertSee(route('shop.ad', $row))->assertSee('>বিজ্ঞাপন</span>', false);
        // It ends by itself, and can be asked for again.
        Carbon::setTestNow(Carbon::parse('2026-12-29 17:59:00'));
        $this->assertSame(0, FeaturedListings::run()['ended']);
        Carbon::setTestNow(Carbon::parse('2026-12-29 18:01:00'));
        $this->visitor();
        $this->get(route('shop.index'))->assertDontSee(route('shop.ad', $row));
        $this->assertSame([1, 0], [FeaturedListings::run()['ended'], FeaturedListings::run()['ended']]);
        $this->assertSame([FeaturedListing::ENDED, 2], [$row->refresh()->state, $this->heard($this->owner['user'])]);
        $this->backAs($this->owner);
        $this->reads(route('panel.featured.show', $row));
        $this->ask($rice, ['from' => '2026-12-30', 'txn_id' => 'FE7A2C9X4Q'])->assertSessionHasNoErrors();
    }

    public function test_refusing_own_business_and_other_shops(): void
    {
        $rice = $this->onSale('মিনিকেট চাল');
        $this->backAs($this->owner);
        $this->ask($rice)->assertSessionHasNoErrors();
        $row = FeaturedListing::query()->sole();

        // Another shop sees nothing of it, and cannot put this one's product in front.
        $other = $this->newSeller('bogura', 'করিম স্টোর', 'karim');
        $this->get(route('panel.featured.show', $row))->assertNotFound();
        $this->get(route('panel.featured.index'))->assertDontSee('মিনিকেট চাল');
        $this->ask($rice, ['txn_id' => 'FE7A2C9X9Q'])->assertNotFound();
        $this->get(route('panel.featured.create', $this->choice($rice)))->assertOk()->assertDontSee('id="pay"', false);
        // A viewer looks and cannot ask; without the module nobody.
        $this->signInStaff($other['business'], 'viewer');
        $this->get(route('panel.featured.index'))->assertOk();
        $this->get(route('panel.featured.create'))->assertForbidden();
        $this->ask($rice)->assertForbidden();
        $this->visitor();
        $this->get(route('panel.featured.index'))->assertRedirect();
        $this->get(route('shop.ad', $row))->assertNotFound();

        $admin = $this->signInAdmin();
        Business::query()->whereKey($row->business_id)->update(['owner_id' => $admin->id]);
        $this->patch(route('admin.featured.approve', $row), ['amount_received' => '250'])->assertSessionHasErrors('state');
        $this->patch(route('admin.featured.reject', $row), ['reject_reason' => 'টাকা আসেনি'])->assertSessionHasErrors('state');
        Business::query()->whereKey($row->business_id)->update(['owner_id' => $this->owner['user']->id]);
        $this->patch(route('admin.featured.reject', $row), [])->assertSessionHasErrors('reject_reason');
        $this->patch(route('admin.featured.reject', $row), ['reject_reason' => 'টাকা আসেনি'])->assertSessionHasNoErrors();
        $this->backAs($this->owner);
        $this->get(route('panel.featured.show', $row))->assertOk()->assertSee('টাকা আসেনি');
        // The refused ID is used up.
        $this->ask($rice)->assertSessionHasErrors('txn_id');
    }

    public function test_free_ones_are_labelled_stop_and_are_not_shown_when_off_sale(): void
    {
        $rice = $this->onSale('মিনিকেট চাল');
        $admin = $this->signInAdmin();
        $this->reads(route('admin.featured.create'));
        $send = fn (array $over = []) => $this->post(route('admin.featured.store'), $over + ['product' => 'https://hisabdali.com/shop/products/'.$rice->slug.'?x=1', 'place' => 'home', 'from' => '2026-12-22', 'days' => '৭', 'note' => 'নতুন চাষি']);
        $send(['product' => 'none-such'])->assertSessionHasErrors('product');
        $send(['from' => '2026-12-20'])->assertSessionHasErrors('from');
        $send()->assertSessionHasNoErrors();
        $send()->assertSessionHasErrors('place');
        $row = FeaturedListing::query()->sole();
        $this->assertSame([true, 0, 'approved', null], [$row->is_free, $row->fee_paisa, $row->state, $row->txn_id]);
        $this->reads(route('admin.featured.show', $row))->assertSee(__('featured.free', [], 'bn'));

        $this->visitor();
        $this->withSession(['locale' => 'en'])->get(route('shop.index'))->assertSee('>Sponsored</span>', false)->assertSee(route('shop.ad', $row));
        // Out of stock, the seller stopped, the whole thing off: not shown.
        $rice->forceFill(['hold_reason' => 'stock'])->save();
        $this->visitor();
        $this->get(route('shop.index'))->assertDontSee(route('shop.ad', $row));
        $rice->forceFill(['hold_reason' => null])->save();
        DB::table('seller_profiles')->where('business_id', $rice->business_id)->update(['status' => 'suspended']);
        $this->visitor();
        $this->get(route('shop.index'))->assertDontSee(route('shop.ad', $row));
        DB::table('seller_profiles')->where('business_id', $rice->business_id)->update(['status' => 'approved']);
        FeaturedSettings::fake(['on' => false]);
        $this->visitor();
        $this->get(route('shop.index'))->assertDontSee(route('shop.ad', $row));
        FeaturedSettings::fake(self::ON);
        $this->visitor();
        $this->get(route('shop.index'))->assertSee(route('shop.ad', $row));

        $this->actingAs($admin, 'admin');
        $this->signInAdmin();
        $this->patch(route('admin.featured.stop', $row), [])->assertSessionHasErrors('stop_reason');
        $this->patch(route('admin.featured.stop', $row), ['stop_reason' => 'ভুল ছবি'])->assertSessionHasNoErrors();
        $this->patch(route('admin.featured.stop', $row), ['stop_reason' => 'ভুল ছবি'])->assertSessionHasErrors('stop_reason');
        $this->visitor();
        $this->get(route('shop.index'))->assertDontSee(route('shop.ad', $row));
        // Its old link still goes to the product.
        $this->get(route('shop.ad', $row))->assertRedirect(route('shop.show', $rice->slug));
    }

    public function test_on_top_of_a_category_and_a_search_only_where_it_fits(): void
    {
        $rice = $this->onSale('মিনিকেট চাল');
        $honey = $this->onSale('সুন্দরবনের মধু', 'grocery');
        $local = $this->onSale('দেশি লাউ', 'vegetables');
        $inCategory = $this->free($rice, 'category');
        $inSearch = $this->free($honey, 'search');
        $nearOnly = $this->free($local, 'search');
        $this->visitor();
        $slug = $rice->category->parent ? strtr($rice->category->parent->key, '_', '-') : strtr($rice->category->key, '_', '-');

        $this->get(route('shop.products', ['category' => $slug]))->assertOk()->assertSee(route('shop.ad', $inCategory))->assertDontSee(route('shop.ad', $inSearch));
        $this->get(route('shop.products', ['category' => $slug, 'page' => 2]))->assertDontSee(route('shop.ad', $inCategory));
        $this->get(route('shop.products', ['category' => $slug, 'min' => 500]))->assertDontSee(route('shop.ad', $inCategory));
        $this->get(route('shop.products'))->assertDontSee('/shop/ad/');
        foreach (['shop.products', 'search'] as $page) {
            $this->get(route($page, ['q' => 'মধু']))->assertOk()->assertSee(route('shop.ad', $inSearch));
            $this->get(route($page, ['q' => 'চাল']))->assertOk()->assertDontSee('/shop/ad/');
        }
        // Sent in its own district only.
        $this->get(route('shop.products', ['q' => 'লাউ']))->assertSee(route('shop.ad', $nearOnly));
        $this->post(route('shop.location'), ['district' => 'sylhet']);
        $this->get(route('shop.products', ['q' => 'লাউ']))->assertDontSee(route('shop.ad', $nearOnly));
        $this->get(route('shop.products', ['q' => 'লাউ', 'all' => 1]))->assertDontSee(route('shop.ad', $nearOnly));
    }

    public function test_they_take_turns_and_figures_hold_no_person(): void
    {
        FeaturedSettings::fake(['slots_home' => 2] + self::ON);
        $rows = array_map(fn (string $name) => $this->free($this->onSale($name)), ['চাল এক', 'চাল দুই', 'চাল তিন']);
        $this->visitor();
        for ($i = 0; $i < 6; $i++) {
            $html = $this->get(route('shop.index'))->assertOk()->getContent();
            $this->assertSame(2, count(array_filter($rows, fn ($r) => str_contains($html, route('shop.ad', $r)))));
        }
        $this->assertSame([[4, 0], [4, 0], [4, 0]], array_map($this->figures(...), $rows));

        // One press of a visit a day; a robot, the shop itself and an admin are not counted.
        $this->get(route('shop.ad', $rows[0]))->assertRedirect(route('shop.show', $rows[0]->listing->slug));
        $this->get(route('shop.ad', $rows[0]));
        $this->assertSame([4, 1], $this->figures($rows[0]));
        $this->flushSession();
        $this->withHeader('User-Agent', 'Googlebot/2.1')->get(route('shop.ad', $rows[0]))->assertRedirect();
        $this->withHeader('User-Agent', 'Googlebot/2.1')->get(route('shop.index'));
        $this->withHeader('User-Agent', 'Mozilla/5.0');
        $this->backAs($this->owner);
        $this->get(route('shop.index'));
        $this->get(route('shop.ad', $rows[0]));
        $this->assertSame([4, 1], $this->figures($rows[0]));
        $this->reads(route('panel.featured.index'))->assertSee('চাল এক');
        $this->reads(route('panel.featured.show', $rows[0]))->assertSee('২৫%');
        $this->assertSame(['day', 'featured_listing_id', 'presses', 'views'], collect(Schema::getColumnListing('featured_days'))->sort()->values()->all());
    }

    public function test_pesticide_needs_its_own_advertisement_licence_and_medicine_never(): void
    {
        $spray = $this->onSale('নিম স্প্রে');
        // Goods whose words say it, whatever their category.
        $spray->forceFill(['name' => 'জৈব কীটনাশক স্প্রে'])->save();
        $this->backAs($this->owner);
        $this->get(route('panel.featured.create', $this->choice($spray)))->assertSee(__('featured.errors.no_ad_licence'));
        $this->ask($spray)->assertSessionHasErrors('listing');
        // The licence to sell is not the one to advertise.
        $this->approvedLicence($this->owner['business'], $this->admin, ['licence_type' => 'pesticide', 'number' => 'PES-1']);
        $this->ask($spray)->assertSessionHasErrors('listing');
        $this->licence($this->owner['business'], ['licence_type' => 'pesticide_ad', 'number' => 'AD-0']);
        $this->ask($spray)->assertSessionHasErrors('listing');
        $licence = $this->approvedLicence($this->owner['business'], $this->admin, ['licence_type' => 'pesticide_ad', 'number' => 'AD-1', 'expires_on' => '2026-12-24']);
        $this->reads(route('panel.seller_licences.index'));
        $this->ask($spray)->assertSessionHasNoErrors();
        $row = FeaturedListing::query()->sole();

        // It ran out before the admin looked: not approved.
        $licence->forceFill(['expires_on' => '2026-12-21', 'issued_on' => '2026-01-01'])->save();
        $this->signInAdmin();
        $this->reads(route('admin.featured.show', $row))->assertSee(__('featured.admin.refuse_hint', [], 'bn'));
        $this->patch(route('admin.featured.approve', $row), ['amount_received' => '250'])->assertSessionHasErrors('state');
        $licence->forceFill(['expires_on' => '2026-12-24'])->save();
        $this->patch(route('admin.featured.approve', $row), ['amount_received' => '250'])->assertSessionHasNoErrors();
        $this->visitor();
        $this->get(route('shop.index'))->assertSee(route('shop.ad', $row));
        // Two days later the licence is over: off the page at once, and the seller is told once.
        Carbon::setTestNow(Carbon::parse('2026-12-25 06:00:00'));
        $this->visitor();
        $this->get(route('shop.index'))->assertDontSee(route('shop.ad', $row));
        FeaturedListings::run();
        $this->assertSame('no_ad_licence', $row->refresh()->hold_reason);
        $this->assertSame(2, $this->heard($this->owner['user']));
        $licence->forceFill(['expires_on' => '2027-12-24'])->save();
        FeaturedListings::run();
        $this->assertNull($row->refresh()->hold_reason);

        // Medicine, seed and what the admin ticked: never, not even free.
        $syrup = $this->onSale('কাশির সিরাপ');
        $syrup->forceFill(['category_id' => ProductCategory::query()->where('key', 'medicine')->value('id')])->save();
        $this->post(route('admin.featured.store'), []);
        $this->signInAdmin();
        $free = ['place' => 'home', 'from' => '2026-12-25', 'days' => '3', 'note' => 'পরীক্ষা'];
        $this->post(route('admin.featured.store'), ['product' => $syrup->slug] + $free)->assertSessionHasErrors('product');
        $rice = $this->onSale('মিনিকেট চাল');
        FeaturedSettings::fake(['never' => [(string) ($rice->category->parent_id ?? $rice->category_id)]] + self::ON);
        $this->signInAdmin();
        $this->post(route('admin.featured.store'), ['product' => $rice->slug] + $free)->assertSessionHasErrors('product');
        $this->assertSame(1, FeaturedListing::query()->count());
    }

    public function test_down_and_up_again_with_rows(): void
    {
        $this->free($this->onSale('মিনিকেট চাল'));
        $licence = $this->approvedLicence($this->owner['business'], $this->admin, ['licence_type' => 'pesticide_ad', 'number' => 'AD-1']);
        ListingRefresh::run();
        PublicListings::forget();
        $files = glob(app_path('Modules/Featured/Database/Migrations/*.php'));

        foreach (array_reverse($files) as $file) {
            (require $file)->down();
        }
        $this->assertFalse(Schema::hasTable('featured_listings') || Schema::hasTable('featured_days'));
        $this->assertSame('other', $licence->refresh()->licence_type);

        foreach ($files as $file) {
            (require $file)->up();
        }
        $licence->forceFill(['licence_type' => 'pesticide_ad'])->save();
        $this->assertSame(0, FeaturedListing::query()->count());
    }
}
