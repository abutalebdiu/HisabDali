<?php

namespace App\Modules\Classifieds\Tests;

use App\Models\Union;
use App\Modules\AdSearches\Support\AdSearches;
use App\Modules\AdSearches\Support\AdSearchMatch;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdCatalog;
use App\Modules\Locations\Tests\LocationTree;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M16.02, M80.04, M80.15 The union of an ad: asked once, picked or not, shown with the place, a filter, a word to search by, and in kept searches. Added by hand (batch 50). */
class AdUnionTest extends TestCase
{
    use AdTestSetup;
    use LiveAds;
    use LocationTree;

    /** @var array<string, mixed> */
    private array $tree;

    private function places(): void
    {
        config(['hisabdali.storefront.sample_products' => false]);
        $this->tree = $this->locationTree();
        Union::create(['upazila_id' => $this->tree['savar']->id, 'type' => 'union', 'name_bn' => 'বিরুলিয়া', 'name_en' => 'Birulia']);
    }

    /** @return list<string> titles, sorted */
    private function found(array $query): array
    {
        return collect($this->get(route('ads.category', ['fridges'] + $query))->assertOk()->viewData('ads')->items())->map(fn (array $t) => $t['ad']->title)->sort()->values()->all();
    }

    public function test_the_form_starts_with_the_known_union_and_the_next_ad_with_the_last_one(): void
    {
        $this->places();
        $this->person->forceFill(['location_level' => 'union', 'location_id' => $this->tree['union']->id])->save();
        $ad = $this->begin();
        $this->assertSame('আশুলিয়া', $ad->union_name);
        $this->get(route('ads.edit', $ad))->assertOk()->assertSee('<option value="আশুলিয়া" selected>', false);

        $this->write($ad, ['union_name' => 'বিরুলিয়া'])->assertSessionHasNoErrors();
        $this->assertSame('ব্যাংক কলোনি, বিরুলিয়া, সাভার, ঢাকা', $ad->refresh()->placeLabel());
        $this->assertSame('বিরুলিয়া', $this->begin('আরেকটা ফ্রিজ বিক্রি')->union_name);

        // Not a must; one of another upazila, or a list, is nothing.
        $this->write($ad, ['union_name' => ''])->assertSessionHasNoErrors();
        $this->assertNull($ad->refresh()->union_name);
        $this->write($ad, ['upazila' => 'ধামরাই', 'union_name' => 'আশুলিয়া'])->assertSessionHasNoErrors();
        $this->assertSame(['ধামরাই', null], [$ad->refresh()->upazila, $ad->union_name]);
        $this->write($ad, ['union_name' => ['আশুলিয়া']])->assertSessionHasNoErrors();
        $this->assertNull($ad->refresh()->union_name);
        $this->withSession(['locale' => 'en'])->get(route('ads.edit', $ad))->assertOk()->assertSee('Union or pourashava')->assertDontSee('classifieds.help');
    }

    public function test_a_list_of_one_union_leads_back_to_the_upazila(): void
    {
        $this->places();
        $this->liveAd('ফ্রিজ আশুলিয়া', over: ['union_name' => 'আশুলিয়া']);
        $this->liveAd('ফ্রিজ বিরুলিয়া', over: ['union_name' => 'বিরুলিয়া']);
        $this->liveAd('ফ্রিজ না বলা');
        $this->liveAd('ফ্রিজ ধামরাই', over: ['upazila' => 'ধামরাই']);
        $savar = ['district' => 'dhaka', 'upazila' => 'সাভার'];

        $this->assertCount(3, $this->found($savar));
        $this->assertSame(['ফ্রিজ আশুলিয়া'], $this->found($savar + ['union' => 'আশুলিয়া']));
        $page = $this->get(route('ads.category', ['fridges'] + $savar + ['union' => 'আশুলিয়া']))->assertSee('আশুলিয়া, সাভার, ঢাকা')->assertSee('পুরো সাভার উপজেলা দেখুন (৩)')->assertSee('name="union_of" value="সাভার"', false);
        $this->assertSame(1, $page->viewData('counts')['fridges']);
        $this->get(route('ads.category', ['fridges'] + $savar + ['union' => 'সাভার পৌরসভা']))->assertOk()->assertSee(__('ads_public.list.empty'))->assertSee('পুরো সাভার উপজেলা দেখুন (৩)');
        $this->assertSame(['ফ্রিজ ধামরাই'], $this->found(['district' => 'dhaka', 'upazila' => 'ধামরাই', 'union' => 'আশুলিয়া', 'union_of' => 'সাভার']));
        $this->assertCount(3, $this->found($savar + ['union' => ['x']]));
        $this->assertCount(4, $this->found(['district' => 'dhaka', 'union' => 'আশুলিয়া']));
        $this->get(route('ads.category', ['fridges', 'district' => 'dhaka', 'upazila' => 'ধামরাই']))->assertDontSee('ad_union_box');
        $this->get(route('ads.index', $savar + ['union' => 'আশুলিয়া']))->assertOk()->assertViewHas('ads', fn ($ads) => $ads->total() === 1);

        // The one search, by the name of the union too, in either language.
        $total = fn (array $query) => $this->get(route('search', $query + ['tab' => 'ads', 'district' => 'all']))->assertOk()->viewData('counts')['ads'];
        $this->assertSame(1, $total(['q' => 'ফ্রিজ', 'union' => 'আশুলিয়া'] + $savar));
        $this->assertSame([1, 1, 0], [$total(['q' => 'ফ্রিজ ashulia']), $total(['q' => 'বিরুলিয়া']), $total(['q' => 'birpur'])]);
        $this->withSession(['locale' => 'en'])->get(route('search', ['q' => 'ফ্রিজ', 'tab' => 'ads', 'union' => 'আশুলিয়া'] + $savar))->assertOk()->assertSee('Ashulia, Savar, Dhaka')->assertSee('See the whole of Savar upazila (3)');
    }

    public function test_kept_searches_know_the_union_also_under_its_old_name(): void
    {
        $this->places();
        $keep = fn (array $typed) => (string) AdSearches::keep($this->person, AdSearches::read($typed), null, 'now', false)[0]->getKey();
        $searches = [
            ['in' => 'fridges', 'district' => 'dhaka', 'upazila' => 'সাভার', 'union' => 'আশুলিয়া'], ['in' => 'fridges', 'district' => 'dhaka', 'upazila' => 'সাভার'], ['q' => 'ashulia'], ['q' => 'আশুলিয়া'], ['q' => 'birulia'], ['q' => 'ashul ফ্রিজ'], ['q' => 'ash'],
        ];
        $ids = array_map($keep, $searches);
        $row = DB::table('ad_searches')->where('id', $ids[0])->first();
        $this->assertSame('আশুলিয়া', $row->union_name);
        $this->assertSame('আশুলিয়া', json_decode($row->query, true)['union']);
        $this->assertStringContainsString('আশুলিয়া, সাভার, ঢাকা', implode(' ', AdSearches::says(AdSearches::filters(AdSearches::mine($this->person, $ids[0])))));
        $this->travel(1)->minutes();

        $this->liveAd('ফ্রিজ এক', over: ['union_name' => 'আশুলিয়া']);
        $this->liveAd('ফ্রিজ দুই', over: ['union_name' => 'বিরুলিয়া']);
        $this->liveAd('ফ্রিজ তিন');
        $this->assertSame(3, AdSearchMatch::run());

        foreach ($searches as $i => $typed) {
            $want = AdSearches::read($typed)->apply(Ad::query()->shown())->pluck('ads.id')->map(strval(...))->sort()->values()->all();
            $this->assertSame($want, DB::table('ad_search_hits')->where('ad_search_id', $ids[$i])->pluck('ad_id')->map(strval(...))->sort()->values()->all(), json_encode($typed, JSON_UNESCAPED_UNICODE));
        }
        $this->assertSame([1, 3, 1, 1, 1, 1, 0], array_map(fn (string $id) => DB::table('ad_search_hits')->where('ad_search_id', $id)->count(), $ids));

        // The place gets another name: the search still finds, old ads and new ones.
        $this->tree['union']->update(['name_bn' => 'নতুন আশুলিয়া']);
        $this->liveAd('ফ্রিজ চার', over: ['union_name' => 'নতুন আশুলিয়া']);
        AdSearchMatch::run();
        $this->assertSame(2, DB::table('ad_search_hits')->where('ad_search_id', $ids[0])->count());
        $this->assertSame(2, AdCatalog::total(AdSearches::filters(AdSearches::mine($this->person, $ids[0]))));
    }

    /** Review: an ad that holds the old name of its upazila or union is found by the words of today, here and in a kept search. */
    public function test_words_find_ads_under_a_former_name(): void
    {
        $this->places();
        $this->liveAd('ফ্রিজ পুরোনো', over: ['upazila' => 'ধামরাই', 'area' => 'বাজার']);
        $this->liveAd('ফ্রিজ ইউনিয়ন', over: ['union_name' => 'বিরুলিয়া', 'area' => 'বাজার']);
        $this->tree['dhamrai']->update(['name_bn' => 'নবগ্রাম', 'name_en' => 'Nabagram']);
        Union::query()->where('name_en', 'Birulia')->sole()->update(['name_bn' => 'কমলাপুর', 'name_en' => 'Kamalapur']);
        // An old address of the page, with the old names in it.
        $this->tree['savar']->update(['name_bn' => 'সাভার মহানগর']);
        $this->assertSame(['ফ্রিজ ইউনিয়ন'], $this->found(['district' => 'dhaka', 'upazila' => 'সাভার', 'union' => 'বিরুলিয়া', 'union_of' => 'সাভার']));
        $ids = [];

        foreach (['নবগ্রাম', 'nabagram', 'ধামরাই', 'kamalapur'] as $word) {
            $filters = AdSearches::read(['q' => $word]);
            $this->assertSame(1, $filters->apply(Ad::query()->shown())->count(), $word);
            $ids[] = (string) AdSearches::keep($this->person, $filters, null, 'now', false)[0]->getKey();
        }
        DB::table('ad_searches')->update(['from_at' => now()->subDay()]);
        AdSearchMatch::find(Ad::query()->shown()->get());
        $this->assertSame([1, 1, 1, 1], array_map(fn (string $id) => DB::table('ad_search_hits')->where('ad_search_id', $id)->count(), $ids));
    }
}
