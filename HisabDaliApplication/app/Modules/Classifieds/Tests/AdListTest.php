<?php

namespace App\Modules\Classifieds\Tests;

use App\Modules\Classifieds\Models\AdBrand;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Support\AdMarket;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdTree;
use App\Support\Business\BusinessSetup;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M80.04 The public lists of ads: what is on show, place, filters, words, order, pages, counts, the range of prices, samples. Added by hand (batch 20). */
class AdListTest extends TestCase
{
    use AdTestSetup;
    use LiveAds;

    /** @param array<string, mixed> $query @return list<string> titles in the order of the page */
    private function found(string $category, array $query = []): array
    {
        $page = $this->get(route('ads.category', [$category] + $query))->assertOk();

        return collect($page->viewData('ads')->items())->map(fn (array $t) => $t['from'] === 'ad' ? $t['ad']->title : ($t['sample']['title']['bn'] ?? $t['product']['name']['bn']))->all();
    }

    public function test_only_what_is_on_show_stands_in_the_lists(): void
    {
        config(['hisabdali.storefront.sample_products' => false]);
        $this->signedOut();
        $this->liveAd('Walton ফ্রিজ ২৫২ লিটার');
        $this->liveAd('খসড়া ফ্রিজ', over: ['state' => 'draft']);
        $this->liveAd('যাচাইয়ের ফ্রিজ', over: ['state' => 'review']);
        $this->liveAd('আটকানো ফ্রিজ', over: ['held_at' => now(), 'held_why' => 'reports']);
        $this->liveAd('পুরোনো ফ্রিজ', over: ['expires_at' => now()->subMinute()]);
        $this->liveAd('বিক্রি হওয়া ফ্রিজ', over: ['state' => 'sold', 'sold_at' => now()]);
        $banned = $this->liveAd('বন্ধ মানুষের ফ্রিজ');
        (new AdSanction)->forceFill(['user_id' => $banned->user_id, 'kind' => 'hidden', 'reason' => 'x', 'from_at' => now()->subDay(), 'until_at' => now()->addDay()])->save();
        $closed = $this->liveAd('চলে যাওয়া মানুষের ফ্রিজ');
        $closed->user->forceFill(['status' => 'locked'])->save();

        $this->assertSame(['Walton ফ্রিজ ২৫২ লিটার'], $this->found('fridges'));
        $this->assertSame(['Walton ফ্রিজ ২৫২ লিটার'], $this->found('home'));
        $home = $this->get(route('ads.index'))->assertOk()->assertSee('Walton ফ্রিজ ২৫২ লিটার')->assertDontSee('আটকানো ফ্রিজ')->assertDontSee('বন্ধ মানুষের ফ্রিজ')->assertDontSee(__('classifieds.nothing_yet.title'));
        $this->assertSame(1, $home->viewData('counts')['home']);
        $this->assertSame(1, $home->viewData('counts')['fridges']);
        $this->get(route('search', ['q' => 'ফ্রিজ', 'tab' => 'ads']))->assertOk()->assertSee('Walton ফ্রিজ ২৫২ লিটার')->assertDontSee('খসড়া ফ্রিজ');

        // Back when the days of the punishment are over.
        $this->travel(2)->days();
        $this->assertCount(2, $this->found('fridges'));
    }

    public function test_an_empty_market_says_so_and_old_words_lead_on(): void
    {
        config(['hisabdali.storefront.sample_products' => false]);
        $this->get(route('ads.index'))->assertOk()->assertSee(__('classifieds.nothing_yet.title'))->assertDontSee(__('market.sample_note.ads'));
        $this->get('/ads/c/household?sort=price_low')->assertStatus(301)->assertRedirect(route('ads.category', ['home', 'sort' => 'price_low']));
        $this->get('/ads/c/farm-tools')->assertRedirect(route('ads.category', 'farm'));
        $this->get('/ads/c/mobile_phones')->assertOk()->assertSee(__('ads_public.list.empty'))->assertSee(__('market.ads.post_first'));
        $this->get('/ads/c/nothing')->assertNotFound();
        $this->get(route('ads.index', ['in' => 'cars', 'min' => '১০০']))->assertRedirect(route('ads.category', ['cars', 'min' => '১০০']));
        $this->kind('washing_machines')->update(['is_active' => false]);
        $this->get('/ads/c/washing_machines')->assertNotFound();
        // While ads of a category that is closed still run, its page stays.
        $this->liveAd('ধোয়ার মেশিন', 'washing_machines');
        $this->get('/ads/c/washing_machines')->assertOk()->assertSee('ধোয়ার মেশিন');

        foreach (['q=%00', 'q=%ff%fe', 'q=%25_', 'f[litres][from][]=1', 'in[]=x&sort=new', 'district=%ff', 'brand=%00'] as $odd) {
            $this->get('/ads/c/fridges?'.$odd)->assertOk();
            $this->get('/ads?'.$odd)->assertOk();
            $this->get('/search?tab=ads&'.$odd)->assertOk();
        }
    }

    public function test_the_place_starts_with_ones_own_district(): void
    {
        config(['hisabdali.storefront.sample_products' => false]);
        $this->liveAd('সাভারের ফ্রিজ');
        $this->liveAd('ধামরাইয়ের ফ্রিজ', over: ['upazila' => 'ধামরাই']);
        $this->liveAd('গাজীপুরের ফ্রিজ', over: ['district' => 'gazipur', 'upazila' => 'কালীগঞ্জ']);
        $this->liveAd('বগুড়ার ফ্রিজ', over: ['district' => 'bogura', 'upazila' => 'শেরপুর']);

        // The person lives in Savar, Dhaka.
        $this->assertCount(2, $this->found('fridges'));
        $this->get(route('ads.category', 'fridges'))->assertSee(__('ads_public.place.own'))->assertSee(__('ads_public.place.more', ['count' => '৪']));
        $this->assertCount(4, $this->found('fridges', ['district' => 'all']));
        $this->assertCount(4, $this->found('fridges', ['district' => '']));
        $this->assertCount(3, $this->found('fridges', ['district' => 'division:dhaka']));
        $this->assertSame(['ধামরাইয়ের ফ্রিজ'], $this->found('fridges', ['district' => 'dhaka', 'upazila' => 'ধামরাই']));
        // An upazila of another district is left out, a district nobody knows is the whole country.
        $this->assertCount(2, $this->found('fridges', ['district' => 'dhaka', 'upazila' => 'শেরপুর']));
        $this->assertCount(4, $this->found('fridges', ['district' => 'atlantis']));
        $this->assertSame(1, $this->get(route('ads.index', ['district' => 'bogura']))->assertOk()->viewData('counts')['fridges']);
        // Nothing in one's own district is not nothing at all.
        $this->person->forceFill(['district' => 'sylhet', 'upazila' => null])->save();
        $this->get(route('ads.index'))->assertSee('বগুড়ার ফ্রিজ')->assertDontSee(__('classifieds.nothing_yet.title'));
        $this->get(route('ads.category', 'fridges'))->assertSee(__('ads_public.place.see_all').' (৪)');
        $this->signedOut();
        $this->assertCount(4, $this->found('fridges'));
    }

    public function test_filters_take_both_kinds_of_digits_and_ignore_nonsense(): void
    {
        config(['hisabdali.storefront.sample_products' => false]);
        $walton = $this->brandOf('fridges', 'Walton');
        $this->liveAd('ছোট ফ্রিজ', over: ['price_paisa' => 1000000, 'details' => ['litres' => '150'], 'condition' => 'fair', 'ad_brand_id' => $walton->getKey()]);
        $this->liveAd('মাঝারি ফ্রিজ', over: ['price_paisa' => 2000000, 'details' => ['litres' => '252'], 'condition' => 'good', 'brand_name' => 'walton']);
        $this->liveAd('বড় ফ্রিজ', over: ['price_paisa' => 4000000, 'details' => ['litres' => '400'], 'condition' => 'new', 'ad_brand_id' => $this->brandOf('fridges', 'Samsung')->getKey(), 'business_id' => $this->shop()]);

        $this->assertSame(['মাঝারি ফ্রিজ'], $this->found('fridges', ['min' => '১৫,০০০', 'max' => '30000']));
        $this->assertSame(['মাঝারি ফ্রিজ'], $this->found('fridges', ['min' => '30000', 'max' => '১৫০০০']));
        $this->assertSame(['ছোট ফ্রিজ', 'মাঝারি ফ্রিজ', 'বড় ফ্রিজ'], $this->found('fridges', ['sort' => 'price_low']));
        $this->assertSame(['বড় ফ্রিজ', 'মাঝারি ফ্রিজ', 'ছোট ফ্রিজ'], $this->found('fridges', ['sort' => 'price_high']));
        $this->assertSame(['ছোট ফ্রিজ'], $this->found('fridges', ['condition' => 'fair']));
        $this->assertSame(['বড় ফ্রিজ'], $this->found('fridges', ['by' => 'business']));
        $this->assertSame(['মাঝারি ফ্রিজ', 'ছোট ফ্রিজ'], $this->found('fridges', ['brand' => 'Walton']));
        $this->assertSame(['বড় ফ্রিজ', 'মাঝারি ফ্রিজ'], $this->found('fridges', ['f' => ['litres' => ['from' => '২০০']]]));
        $this->assertSame(['মাঝারি ফ্রিজ'], $this->found('fridges', ['f' => ['litres' => ['from' => '200', 'to' => '৩০০']]]));
        $this->assertCount(3, $this->found('fridges', ['min' => 'abc', 'max' => '-5', 'condition' => 'stolen', 'brand' => 'X', 'model' => 'Y', 'by' => 'police', 'sort' => 'magic', 'f' => ['litres' => 'x', 'nothing' => '1'], 'district' => ['a'], 'q' => ['b']]));
        $this->get('/ads/c/fridges?f=5&page=0')->assertOk();
        $this->get('/ads/c/fridges?page=99')->assertOk();

        // What was chosen stands in the form again, and the page is not for the search machines.
        $this->get(route('ads.category', ['fridges', 'min' => '১৫০০০', 'brand' => 'Walton', 'f' => ['litres' => ['from' => '২০০']]]))->assertSee('value="১৫,০০০"', false)->assertSee('value="২০০"', false)->assertSee('<option value="Walton" selected', false)
            ->assertSee('noindex')->assertSee('<link rel="canonical" href="'.route('ads.category', 'fridges').'">', false);
        $this->get(route('ads.category', 'fridges'))->assertDontSee('noindex');
    }

    public function test_choices_years_and_owner_or_agent(): void
    {
        config(['hisabdali.storefront.sample_products' => false]);
        $this->liveAd('মালিকের ফ্ল্যাট', 'rent_homes', ['price_type' => 'per_month', 'details' => ['who' => 'owner', 'beds' => '2', 'for_whom' => 'family']]);
        $this->liveAd('দালালের ফ্ল্যাট', 'rent_homes', ['price_type' => 'per_month', 'details' => ['who' => 'agent', 'beds' => '3', 'for_whom' => 'any']]);
        $this->liveAd('Smart TV', 'tvs', ['details' => ['smart' => '1', 'screen' => '42.5']]);

        $this->assertSame(['মালিকের ফ্ল্যাট'], $this->found('property', ['f' => ['who' => 'owner']]));
        $this->assertSame(['দালালের ফ্ল্যাট'], $this->found('rent_homes', ['f' => ['who' => 'agent', 'beds' => ['from' => '৩']]]));
        $this->assertSame(['Smart TV'], $this->found('tvs', ['f' => ['smart' => '1', 'screen' => ['from' => '৪২', 'to' => '৪৩']]]));
        $this->assertSame([], $this->found('tvs', ['f' => ['smart' => '0']]));
        $honda = AdBrand::query()->where('ad_category_id', $this->kind('motorcycles')->getKey())->where('name_en', 'Honda')->firstOrFail();
        $livo = $honda->models()->where('name', 'like', '%Livo%')->firstOrFail();
        $this->liveAd('Honda বাইক', 'motorcycles', ['ad_brand_id' => $honda->getKey(), 'ad_model_id' => $livo->getKey(), 'details' => ['made_year' => '2023', 'km' => '12400', 'registration' => 'yes']]);
        $this->assertSame(['Honda বাইক'], $this->found('vehicles', ['f' => ['made_year' => ['from' => '২০২২']]]));
        $this->assertSame([], $this->found('motorcycles', ['f' => ['made_year' => ['to' => '2020']]]));
        $this->assertSame(['Honda বাইক'], $this->found('motorcycles', ['brand' => 'Honda', 'model' => $livo->name]));
        $this->get(route('ads.category', 'motorcycles'))->assertSee('২০২৩')->assertSee('১২,৪০০');
    }

    public function test_words_find_titles_brands_categories_and_places(): void
    {
        config(['hisabdali.storefront.sample_products' => false]);
        $this->signedOut();
        $this->liveAd('ভালো একটা ঠান্ডা মেশিন', over: ['ad_brand_id' => $this->brandOf('fridges', 'Walton')->getKey()]);
        $this->liveAd('Galaxy A54 ৮/২৫৬', 'mobile_phones', ['ad_brand_id' => $this->brandOf('mobile_phones', 'Samsung')->getKey(), 'district' => 'bogura', 'upazila' => 'শেরপুর', 'area' => 'বাজার']);
        $n = fn (string $words) => $this->get(route('search', ['q' => $words, 'tab' => 'ads']))->assertOk()->viewData('counts')['ads'];

        foreach (['ওয়ালটন' => 1, 'walton ফ্রিজ' => 1, 'fridge' => 1, 'a54 ২৫৬' => 1, 'A৫৪' => 1, 'স্যামসাং মোবাইল' => 1, 'মোবাইল বগুড়া' => 1, 'mobile sherpur' => 1, 'মোবাইল সাভার' => 0, 'ব্যাংক কলোনি' => 1, '100%' => 0, 'বিক্রেতা' => 0] as $words => $count) {
            $this->assertSame($count, $n((string) $words), (string) $words);
        }

        // The filters of the ads belong to their tab, and the category can be narrowed there.
        $this->get(route('search', ['q' => 'walton', 'tab' => 'ads', 'min' => '50000']))->assertSee(__('market.search.none', ['query' => 'walton']));
        $this->assertSame(1, $this->get(route('search', ['q' => 'walton', 'tab' => 'shop', 'min' => '50000']))->viewData('counts')['ads']);
        $this->assertSame(0, $this->get(route('search', ['q' => 'walton', 'tab' => 'ads', 'in' => 'mobiles']))->viewData('counts')['ads']);
        $this->assertSame('ads', $this->get(route('search', ['q' => 'walton ঠান্ডা']))->assertSee('ভালো একটা ঠান্ডা মেশিন')->viewData('tab'));
    }

    public function test_top_stands_first_and_those_put_last_stand_last(): void
    {
        config(['hisabdali.storefront.sample_products' => false]);
        $this->liveAd('শেষে রাখা', over: ['listed_at' => now()->addMinute(), 'low_until' => now()->addDay(), 'price_paisa' => 100000]);
        $this->liveAd('পুরোনো', over: ['listed_at' => now()->subDays(3), 'live_at' => now()->subDays(3)]);
        $this->liveAd('নতুন', over: ['listed_at' => now()->subHour()]);
        $this->liveAd('উপরে', over: ['listed_at' => now()->subDays(9), 'top_until' => now()->addDay(), 'urgent_until' => now()->addDay(), 'highlight_until' => now()->addDay(), 'price_paisa' => 9900000]);
        $this->liveAd('উপরে ছিল', over: ['listed_at' => now()->subDays(8), 'top_until' => now()->subMinute()]);

        $this->assertSame(['উপরে', 'নতুন', 'পুরোনো', 'উপরে ছিল', 'শেষে রাখা'], $this->found('fridges'));
        $this->assertSame('শেষে রাখা', $this->found('fridges', ['sort' => 'price_low'])[4]);
        $this->get(route('ads.category', 'fridges'))->assertSee(__('market.ads.top'))->assertSee(__('market.ads.urgent'))->assertSee('৩ দিন আগে');
        $this->get(route('ads.index'))->assertSee(__('market.ads.top_title'));
        $this->travel(2)->days();
        $this->assertSame('শেষে রাখা', $this->found('fridges')[0]);
    }

    public function test_pages_and_no_query_for_each_card(): void
    {
        config(['hisabdali.storefront.sample_products' => false]);
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('ads.category', 'fridges'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $brand = $this->brandOf('fridges', 'Walton')->getKey();
        $this->liveAd('ফ্রিজ', over: ['ad_brand_id' => $brand, 'details' => ['litres' => '200'], 'condition' => 'good']);
        // The first look also fills the caches of the shop.
        $count();
        $one = $count();

        for ($i = 0; $i < 26; $i++) {
            $this->liveAd('ফ্রিজ '.$i, over: ['ad_brand_id' => $brand, 'details' => ['litres' => '200'], 'condition' => 'good', 'photos' => 2]);
        }

        $this->assertSame($one, $count());
        $this->assertCount(24, $this->found('fridges'));
        $this->assertCount(3, $this->found('fridges', ['page' => 2]));
        $this->get(route('ads.category', ['fridges', 'min' => '100', 'page' => 1]))->assertSee('min=100', false);
    }

    public function test_samples_come_last_and_say_so(): void
    {
        config(['hisabdali.storefront.sample_products' => true]);
        $this->liveAd('আসল ফ্রিজ', over: ['district' => 'gazipur', 'upazila' => 'কালীগঞ্জ']);
        $this->assertSame(['আসল ফ্রিজ', 'Walton ফ্রিজ ২৫২ লিটার', 'অফিসের টেবিল ও চেয়ার (৪ সেট)'], $this->found('home', ['district' => 'all']));
        $this->assertSame(['আসল ফ্রিজ', 'Walton ফ্রিজ ২৫২ লিটার'], $this->found('home', ['district' => 'gazipur']));
        $page = $this->get(route('ads.category', ['home', 'district' => 'all']))->assertSee(__('ads_public.sample'))->assertSee(__('market.sample_note.ads'));
        $this->assertSame(3, $page->viewData('counts')['home']);
        // Sample vehicles of the shop stand after the sample ads.
        $page = $this->get(route('ads.category', ['vehicles', 'district' => 'all']))->assertOk();
        $vehicles = $page->viewData('ads')->items();
        $this->assertCount($page->viewData('counts')['vehicles'], $vehicles);
        $this->assertSame(['sample', 'shop'], array_values(array_unique(array_column($vehicles, 'from'))));
        $this->assertSame(['sample'], array_values(array_unique(array_column($this->get(route('ads.category', ['vehicles', 'district' => 'all', 'by' => 'person']))->viewData('ads')->items(), 'from'))));
        // What is not known of a sample leaves it out.
        $this->assertSame(['আসল ফ্রিজ'], $this->found('home', ['district' => 'gazipur', 'upazila' => 'কালীগঞ্জ']));
        $this->get(route('ads.show', 'walton-fridge'))->assertOk()->assertSee(__('ads_public.sample_long'))->assertDontSee(__('market.ads.show_number'));
    }

    public function test_the_range_of_prices(): void
    {
        $walton = $this->brandOf('fridges', 'Walton')->getKey();
        $like = fn (int $taka, array $over = []) => $this->liveAd('ফ্রিজ '.$taka, over: $over + ['price_paisa' => $taka * 100, 'ad_brand_id' => $walton, 'condition' => 'good']);
        $mine = $like(18000);

        foreach ([10000, 15000, 20000, 25000] as $taka) {
            $like($taka);
        }

        $this->assertNull(AdMarket::range($mine));
        // Refused, held, long ago, of somebody shut out, another condition or price kind: none of them counts.
        $like(900000, ['state' => 'rejected']);
        $like(900000, ['held_at' => now()]);
        $like(900000, ['live_at' => now()->subDays(200)]);
        $like(900000, ['price_type' => 'per_month']);
        $like(900000, ['state' => 'review', 'live_at' => null]);
        $bad = $like(900000);
        (new AdSanction)->forceFill(['user_id' => $bad->user_id, 'kind' => 'banned', 'reason' => 'x', 'from_at' => now()->subDay()])->save();
        $this->assertNull(AdMarket::range($mine));
        // A sold one counts with what was asked, not with what it went for.
        $like(30000, ['state' => 'sold', 'sold_at' => now(), 'sold_paisa' => 100]);
        $this->assertSame(['low' => 1200000, 'middle' => 2000000, 'high' => 2800000, 'count' => 5, 'by' => 'brand'], AdMarket::range($mine));
        $this->get(route('ads.show', $mine->slug))->assertOk()->assertSee('৳১২,০০০ থেকে ৳২৮,০০০')->assertSee('মাঝামাঝি ৳২০,০০০')->assertSee(__('ads_public.market.of.brand', ['count' => '৫']))->assertDontSee(__('ads_public.market.low'));

        // Beside the form while it is written, and as a warning when an ad is far below.
        $draft = $this->finished();
        $this->get(route('ads.edit', $draft))->assertSee('মাঝামাঝি ৳১৯,০০০');
        $this->get(route('ads.show', $like(2000)->slug))->assertSee(__('ads_public.market.low'));

        AdSettings::fake(['market_on' => 0]);
        $this->assertNull(AdMarket::range($mine));
        $this->assertNotNull(AdMarket::of($mine));
        $this->get(route('ads.show', $mine->slug))->assertDontSee(__('ads_public.market.title'));
        $this->get(route('ads.edit', $draft))->assertDontSee(__('ads_public.market.title'));
        // "Something else of" a main category and homes elsewhere are nothing to compare with.
        AdSettings::fake(['market_least' => 3]);
        foreach ([1, 2, 3, 4] as $i) {
            $this->liveAd('ঘরের কিছু '.$i, 'home');
            $this->liveAd('ফ্ল্যাট '.$i, 'sale_flats', ['details' => ['size_sqft' => (string) (900 + $i)], 'district' => $i === 4 ? 'bogura' : 'dhaka', 'upazila' => null]);
        }
        $this->assertNull(AdMarket::range($this->liveAd('আরেকটা', 'home')));
        $flat = fn (array $over) => AdMarket::range($this->liveAd('আমার ফ্ল্যাট', 'sale_flats', $over));
        $this->assertSame('place', $flat(['details' => ['size_sqft' => '1000']])['by']);
        $this->assertNull($flat(['details' => ['size_sqft' => '3000']]));
        $this->assertNull($flat(['details' => ['size_sqft' => '1000'], 'district' => 'sylhet']));
        $this->assertNull($flat([]));
    }

    public function test_every_category_opens_in_both_languages(): void
    {
        config(['hisabdali.storefront.sample_products' => false]);
        $this->liveAd('ফ্রিজ', over: ['details' => ['litres' => '200']]);

        foreach (['en', 'bn'] as $locale) {
            foreach (AdTree::open()->flatMap(fn ($m) => $locale === 'en' ? [$m, ...$m->children] : [$m])->pluck('key') as $key) {
                $this->plain($this->withSession(['locale' => $locale])->get(route('ads.category', $key))->assertOk()->getContent(), $key);
            }
            foreach ([route('ads.index'), route('ads.index', ['sort' => 'new']), route('ads.safety'), route('search', ['q' => 'ফ্রিজ', 'tab' => 'ads'])] as $url) {
                $this->plain($this->withSession(['locale' => $locale])->get($url)->assertOk()->getContent(), $url);
            }
        }

        $this->assertSame([], array_diff_key(Arr::dot(__('ads_public', [], 'bn')), Arr::dot(__('ads_public', [], 'en'))));
    }

    private function plain(string $html, string $where): void
    {
        $this->assertDoesNotMatchRegularExpression('/\b(ads_public|classifieds|market|site|ad_categories|big_listings)\.[a-z_]+(\.[a-z_]+)*\b/', strip_tags((string) preg_replace('/<script.*?<\/script>/s', '', $html)), $where);
    }

    /** One of the person's own businesses. */
    private function shop(): string
    {
        return (string) BusinessSetup::create($this->person, ['name' => 'রহিম ট্রেডার্স', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার'])->getKey();
    }
}
