<?php

namespace App\Modules\AdSearches\Tests;

use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\AdSearches\Models\AdSearch;
use App\Modules\AdSearches\Support\AdSearches;
use App\Modules\AdSearches\Support\AdSearchMatch;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Tests\AdTestSetup;
use App\Modules\Classifieds\Tests\LiveAds;
use App\Modules\DataExports\Support\ExportSets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M80.15 The pages of kept searches: from the list with its filters to the same list again, one's own only, so many, on, off and deleted. Added by hand (batch 24). */
class AdSearchPagesTest extends TestCase
{
    use AdTestSetup, LiveAds, RefreshDatabase;

    private const TYPED = ['in' => 'fridges', 'q' => 'walton', 'district' => 'dhaka', 'upazila' => 'সাভার', 'min' => '১০,০০০', 'max' => '২০,০০০', 'brand' => 'Walton', 'condition' => 'good', 'f' => ['litres' => ['from' => '২০০', 'to' => '৩০০']]];

    public function test_from_the_list_to_the_same_list_again(): void
    {
        $this->signedOut();
        $list = route('ads.category', array_diff_key(['fridges'] + self::TYPED, ['in' => 1]));
        $html = $this->get($list)->assertOk()->assertSee('নতুন এলে জানান')->getContent();
        preg_match('#href="([^"]*/account/ad_searches/new[^"]*)"#', $html, $m);
        $new = html_entity_decode($m[1]);
        $this->get($new)->assertRedirect(route('login'));
        // Laravel puts the words of the address in order of their names.
        parse_str((string) parse_url($new, PHP_URL_QUERY), $want);
        parse_str((string) parse_url((string) session('url.intended'), PHP_URL_QUERY), $kept);
        $this->assertEquals($want, $kept);

        $this->actingAs($this->person, 'web');
        $page = $this->get($new)->assertOk()->assertSee('"walton"', false)->assertSee('৳১০,০০০ থেকে ৳২০,০০০')->assertSee('সাভার, ঢাকা')->assertSee('কত লিটার: ২০০ – ৩০০')->assertSee('name="f[litres][from]"', false)->assertDontSee('SMS-ও');
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $this->post(route('account.ad_searches.store'), self::TYPED + ['name' => 'ঘরের ফ্রিজ', 'how' => 'daily'])->assertSessionHasNoErrors()->assertRedirect(route('account.ad_searches.index'));
        $search = AdSearch::query()->sole();
        $this->assertSame(['ঘরের ফ্রিজ', 'daily', 1000000, ['walton'], ['dhaka']], [$search->name, $search->how, $search->min_paisa, $search->words, $search->districts]);

        // The same once more is the same one.
        $this->post(route('account.ad_searches.store'), ['min' => '10000', 'max' => '20000'] + self::TYPED + ['how' => 'now'])->assertSessionHasNoErrors()->assertSessionHas('status', __('ad_search.done.there'));
        $this->assertSame([1, 'now'], [AdSearch::query()->count(), $search->refresh()->how]);

        $this->travel(1)->minutes();
        $this->liveAd('Walton ২৫২', over: ['condition' => 'good', 'price_paisa' => 1500000, 'details' => ['litres' => '252'], 'ad_brand_id' => $this->brandOf('fridges', 'Walton')->getKey()]);
        AdSearchMatch::run();
        $this->get(route('account.home'))->assertOk()->assertSee('নতুন ১ টা');
        $this->get(route('account.ad_searches.index'))->assertOk()->assertSee('নতুন ১ টা')->assertSee('Walton ২৫২');
        $this->travel(1)->minutes();
        $to = $this->get(route('account.ad_searches.open', $search))->assertRedirect()->headers->get('Location');
        $this->assertSame(['Walton ২৫২'], array_map(fn ($t) => $t['ad']->title, $this->get($to)->assertOk()->viewData('ads')->items()));
        $this->get(route('account.ad_searches.index'))->assertDontSee('নতুন ১ টা')->assertSee('Walton ২৫২');
    }

    public function test_the_place_of_the_reader_is_written_down_and_words_alone_are_enough(): void
    {
        $this->get(route('ads.index', ['q' => 'টিভি']))->assertOk()->assertSee('district=dhaka', false);
        $this->post(route('account.ad_searches.store'), ['q' => 'টিভি', 'district' => 'all', 'how' => 'now'])->assertSessionHasNoErrors();
        $search = AdSearch::query()->sole();
        $this->assertSame([[], 'all'], [$search->districts, $search->query['district']]);
        $this->get(route('account.ad_searches.open', $search))->assertRedirect(route('ads.index', ['q' => 'টিভি', 'district' => 'all', 'sort' => 'new']));

        // Everything there is, is no search; nonsense is left out as in the list.
        $this->get(route('ads.index', ['sort' => 'new']))->assertOk()->assertDontSee('নতুন এলে জানান');
        foreach ([['district' => 'dhaka'], ['q' => '  '], ['in' => 'nothing', 'min' => '5'], ['q' => ['x']]] as $wide) {
            $this->get(route('account.ad_searches.create', $wide))->assertRedirect(route('ads.index'));
            $this->post(route('account.ad_searches.store'), $wide + ['how' => 'now'])->assertSessionHasErrors('search');
        }
        $this->post(route('account.ad_searches.store'), ['q' => 'x', 'how' => 'hourly'])->assertSessionHasErrors('how');
        $this->assertSame(1, AdSearch::query()->count());
    }

    public function test_so_many_and_only_ones_own(): void
    {
        AdSettings::fake(['searches_max' => 2]);
        foreach (['এক', 'দুই', 'তিন'] as $i => $word) {
            $done = $this->post(route('account.ad_searches.store'), ['q' => $word, 'how' => 'now']);
            $i < 2 ? $done->assertSessionHasNoErrors() : $done->assertSessionHasErrors(['search' => 'সবচেয়ে বেশি ২ টা খোঁজ রাখা যায়। একটা মুছে আবার রাখুন।']);
        }
        $this->get(route('account.ad_searches.create', ['q' => 'চার']))->assertOk()->assertSee('সবচেয়ে বেশি ২ টা');
        $search = AdSearch::query()->where('name', 'like', '%এক%')->sole();

        $this->put(route('account.ad_searches.update', $search), ['name' => '', 'how' => 'daily'])->assertSessionHasNoErrors();
        $this->assertSame(['"এক", সারা বাংলাদেশ', 'daily'], [$search->refresh()->name, $search->how]);
        $this->post(route('account.ad_searches.set', $search), ['on' => 0])->assertSessionHas('status', __('ad_search.done.off'));
        $this->assertFalse($search->refresh()->is_on);
        $this->get(route('account.ad_searches.index'))->assertOk()->assertSee('আবার চালু করুন');
        $this->travel(5)->days();
        $this->post(route('account.ad_searches.set', $search), ['on' => 1]);
        $this->assertTrue($search->refresh()->is_on && $search->from_at->gt(now()->subMinute()));

        $this->actingAs($this->newPerson(), 'web');
        $this->get(route('account.ad_searches.index'))->assertOk()->assertDontSee('s-'.$search->getKey());
        foreach ([['get', 'open'], ['put', 'update'], ['post', 'set'], ['post', 'go_on'], ['delete', 'destroy']] as [$verb, $name]) {
            $verb === 'get' ? $this->get(route('account.ad_searches.'.$name, $search))->assertNotFound() : $this->{$verb}(route('account.ad_searches.'.$name, $search), ['how' => 'now'])->assertNotFound();
        }
        $this->actingAs($this->person, 'web');
        $this->delete(route('account.ad_searches.destroy', $search))->assertRedirect();
        $this->assertSame(1, AdSearch::query()->count());

        AdSettings::fake(['searches_on' => 0]);
        $this->get(route('ads.category', 'fridges'))->assertOk()->assertDontSee('নতুন এলে জানান');
        $this->get(route('account.ad_searches.index'))->assertOk()->assertSee(__('ad_search.errors.off'));
        $this->post(route('account.ad_searches.store'), ['q' => 'চার', 'how' => 'now'])->assertSessionHasErrors('search');
    }

    public function test_a_category_that_is_gone_says_so(): void
    {
        $this->post(route('account.ad_searches.store'), ['in' => 'tvs', 'how' => 'now'])->assertSessionHasNoErrors();
        $search = AdSearch::query()->sole();
        $this->kind('tvs')->forceFill(['is_active' => false])->save();
        $this->get(route('account.ad_searches.index'))->assertOk();
        $this->get(route('account.ad_searches.open', $search))->assertRedirect(route('account.ad_searches.index'))->assertSessionHasErrors('search');
        $this->kind('tvs')->fields()->delete();
        $this->kind('tvs')->brands()->each(fn ($b) => $b->models()->delete());
        $this->kind('tvs')->brands()->delete();
        $this->kind('tvs')->delete();
        $this->assertSame(0, AdSearch::query()->count());
    }

    public function test_the_export_and_the_end_of_the_account(): void
    {
        $this->post(route('account.ad_searches.store'), ['in' => 'fridges', 'name' => 'আমার ফ্রিজ', 'how' => 'now']);
        $set = collect(ExportSets::personal($this->person))->firstWhere('key', 'ad_searches');
        $this->assertSame('আমার ফ্রিজ', $set['query']->get()->sole()->name);
        AdSearches::forget((string) $this->person->id);
        $this->assertSame(0, DB::table('ad_searches')->count());
        $this->assertStringContainsString('AdSearches::forget', (string) file_get_contents((new \ReflectionClass(AccountDeletion::class))->getFileName()));
    }

    public function test_the_tables_can_be_taken_away_and_made_again(): void
    {
        $this->post(route('account.ad_searches.store'), ['in' => 'fridges', 'how' => 'now']);
        $ad = $this->liveAd('ফ্রিজ');
        AdSearchMatch::run();
        $this->assertSame(1, DB::table('ad_search_hits')->count());
        $migration = require app_path('Modules/AdSearches/Database/Migrations/2026_12_29_108000_create_ad_searches_tables.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('ad_searches') || Schema::hasColumn('ads', 'search_live_at'));
        $migration->up();
        // What is live on the day of the move is no news.
        $this->assertSame((string) $ad->live_at, (string) DB::table('ads')->value('search_live_at'));
        $this->assertSame(0, AdSearchMatch::run());
    }

    public function test_every_page_in_english_without_a_missing_word(): void
    {
        AdSettings::fake(['sms_search' => 1]);
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        $this->person->forceFill(['locale' => 'en'])->save();
        $this->post(route('account.ad_searches.store'), self::TYPED + ['how' => 'now', 'verified' => '1', 'by' => 'person']);
        AdSearch::query()->update(['warned_at' => now()]);
        $this->travel(1)->minutes();

        foreach ([route('account.ad_searches.index'), route('account.ad_searches.create', self::TYPED), route('account.home'), route('ads.category', 'fridges')] as $url) {
            $html = strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#s', '', (string) $this->get($url)->assertOk()->getContent()));
            $this->assertDoesNotMatchRegularExpression('/\b(ad_search|classifieds|ads_public|market|site|account|ui)\.[a-z_]+/', $html, $url);
        }
        $this->get(route('account.ad_searches.index'))->assertSee('Verified sellers only')->assertSee('Keep it on')->assertSee('Send an SMS too');
    }
}
