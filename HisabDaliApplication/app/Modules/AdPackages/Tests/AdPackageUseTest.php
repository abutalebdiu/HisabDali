<?php

namespace App\Modules\AdPackages\Tests;

use App\Modules\AdBoosts\Support\AdBoosts;
use App\Modules\AdBoosts\Support\AdLife;
use App\Modules\AdPackages\Models\AdPackageOrder;
use App\Modules\AdPackages\Support\AdPackages;
use App\Modules\AdPackages\Support\AdPackageStats;
use App\Modules\AdPackages\Support\AdShops;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Support\AdCatalog;
use App\Modules\Classifieds\Support\AdCheck;
use App\Modules\Classifieds\Support\AdException;
use App\Modules\Classifieds\Support\Ads;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdStats;
use App\Support\Site\Upazilas;
use Tests\TestCase;

/** M80.12 What a package does: places beside the free ads, TOP places the shop picks, ads that go up by themselves by day, the page of the shop and its figures. Added by hand (batch 22). */
class AdPackageUseTest extends TestCase
{
    use AdPackageTestSetup;

    /** So many free ads of the group of fridges. */
    private function fewFree(int $free = 1): void
    {
        AdSettings::fake(['packages_on' => 1, 'free_other' => $free]);
    }

    private function sent(int $n, ?string $business): Ad
    {
        $ad = $this->finished($n, ['title' => 'Walton ফ্রিজ নম্বর '.$n.', ভালো আছে', 'business' => $business ?? '']);

        return Ads::send($ad, $this->person);
    }

    private function refused(int $n, ?string $business): void
    {
        try {
            $this->sent($n, $business);
            $this->fail('No place should be left.');
        } catch (AdException $e) {
            $this->assertSame('limit', $e->reason);
        }
    }

    public function test_ads_of_the_shop_take_places_of_the_package_and_leave_the_free_ones(): void
    {
        $this->fewFree();
        $order = $this->paid($this->package(['ads_more' => 2]));
        $a = $this->sent(1, $this->shop->id);
        $this->assertSame([$order->id, 1], [$a->package_order_id, Ads::left($this->person, 'other')]);
        // One's own ad takes the free place, not one of the package.
        $own = $this->sent(2, null);
        $this->assertSame([null, 0], [$own->package_order_id, Ads::left($this->person, 'other')]);
        $b = $this->sent(3, $this->shop->id);
        $this->assertSame(2, AdPackages::used($this->shop->id));
        $this->refused(4, $this->shop->id);

        // Changing one keeps its place; closing one gives it back.
        $this->assertSame($order->id, Ads::send(Ads::change($a), $this->person)->package_order_id);
        Ads::close($b);
        $this->assertSame(1, AdPackages::used($this->shop->id));
        $this->sent(5, $this->shop->id);
        $this->refused(6, $this->shop->id);
    }

    public function test_a_place_of_the_package_is_no_way_to_more_ads_of_ones_own(): void
    {
        $this->fewFree();
        $this->paid($this->package());
        $this->sent(1, null);
        $ad = $this->sent(2, $this->shop->id);
        // Taken out of the shop's name it needs a free place, and there is none.
        $draft = Ads::save(Ads::change($ad), ['business_id' => null]);
        $this->get(route('ads.look', $draft))->assertOk()->assertSee(__('classifieds.look.none_left', ['group' => __('ad_categories.options.limit_group.other'), 'days' => '৩০']));
        try {
            Ads::send($draft, $this->person);
            $this->fail('It had no place.');
        } catch (AdException $e) {
            $this->assertSame('limit', $e->reason);
        }
        $back = Ads::send(Ads::save($draft->refresh(), ['business_id' => $this->shop->id]), $this->person);
        $this->assertNotNull($back->package_order_id);
    }

    public function test_only_for_its_category_and_district_and_said_before_sending(): void
    {
        $this->fewFree();
        $order = $this->paid($this->package(['ad_category_id' => $this->kind('fridges')->parent_id, 'district' => 'dhaka']));
        $draft = $this->finished(1, ['business' => $this->shop->id]);
        $this->get(route('ads.look', $draft))->assertOk()->assertSee('ছোট দোকান')->assertDontSee(__('classifieds.look.left', ['group' => __('ad_categories.options.limit_group.other'), 'count' => '১', 'days' => '৩০']));
        $this->assertSame($order->id, Ads::send($draft, $this->person)->package_order_id);
        $far = $this->finished(2, ['business' => $this->shop->id, 'district' => 'khulna', 'upazila' => Upazilas::names('khulna')[0]]);
        $this->assertNull(AdPackages::room($far));
        // Another person's shop is no name for my ad.
        $theirs = $this->newShop($this->newPerson(), 'অন্য দোকান');
        $this->assertFalse(AdCheck::businesses($this->person)->has($theirs->id));
    }

    public function test_after_the_end_ads_stay_and_no_new_ones_come_over_the_free_number(): void
    {
        $this->fewFree(0);
        $order = $this->paid($this->package(['top_count' => 1]));
        $ad = $this->shopAd(['package_order_id' => $order->id, 'counted_group' => 'other']);
        $this->post(route('panel.ad_package.top', $ad))->assertSessionHasNoErrors();
        $this->assertTrue($ad->refresh()->onTop());
        $this->travelTo($order->ends_at->copy()->addHour());
        $this->assertTrue($ad->refresh()->isShown());
        $this->assertFalse($ad->onTop());
        $listed = $ad->listed_at->toDateTimeString();
        $this->assertSame(0, AdPackages::run()['lifted']);
        $this->assertSame($listed, $ad->refresh()->listed_at->toDateTimeString());
        $this->refused(1, $this->shop->id);
    }

    public function test_the_shop_picks_what_stands_on_top(): void
    {
        $order = $this->paid($this->package(['top_count' => 2]));
        $this->travel(-1)->days();
        [$a, $b, $c] = [$this->shopAd([], 'Walton ফ্রিজ এক'), $this->shopAd([], 'Walton ফ্রিজ দুই'), $this->shopAd([], 'Walton ফ্রিজ তিন')];
        $this->travelTo($order->starts_at->copy()->addHour());
        $plain = $this->liveAd('Vision ফ্রিজ অন্যের');
        $this->get(route('panel.ad_package.ads'))->assertOk()->assertSee('Walton ফ্রিজ এক')->assertSee(route('panel.ad_package.top', $a))->assertDontSee('Vision ফ্রিজ');
        foreach ([$a, $a, $b] as $ad) {
            $this->asOwner()->post(route('panel.ad_package.top', $ad))->assertSessionHasNoErrors();
        }
        $this->post(route('panel.ad_package.top', $c))->assertSessionHasErrors(['package' => __('ad_package.errors.top_full', ['count' => '২'])]);
        $this->assertTrue($a->refresh()->package_top_until->equalTo($order->ends_at));
        $this->assertEqualsCanonicalizing([$a->id, $b->id], AdCatalog::some(2)->pluck('id')->all());
        $this->assertSame($plain->id, AdCatalog::some(3)->last()->id);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], AdCatalog::some(5, onlyTop: true)->pluck('id')->all());
        $this->get(route('ads.show', $a->slug))->assertOk()->assertSee(__('market.ads.top'));

        $this->asOwner()->delete(route('panel.ad_package.untop', $a))->assertRedirect()->assertSessionHas('success', __('ad_package.done.top_off'));
        $this->assertNull($a->refresh()->package_top_until);
        $this->post(route('panel.ad_package.top', $c))->assertSessionHasNoErrors();
        // One that is over leaves its place to another.
        AdLife::sold($c->refresh(), null);
        $this->assertNull($c->refresh()->package_top_until);
        $this->post(route('panel.ad_package.top', $a))->assertSessionHasNoErrors();
    }

    public function test_a_paid_top_of_an_ad_is_never_touched(): void
    {
        $this->paid($this->package());
        $until = now()->addDays(3);
        $ad = $this->shopAd(['top_until' => $until]);
        $this->post(route('panel.ad_package.top', $ad))->assertSessionHasNoErrors();
        $this->delete(route('panel.ad_package.untop', $ad))->assertSessionHasNoErrors();
        $this->assertTrue($ad->refresh()->onTop());
        $this->assertSame($until->toDateTimeString(), $ad->top_until->toDateTimeString());
        $this->assertArrayHasKey('top', AdBoosts::marks($ad));
    }

    public function test_what_cannot_stand_on_top(): void
    {
        $this->paid($this->package(['district' => 'dhaka']));
        foreach ([['state' => Ad::REVIEW], ['held_at' => now()], ['low_until' => now()->addDay()], ['expires_at' => now()->subDay()], ['district' => 'khulna']] as $over) {
            $this->post(route('panel.ad_package.top', $this->shopAd($over)))->assertSessionHasErrors('package');
        }
        // A draft, somebody else's ad, one's own ad in no name.
        foreach ([$this->shopAd(['state' => Ad::DRAFT]), $this->liveAd('Vision ফ্রিজ'), $this->liveAd('নিজের ফ্রিজ', by: $this->person)] as $ad) {
            $this->post(route('panel.ad_package.top', $ad))->assertNotFound();
            $this->delete(route('panel.ad_package.untop', $ad))->assertNotFound();
        }
        $this->signInStaff($this->shop, 'data_entry');
        $this->post(route('panel.ad_package.top', $this->shopAd()))->assertForbidden();
        $this->assertSame(0, Ad::query()->whereNotNull('package_top_until')->count());

        $other = $this->newPerson();
        $this->asOwner($other, $this->newShop($other, 'প্যাকেজ ছাড়া দোকান'))->post(route('panel.ad_package.top', $this->shopAd()))->assertSessionHasErrors(['package' => __('ad_package.errors.none')]);
    }

    public function test_new_months_carry_what_was_on_top(): void
    {
        $first = $this->paid($this->package());
        $second = $this->paid($this->package(['name_en' => 'Smaller', 'top_count' => 1]));
        [$old, $new] = [$this->shopAd(['listed_at' => now()->subDays(2)]), $this->shopAd()];
        foreach ([$old, $new] as $ad) {
            $this->post(route('panel.ad_package.top', $ad))->assertSessionHasNoErrors();
        }
        $this->travelTo($first->ends_at->copy()->addMinutes(5));
        $this->assertSame(1, AdPackages::run()['begun']);
        $this->assertNull($old->refresh()->package_top_until);
        $this->assertTrue($new->refresh()->package_top_until->equalTo($second->ends_at));
        $this->assertSame(0, AdPackages::run()['begun']);
    }

    public function test_ads_go_up_by_themselves_by_day_a_few_at_a_time(): void
    {
        $this->paid($this->package(['lift_hours' => 24]));
        $ads = collect(range(1, 100))->map(fn (int $i) => $this->shopAd(['listed_at' => now()->subHours(30)->subMinutes($i), 'live_at' => now()->subDays(3), 'photos' => 0]));
        $others = [$this->shopAd(['held_at' => now(), 'listed_at' => now()->subDays(9)]), $this->shopAd(['low_until' => now()->addDay(), 'listed_at' => now()->subDays(9)]), $this->shopAd(['state' => Ad::CLOSED, 'listed_at' => now()->subDays(9)]), $this->shopAd(['listed_at' => now()->subHours(5)]),
            $this->liveAd('নিজের ফ্রিজ', by: $this->person, over: ['listed_at' => now()->subDays(9)])];
        $before = array_map(fn (Ad $a) => $a->listed_at->toDateTimeString(), $others);

        // Of 100 ads two in ten minutes: all have their turn within the 14 hours of a day.
        $this->assertSame(2, AdPackages::run()['lifted']);
        $this->assertSame(now()->toDateTimeString(), $ads->last()->refresh()->listed_at->toDateTimeString());
        $this->assertSame(now()->subDays(3)->toDateTimeString(), $ads->last()->live_at->toDateTimeString());
        $this->assertTrue(AdLife::nextRenewal($ads->last())->isFuture());
        $this->travelTo(now('Asia/Dhaka')->setTime(22, 0));
        $this->assertSame(0, AdPackages::run()['lifted']);
        $this->travelTo(now('Asia/Dhaka')->addDay()->setTime(7, 50));
        $this->assertSame(0, AdPackages::run()['lifted']);
        $this->travelTo(now('Asia/Dhaka')->setTime(8, 0));
        $this->assertGreaterThan(0, AdPackages::run()['lifted']);
        $this->assertSame(array_slice($before, 0, 3), array_map(fn (Ad $a) => $a->refresh()->listed_at->toDateTimeString(), array_slice($others, 0, 3)));
        $this->assertSame($before[4], $others[4]->refresh()->listed_at->toDateTimeString());
    }

    public function test_nothing_goes_up_without_lifts_in_the_package_or_when_the_person_is_shut_out(): void
    {
        $order = $this->paid($this->package(['lift_hours' => null]));
        $ad = $this->shopAd(['listed_at' => now()->subDays(5)]);
        $this->assertSame(0, AdPackages::run()['lifted']);
        $order->forceFill(['lift_hours' => 6])->save();
        (new AdSanction)->forceFill(['user_id' => $this->person->getKey(), 'kind' => AdSanction::HIDDEN, 'reason' => 'same', 'from_at' => now()->subHour(), 'until_at' => now()->addDay()])->save();
        $this->assertSame(0, AdPackages::run()['lifted']);
        $this->pick($this->package())->assertSessionHasErrors(['package' => __('ad_package.errors.banned')]);
        $this->travel(26)->hours();
        $this->assertSame(1, AdPackages::run()['lifted']);
        $this->shop->forceFill(['status' => 'suspended'])->save();
        $this->travel(7)->hours();
        $this->assertSame([0, null], [AdPackages::run()['lifted'], AdPackages::running($this->shop->id)]);
    }

    public function test_the_page_of_the_shop(): void
    {
        $order = $this->paid($this->package());
        $ad = $this->shopAd(['price_paisa' => 1800000], 'Walton ফ্রিজ ২৫২ লিটার');
        $far = $this->shopAd(['price_paisa' => 900000, 'district' => 'khulna'], 'Samsung মোবাইল', 'mobile_phones');
        $this->liveAd('নিজের পুরনো সাইকেল', by: $this->person);
        $this->get(route('panel.ad_package.shop'))->assertOk();
        $this->put(route('panel.ad_package.words'), ['about' => 'কল করুন ০১৭১২৩৪৫৬৭৮'])->assertSessionHasErrors('about');
        $this->put(route('panel.ad_package.words'), ['about' => 'দেখুন www.dokan.com'])->assertSessionHasErrors('about');
        $this->put(route('panel.ad_package.words'), ['about' => str_repeat('ক', 601)])->assertSessionHasErrors('about');
        $this->put(route('panel.ad_package.words'), ['about' => 'বিশ বছর ধরে ফ্রিজ বিক্রি করি।'])->assertSessionHasNoErrors();
        $slug = AdShops::of($this->shop)->slug;
        $this->assertMatchesRegularExpression('/^[a-z0-9-]{3,70}$/', $slug);
        $url = route('ads.shop', $slug);

        $this->signedOut();
        $page = $this->get($url)->assertOk()->assertSee('রহিম ইলেকট্রনিক্স')->assertSee('বিশ বছর ধরে ফ্রিজ বিক্রি করি।')->assertSee('Walton ফ্রিজ')->assertSee('Samsung মোবাইল')->assertDontSee('সাইকেল');
        $this->noNumber((string) $page->getContent(), $ad);
        $this->get($url.'?in='.$this->kind('mobile_phones')->parent->key)->assertOk()->assertSee('Samsung মোবাইল')->assertDontSee('Walton ফ্রিজ');
        $this->get($url.'?'.http_build_query(['max' => '১০,০০০']))->assertOk()->assertSee('Samsung মোবাইল')->assertDontSee('Walton ফ্রিজ');
        $this->get($url.'?q=walton&sort=price_low')->assertOk()->assertSee('Walton ফ্রিজ')->assertDontSee('Samsung মোবাইল');
        $this->get(route('ads.show', $ad->slug))->assertOk()->assertSee($url);
        foreach (['bn', 'en'] as $locale) {
            $this->assertWordsThere($this->withSession(['locale' => $locale])->get($url), $locale);
        }

        // An admin takes the words down, and the shop reads why.
        $this->signInAdmin(['finance']);
        $this->patch(route('admin.ad_package_orders.words', $order), ['words_reason' => 'কথাটা সত্যি নয়'])->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertDontSee('বিশ বছর ধরে');
        $this->assertStringContainsString('কথাটা সত্যি নয়', $this->told());
        $this->asOwner()->get(route('panel.ad_package.shop'))->assertOk()->assertSee('কথাটা সত্যি নয়');

        // Without the package it leads to who gives the ads, and without ads nowhere.
        $this->travelTo($order->ends_at->copy()->addMinute());
        $this->get($url)->assertRedirect(route('ads.person', $this->person));
        $this->get(route('ads.show', $ad->slug))->assertOk()->assertDontSee($url);
        Ad::query()->whereIn('id', [$ad->id, $far->id])->update(['state' => Ad::CLOSED]);
        $this->get($url)->assertNotFound();
        $this->get(route('ads.shop', 'no-such-shop'))->assertNotFound();
        $this->asOwner()->put(route('panel.ad_package.words'), ['about' => 'আবার'])->assertNotFound();
    }

    public function test_the_figures_of_all_ads_together(): void
    {
        $order = $this->paid($this->package());
        [$a, $b, $draft] = [$this->shopAd([], 'Walton ফ্রিজ এক'), $this->shopAd([], 'Walton ফ্রিজ দুই'), $this->shopAd(['state' => Ad::DRAFT], 'গোপন খসড়া')];
        foreach ([$a, $a, $b, $draft, $this->liveAd('Vision ফ্রিজ')] as $ad) {
            AdStats::count($ad, 'views');
        }
        AdStats::count($b, 'numbers');
        $this->travel(2)->days();
        AdStats::count($a, 'chats');
        $id = $this->shop->id;
        $this->assertSame([3, 1, 1], array_values(array_intersect_key(AdPackageStats::sums($id, 7), ['views' => 1, 'numbers' => 1, 'chats' => 1])));
        $days = AdPackageStats::byDay($id, 7);
        $this->assertCount(7, $days);
        $this->assertSame([0, 1, 3], [$days['2027-01-12']['views'], $days['2027-01-12']['chats'], $days['2027-01-10']['views']]);
        $this->assertSame([$a->id, $b->id], array_map(fn (array $r) => $r['ad']->id, AdPackageStats::byAd($id, 7)));
        $this->get(route('panel.ad_package.stats', ['days' => 7]))->assertOk()->assertSee('Walton ফ্রিজ এক')->assertDontSee('গোপন খসড়া')->assertDontSee('Vision ফ্রিজ');
        $order->forceFill(['has_stats' => false])->save();
        $this->get(route('panel.ad_package.stats'))->assertOk()->assertSee(__('ad_package.stats.without'))->assertDontSee('Walton ফ্রিজ এক');
    }

    public function test_the_menu_and_the_running_order_of_a_shop_without_a_package(): void
    {
        $menu = route('panel.ad_package.index');
        $this->get(route('panel.home'))->assertOk()->assertSee($menu);
        $this->get(route('account.ads'))->assertOk()->assertSee($menu);
        $this->actingAs($this->newPerson(), 'web')->get(route('account.ads'))->assertOk()->assertDontSee($menu);
        AdSettings::fake([]);
        $this->asOwner()->get(route('panel.home'))->assertOk()->assertDontSee($menu);
        $this->get(route('account.ads'))->assertOk()->assertDontSee($menu);
        $this->get($menu)->assertOk()->assertSee(__('ad_package.off'));
        $this->assertSame(0, AdPackageOrder::query()->count());
    }
}
