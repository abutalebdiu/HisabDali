<?php

namespace App\Modules\Classifieds\Tests;

use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Support\AdCatalog;
use App\Modules\Classifieds\Support\AdStats;
use App\Support\Business\BusinessSetup;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M80.05 The page of one ad, the seller's page and the safety page: what everybody reads, what nobody does, and what is gone. Added by hand (batch 20). */
class AdPageTest extends TestCase
{
    use AdTestSetup;
    use LiveAds;

    public function test_everybody_reads_it_and_no_number_stands_in_it(): void
    {
        $seller = $this->newPerson(['name' => 'নাসরিন আক্তার', 'mobile' => '+8801811223344']);
        $seller->forceFill(['last_login_at' => now()->subHours(1), 'created_at' => '2025-03-01'])->save();
        $this->travelTo('2026-12-23 12:00:00');
        $ad = $this->liveAd('Walton ফ্রিজ ২৫২ লিটার', over: ['photos' => 3, 'details' => ['litres' => '252'], 'condition' => 'good', 'negotiable' => true, 'exchange' => true, 'whatsapp' => true, 'live_at' => now()->subDays(2), 'description' => "বাসা বদলের কারণে বিক্রি।\nঠান্ডা ঠিক আছে।"], by: $seller);
        $ad->forceFill(['proved_mobile' => '+8801911223344', 'contact_mobile' => '+8801911223344'])->save();
        $this->signedOut();

        $page = $this->get(route('ads.show', $ad->slug))->assertOk()->assertSee('Walton ফ্রিজ ২৫২ লিটার')->assertSee('৳১৮,০০০')->assertSee(__('site.shop.negotiable'))->assertSee('ব্যাংক কলোনি, সাভার, ঢাকা')->assertSee('২ দিন আগে')->assertSee('২৫২ লিটার')
            ->assertSee('ব্যবহৃত: ভালো')->assertSee('ঠান্ডা ঠিক আছে।')->assertSee('নাসরিন আক্তার')->assertSee(__('ads_public.seller.person'))->assertSee(__('ads_public.seller.since', ['year' => '২০২৫']))->assertSee(__('ads_public.safety.tips.0'))->assertSee(route('ads.safety'))
            ->assertSee('id="photo-3"', false)->assertSee('href="#photo-3"', false)->assertSee('<link rel="canonical" href="'.route('ads.show', $ad->slug).'">', false)->assertSee('property="og:image"', false)->assertDontSee('noindex')->assertDontSee(__('ads_public.show.yours'))
            ->assertSee(route('ads.person', $seller->getKey()));
        $this->noNumber($page->getContent(), $ad);
        $this->noNumber($page->getContent(), $ad->forceFill(['contact_mobile' => $seller->mobile]));

        // Looked at twice by one visitor is once; the poster and machines never count.
        $views = fn () => AdStats::sums([(string) $ad->getKey()])[(string) $ad->getKey()]['views'];
        $this->get(route('ads.show', $ad->slug));
        $this->assertSame(1, $views());
        $this->actingAs($seller, 'web');
        $this->get(route('ads.show', $ad->slug))->assertOk()->assertSee(__('ads_public.show.yours'))->assertSee(route('account.ads'));
        $this->assertSame(1, $views());

        // Lists and the seller's page hold no number either.
        foreach ([route('ads.index'), route('ads.category', 'fridges'), route('search', ['q' => 'ফ্রিজ', 'tab' => 'ads']), route('ads.person', $seller->getKey())] as $url) {
            $this->noNumber($this->get($url)->assertOk()->assertSee('Walton ফ্রিজ ২৫২ লিটার')->getContent(), $ad->refresh());
        }
    }

    public function test_when_somebody_was_here_last_is_only_told_roughly(): void
    {
        $this->travelTo('2026-12-23 12:00:00');
        $seller = $this->newPerson();
        $online = fn ($at) => AdCatalog::online(tap($seller)->forceFill(['last_login_at' => $at]));
        $this->assertNull($online(null));
        $this->assertSame('today', $online(now()->subHours(17)));
        // 23:59 of the day before in Dhaka.
        $this->assertSame('week', $online(now()->subHours(18)->subMinute()));
        $this->assertSame('earlier', $online(now()->subDays(8)));
        (new UserDevice(['platform' => 'android', 'model' => 'Walton Primo']))->forceFill(['user_id' => $seller->getKey(), 'device_uuid' => (string) Str::uuid(), 'device_code' => 'X1X1', 'signed_in_at' => now()->subDay(), 'last_seen_at' => now()->subMinute()])->save();
        $this->assertSame('today', $online(now()->subDays(8)));
    }

    public function test_what_is_gone_says_so_and_what_was_refused_is_not_found(): void
    {
        $this->signedOut();
        $like = $this->liveAd('Singer ফ্রিজ');
        $gone = fn (array $over) => $this->liveAd('আগের ফ্রিজ', over: $over + ['description' => 'গোপন কথা']);

        foreach ([['state' => 'sold', 'sold_at' => now(), 'sold_paisa' => 1700000], ['state' => 'closed'], ['state' => 'expired'], ['expires_at' => now()->subHour()]] as $over) {
            $ad = $gone($over);
            $page = $this->get(route('ads.show', $ad->slug))->assertOk()->assertSee(__('ads_public.gone.title'))->assertSee(__('ads_public.gone.'.($ad->state === 'sold' ? 'sold' : 'over')))->assertSee('Singer ফ্রিজ')
                ->assertSee('noindex')->assertDontSee('গোপন কথা')->assertDontSee($ad->contact_name)->assertDontSee('১৭,০০০');
            $this->noNumber($page->getContent(), $ad);
            $this->assertSame(0, AdStats::sums([(string) $ad->getKey()])[(string) $ad->getKey()]['views']);
        }

        // Never on show, held, refused, changed again, or of somebody who is not to be seen: not found, without a word why.
        foreach ([['state' => 'review', 'live_at' => null], ['state' => 'fix', 'live_at' => null], ['state' => 'rejected'], ['held_at' => now(), 'held_why' => 'reports'], ['state' => 'draft', 'live_at' => null], ['state' => 'closed', 'live_at' => null], ['state' => 'closed', 'held_at' => now()]] as $over) {
            $this->get(route('ads.show', $gone($over)->slug))->assertNotFound();
        }
        foreach (['live', 'sold'] as $state) {
            $bad = $gone(['state' => $state]);
            (new AdSanction)->forceFill(['user_id' => $bad->user_id, 'kind' => 'banned', 'reason' => 'x', 'from_at' => now()->subDay()])->save();
            $this->get(route('ads.show', $bad->slug))->assertNotFound();
            $this->get(route('ads.person', $bad->user_id))->assertNotFound();
        }
        $away = $gone(['state' => 'sold']);
        $away->user->forceFill(['status' => 'deleted'])->save();
        $this->get(route('ads.show', $away->slug))->assertNotFound();
        $this->get(route('ads.show', 'nothing-here'))->assertNotFound();

        // One's own that waits or was refused: the page that says how it stands.
        $mine = $this->liveAd('আমার ফ্রিজ', over: ['state' => 'review', 'live_at' => null], by: $this->person);
        $this->actingAs($this->person, 'web');
        $this->get(route('ads.show', $mine->slug))->assertRedirect(route('account.ads.show', $mine));
        $this->assertSame($like->slug, $this->get(route('ads.index'))->viewData('latest')[0]['ad']->slug);
    }

    public function test_others_like_it_are_the_nearest_first(): void
    {
        $walton = $this->brandOf('fridges', 'Walton')->getKey();
        $ad = $this->liveAd('Walton ফ্রিজ', over: ['ad_brand_id' => $walton]);
        $this->liveAd('সোফা', 'furniture');
        $this->liveAd('বগুড়ার ফ্রিজ', over: ['district' => 'bogura', 'upazila' => 'শেরপুর']);
        $this->liveAd('ঢাকার ফ্রিজ');
        $this->liveAd('বগুড়ার Walton', over: ['ad_brand_id' => $walton, 'district' => 'bogura', 'upazila' => 'শেরপুর']);
        $this->liveAd('একটা গাড়ি', 'cars');
        $this->liveAd('আটকানো', over: ['held_at' => now()]);

        $this->assertSame(['বগুড়ার Walton', 'ঢাকার ফ্রিজ', 'বগুড়ার ফ্রিজ', 'সোফা'], AdCatalog::similar($ad)->pluck('title')->all());
        $this->get(route('ads.show', $ad->slug))->assertOk()->assertSee('সোফা')->assertDontSee('একটা গাড়ি');
    }

    public function test_the_sellers_page(): void
    {
        $seller = $this->newPerson(['name' => 'নাসরিন আক্তার', 'mobile' => '+8801811223344']);
        $shop = BusinessSetup::create($seller, ['name' => 'নাসরিন ফ্যাশন', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->liveAd('প্রথম', by: $seller);
        $second = $this->liveAd('দ্বিতীয়', over: ['business_id' => $shop->getKey()], by: $seller);
        $this->liveAd('লুকানো', over: ['state' => 'review', 'live_at' => null], by: $seller);
        $this->liveAd('অন্যের');
        $this->signedOut();

        $this->get(route('ads.person', $seller->getKey()))->assertOk()->assertSee('নাসরিন আক্তার')->assertSee('প্রথম')->assertSee('দ্বিতীয়')->assertDontSee('লুকানো')->assertDontSee('অন্যের')->assertSee(__('ads_public.seller.count', ['count' => '২']))
            ->assertSee(__('market.ads.kind_business'))->assertSee('noindex');
        $this->get(route('ads.show', $second->slug))->assertSee(__('ads_public.seller.business', ['name' => 'নাসরিন ফ্যাশন']))->assertSee(__('ads_public.seller.all', ['count' => '২']));
        // Somebody without an ad on show is not found, nor anything but an id.
        $this->get(route('ads.person', $this->person->getKey()))->assertNotFound();
        $this->get('/ads/u/01811223344')->assertNotFound();
        $this->get('/ads/u/+8801811223344')->assertNotFound();
    }

    public function test_the_words_are_safe_and_the_pages_read_in_english(): void
    {
        $ad = $this->liveAd('<script>alert(1)</script> ফ্রিজ', over: ['description' => '<b>x</b> " onload="y', 'photos' => 2, 'condition' => 'good', 'details' => ['litres' => '252', 'used_for' => '<i>2</i>']]);
        $gone = $this->liveAd('পুরোনো', over: ['state' => 'sold']);
        $this->get(route('ads.show', $ad->slug))->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('<b>x</b>', false)->assertDontSee('<i>2</i>', false)->assertDontSee('" onload="y', false);

        foreach ([$ad, $gone] as $one) {
            $html = $this->withSession(['locale' => 'en'])->get(route('ads.show', $one->slug))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(ads_public|classifieds|market|site|ad_chat|ad_chats|ad_reports|ad_review)\.[a-z_]+(\.[a-z_]+)*\b/', strip_tags((string) preg_replace('/<script.*?<\/script>/s', '', $html)));
        }
        $this->withSession(['locale' => 'en'])->get(route('ads.show', $ad->slug))->assertSee('252 litres')->assertSee('Used: good')->assertSee('Posted: Today')->assertSee('Savar, Dhaka');
        $this->get(route('ads.safety'))->assertOk();
    }
}
