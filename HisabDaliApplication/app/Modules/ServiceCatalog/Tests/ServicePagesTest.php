<?php

namespace App\Modules\ServiceCatalog\Tests;

use App\Models\User;
use App\Modules\Addresses\Support\Addresses;
use App\Modules\Classifieds\Database\Seeders\AdCategorySeeder;
use App\Modules\Classifieds\Tests\LiveAds;
use App\Modules\Locations\Tests\LocationTree;
use App\Modules\ServiceCatalog\Database\Seeders\ServiceCatalogSeeder;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServiceClosedArea;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Tests\ProviderTestSetup;
use App\Modules\SiteMessages\Models\SiteMessage;
use App\Support\Site\Upazilas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M81.01, M81.05 The public pages of services: real services, real prices of the buyer's area, and an honest word where nobody works yet. Added by hand (batch 22). */
class ServicePagesTest extends TestCase
{
    use LiveAds, LocationTree, ProviderTestSetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->startProviderClock();
    }

    protected function tearDown(): void
    {
        $this->stopProviderClock();
        parent::tearDown();
    }

    private function noMissing(string $html, string $page): void
    {
        $text = (string) preg_replace('/(name|href|action|id|for|class|value)="[^"]*"/', '', $html);
        $this->assertDoesNotMatchRegularExpression('/(service_catalog|services_public|service_providers|site_messages|market)\.[a-z_]+/', $text, $page);
        $this->assertDoesNotMatchRegularExpression('/(?<![\w"]):(minutes|days|from|to|months|count|place|amount)\b/', $text, $page);
    }

    public function test_the_front_page_has_kinds_counts_and_real_lowest_prices(): void
    {
        $this->seed(ServiceCatalogSeeder::class);
        $ac = ServiceItem::query()->where('slug', 'ac-basic-service')->with('options')->firstOrFail();
        $this->provider([[$ac, [800, 1000]]]);
        $this->provider([[$ac, [700, 1200]]], ['district' => 'gazipur', 'upazila' => 'শ্রীপুর']);
        $this->provider([[$ac, [100, 100]]], ['state' => Provider::WAITING]);

        $page = $this->get(route('services.index'))->assertOk()->assertSee('এসি সার্ভিস ও মেরামত')->assertSee('৮টি সেবা')->assertSee(__('services_public.some'))
            ->assertSee('৳৭০০')->assertSee(__('services_public.card.nobody'))->assertSee(__('site_messages.ask.title'))->assertSee(route('services.partner'))->assertSee(route('services.policy'));
        $page->assertDontSee('৳১০০.০০');
        $this->noMissing((string) $page->getContent(), 'index');
        $this->noMissing((string) $this->withSession(['locale' => 'en'])->get(route('services.index'))->assertOk()->assertSee('AC service and repair')->getContent(), 'index en');

        // In one's own district only the prices of that district.
        $this->withSession(['locale' => 'bn', 'shop.location' => 'dhaka'])->get(route('services.category', 'ac'))->assertOk()->assertSee('৳৮০০')->assertDontSee('৳৭০০')->assertSee(__('services_public.card.nobody_here'))
            ->assertSee('ঢাকা জেলার সেবাদাতাদের দাম');
        $this->get(route('services.category', 'nothing'))->assertNotFound();
        ServiceCategory::query()->where('slug', 'tv')->update(['is_active' => false]);
        $this->get(route('services.category', 'tv'))->assertNotFound();
        $this->get(route('services.index'))->assertOk()->assertDontSee('টিভি লাগানো ও মেরামত');
    }

    public function test_a_list_of_services_asks_the_database_a_fixed_number_of_times(): void
    {
        $this->seed(ServiceCatalogSeeder::class);
        $item = ServiceItem::query()->where('slug', 'ac-basic-service')->with('options')->firstOrFail();
        $this->provider([[$item, [800, 1000]]]);
        $count = function (string $url): int {
            $n = 0;
            DB::listen(function () use (&$n) {
                $n++;
            });
            $this->get($url)->assertOk();

            return $n;
        };
        $this->assertLessThan(25, $count(route('services.category', 'ac')));
        $few = $count(route('services.show', ['slug' => $item->slug, 'district' => 'dhaka']));

        for ($i = 0; $i < 4; $i++) {
            $this->provider([[$item, [800 + $i, 1000]]]);
        }
        DB::flushQueryLog();
        $many = 0;
        DB::listen(function () use (&$many) {
            $many++;
        });
        $this->get(route('services.show', ['slug' => $item->slug, 'district' => 'dhaka']))->assertOk();
        $this->assertLessThanOrEqual($few, $many);
    }

    public function test_the_page_of_a_service_shows_who_does_it_here_sorted_as_the_buyer_likes(): void
    {
        $item = $this->serviceItem('ac-wash');
        $item->update(['includes_bn' => "ফিল্টার ধোয়া\nকয়েল পরিষ্কার", 'includes_en' => "Filter wash\nCoil cleaning", 'excludes_bn' => 'গ্যাস', 'excludes_en' => 'Gas', 'warranty_days' => 12]);
        $near = $this->provider([[$item, [900, 1500]]], ['name' => 'কাছের মিস্ত্রি']);
        $cheap = $this->provider([[$item, [500, null]]], ['name' => 'সস্তার মিস্ত্রি', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'areas' => [['dhaka', 'সাভার']]]);
        $this->provider([[$item, [100, 100]]], ['name' => 'দূরের মিস্ত্রি', 'district' => 'khulna', 'upazila' => 'কয়রা']);
        $url = route('services.show', 'ac-wash');

        // No place yet: it is asked, and nobody is invented.
        $this->get($url)->assertOk()->assertSee(__('services_public.pick_place'))->assertSee('সারা দেশে ৳১০০')->assertSee('ফিল্টার ধোয়া')->assertSee('১২ দিনের ওয়ারেন্টি')->assertDontSee('কাছের মিস্ত্রি');

        $page = $this->get($url.'?district=dhaka&upazila='.urlencode('সাভার').'&keep=1')->assertOk()->assertSeeInOrder(['কাছের মিস্ত্রি', 'সস্তার মিস্ত্রি'])->assertDontSee('দূরের মিস্ত্রি')
            ->assertSee('সাভার, ঢাকা এলাকায় ২ জন সেবাদাতা')->assertSee(__('services_public.price_types.fixed'))->assertSee(route('services.book', ['slug' => 'ac-wash', 'provider' => $near->slug]), false);
        foreach ([$near, $cheap] as $p) {
            $mobile = mb_substr((string) $p->business->owner->mobile, 3);
            $this->assertStringNotContainsString($mobile, (string) $page->getContent());
        }
        // The place was kept for every page after it.
        $this->assertSame(['dhaka', 'সাভার'], [session('shop.location'), session('shop.upazila')]);
        $this->get($url.'?sort=price')->assertOk()->assertSeeInOrder(['সস্তার মিস্ত্রি', 'কাছের মিস্ত্রি']);
        // Two ton: the cheap one has no price for it.
        $two = $item->options->last();
        $this->get($url.'?option='.$two->id)->assertOk()->assertSee('৳১,৫০০')->assertDontSee('সস্তার মিস্ত্রি');
        $this->get($url.'?option=x&sort[]=1&district[]=2')->assertOk()->assertSee('সস্তার মিস্ত্রি');
        $this->noMissing((string) $this->withSession(['locale' => 'en'])->get($url)->assertOk()->assertSee('Coil cleaning')->assertSee('2 providers in Savar, Dhaka')->getContent(), 'show en');

        $near->forceFill(['resting' => true])->save();
        $this->withSession(['locale' => 'bn'])->get($url)->assertOk()->assertDontSee('কাছের মিস্ত্রি');
    }

    public function test_a_union_means_its_whole_upazila_and_the_page_says_so(): void
    {
        $this->locationTree();
        $item = $this->serviceItem('ac-wash');
        $this->provider([[$item, [900, 1500]]], ['name' => 'কাছের মিস্ত্রি']);
        $url = route('services.show', 'ac-wash');
        $this->get($url.'?district=dhaka&upazila='.urlencode('সাভার'))->assertOk()->assertDontSee('উপজেলা ধরে কাজ করেন');

        $this->withSession(['shop.location' => 'dhaka', 'shop.upazila' => 'সাভার', 'shop.union' => 'আশুলিয়া'])->get($url)->assertOk()->assertSee('কাছের মিস্ত্রি')->assertSee('তাই শুধু আশুলিয়া নয়, পুরো সাভার উপজেলার সেবাদাতা');
        // Another upazila is looked at: the union of one's own is no matter there.
        $this->get($url.'?district=dhaka&upazila='.urlencode('ধামরাই'))->assertOk()->assertDontSee('উপজেলা ধরে কাজ করেন');
        $this->noMissing((string) $this->withSession(['locale' => 'en'])->get(route('search', ['q' => mb_substr((string) $item->name_bn, 0, 20), 'tab' => 'services']))->assertOk()->assertSee('not only of Ashulia')->getContent(), 'search en');
    }

    public function test_where_nobody_works_or_it_is_shut_the_short_form_stands(): void
    {
        $item = $this->serviceItem('ac-wash');
        $this->provider([[$item, [900, 1500]]], ['name' => 'কাছের মিস্ত্রি']);
        $url = route('services.show', 'ac-wash');
        $this->get($url.'?district=khulna')->assertOk()->assertSee('খুলনা এলাকায় এখনো চালু হয়নি')->assertSee(__('services_public.not_here.nobody'))->assertSee('name="need"', false);

        ServiceClosedArea::create(['district' => 'dhaka', 'upazila' => 'সাভার', 'reason' => 'বন্যা']);
        $this->get($url.'?district=dhaka&upazila='.urlencode('সাভার'))->assertOk()->assertSee(__('services_public.not_here.shut'))->assertDontSee('বন্যা')->assertDontSee('কাছের মিস্ত্রি');
        $this->get($url.'?district=dhaka&upazila='.urlencode('ধামরাই'))->assertOk()->assertSee('কাছের মিস্ত্রি');

        // The whole of booking is shut: prices stay, the button goes.
        ServiceSettings::fake(['open' => 0]);
        $this->get($url.'?district=dhaka&upazila='.urlencode('ধামরাই'))->assertOk()->assertSee('কাছের মিস্ত্রি')->assertSee(__('services_public.shut_now'))->assertDontSee(route('services.book', 'ac-wash'), false);

        // The form takes the admin's own kinds.
        $this->post(route('services.ask'), ['kind' => 'test-ac', 'need' => 'দেড় টনের এসি ঠান্ডা হয় না', 'district' => 'khulna', 'area' => Upazilas::of('khulna')[0][0], 'slot' => '09-11', 'name' => 'করিম উদ্দিন', 'mobile' => '০১৭১২৩৪৫৬৭৮'])->assertSessionHasNoErrors();
        $this->assertSame('পরীক্ষার এসি', SiteMessage::query()->sole()->details['service']['bn']);
        $this->post(route('services.ask'), ['kind' => 'ac', 'need' => 'দেড় টনের এসি ঠান্ডা হয় না'])->assertSessionHasErrors('kind');
    }

    public function test_a_quoted_and_an_hourly_service_say_how_they_are_priced(): void
    {
        $quoted = $this->serviceItem('ac-repair', ServiceItem::VISIT_QUOTE, []);
        $hourly = $this->serviceItem('by-the-hour', ServiceItem::HOURLY, [['একজন', 'One person']]);
        $this->provider([[$quoted, 300], [$hourly, [250]]]);
        $this->withSession(['shop.location' => 'dhaka']);
        $this->get(route('services.show', 'ac-repair'))->assertOk()->assertSee(__('services_public.price_types.visit_quote'))->assertSee('৳৩০০')->assertDontSee('name="option"', false);
        $this->get(route('services.show', 'by-the-hour'))->assertOk()->assertSee(__('services_public.price_types.hourly'))->assertSee('৳২৫০');
        $this->get(route('services.category', 'test-ac'))->assertOk()->assertSee('ভিজিট ৳৩০০.০০ থেকে, তারপর দাম')->assertSee('ঘণ্টা ৳২৫০.০০ থেকে');
    }

    public function test_the_place_of_the_account_is_not_asked_again(): void
    {
        $item = $this->serviceItem('ac-wash');
        $this->provider([[$item, [900, 1500]]], ['name' => 'কাছের মিস্ত্রি']);
        $person = User::factory()->create(['district' => null, 'upazila' => null]);
        Addresses::create($person, ['label' => 'বাসা', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address_line' => 'বাড়ি ১২, কলেজ রোড']);
        $this->actingAs($person)->get(route('services.show', 'ac-wash'))->assertOk()->assertSee('কাছের মিস্ত্রি')->assertDontSee('কলেজ রোড');
    }

    public function test_the_rules_say_what_holds_now(): void
    {
        ServiceSettings::fake(['confirm_minutes' => 45, 'warranty_days' => 9]);
        $page = $this->get(route('services.policy'))->assertOk()->assertSee('৪৫ মিনিটের মধ্যে')->assertSee('৯ দিনের ওয়ারেন্টি')->assertSee('সকাল ৮টা থেকে রাত ১০টার');
        $this->noMissing((string) $page->getContent(), 'policy');
        $this->noMissing((string) $this->withSession(['locale' => 'en'])->get(route('services.policy'))->assertOk()->assertSee('within 45 minutes')->getContent(), 'policy en');
    }

    public function test_the_one_search_finds_services_with_their_prices(): void
    {
        $this->seed(ServiceCatalogSeeder::class);
        $item = ServiceItem::query()->where('slug', 'ac-jet-wash')->with('options')->firstOrFail();
        $this->provider([[$item, [650, 900]]]);
        $this->get(route('search', ['q' => 'জেট ওয়াশ', 'tab' => 'services']))->assertOk()->assertSee('এসি জেট ওয়াশ')->assertSee('৳৬৫০')->assertDontSee('ফ্রিজ মেরামত');
        $this->noMissing((string) $this->withSession(['locale' => 'en'])->get(route('search', ['q' => 'jet wash']))->assertOk()->getContent(), 'search en');
        $this->get(route('search', ['q' => 'zzzz', 'tab' => 'services']))->assertOk()->assertDontSee('AC jet wash');
    }

    public function test_an_ad_of_a_provider_leads_to_booking(): void
    {
        $this->seed(AdCategorySeeder::class);
        $this->seed(ServiceCatalogSeeder::class);
        $item = ServiceItem::query()->where('slug', 'ac-basic-service')->with('options')->firstOrFail();
        $owner = User::factory()->create();
        $provider = $this->provider([[$item, [800, 1000]]], ['owner' => $owner, 'name' => 'কুল মিস্ত্রি']);
        $ad = $this->liveAd('এসি সার্ভিস করি', 'repair', by: $owner);
        $words = __('services_public.ad.title');
        $page = $this->get(route('ads.show', $ad->slug))->assertOk()->assertSee($words)->assertSee('কুল মিস্ত্রি')->assertSee(route('services.provider', $provider->slug), false)->assertSee(route('services.category', 'ac'), false);
        $this->noNumber((string) $page->getContent(), $ad);

        // Somebody else's ad, an ad of goods, and work of another kind: no word of it.
        $this->get(route('ads.show', $this->liveAd('ফ্রিজ সারাই', 'repair')->slug))->assertOk()->assertDontSee($words);
        $this->get(route('ads.show', $this->liveAd('ফ্রিজ বিক্রি', 'fridges', by: $owner)->slug))->assertOk()->assertDontSee($words);
        $this->get(route('ads.show', $this->liveAd('বাসা পরিষ্কার', 'cleaning', by: $owner)->slug))->assertOk()->assertDontSee($words);
        $provider->forceFill(['state' => Provider::PAUSED])->save();
        $this->get(route('ads.show', $ad->slug))->assertOk()->assertDontSee($words);
    }
}
