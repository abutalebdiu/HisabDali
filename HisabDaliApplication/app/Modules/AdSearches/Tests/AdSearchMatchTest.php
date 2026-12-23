<?php

namespace App\Modules\AdSearches\Tests;

use App\Models\User;
use App\Modules\AdChats\Support\AdChatBlocks;
use App\Modules\AdSearches\Support\AdSearches;
use App\Modules\AdSearches\Support\AdSearchMatch;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Tests\AdTestSetup;
use App\Modules\Classifieds\Tests\LiveAds;
use App\Modules\IdentityChecks\Models\IdentityCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M80.15 New ads beside kept searches: exactly what the list with the same filters shows, in one statement however many searches there are, never one's own or of somebody blocked, and only what came after. Added by hand (batch 24). */
class AdSearchMatchTest extends TestCase
{
    use AdTestSetup, LiveAds, RefreshDatabase;

    /** @return list<string> ids of the ads a search has found, in order */
    private function hits(string $searchId): array
    {
        return DB::table('ad_search_hits')->where('ad_search_id', $searchId)->pluck('ad_id')->map(strval(...))->sort()->values()->all();
    }

    private function keep(array $typed, ?User $by = null): string
    {
        return (string) AdSearches::keep($by ?? $this->person, AdSearches::read($typed), null, 'now', false)[0]->getKey();
    }

    public function test_a_kept_search_finds_what_the_list_finds(): void
    {
        AdSettings::fake(['searches_max' => 100]);
        $walton = $this->brandOf('fridges', 'Walton');
        $samsung = $this->brandOf('mobile_phones', 'Samsung');
        $model = $samsung->models()->firstOrFail();
        $bike = ['made_year' => '2019', 'cc' => '150'];
        ['business' => $shop] = $this->signInOwner('retail');
        $this->actingAs($this->person, 'web');
        $marked = User::factory()->create(['district' => 'dhaka']);
        (new IdentityCheck)->forceFill(['user_id' => $marked->getKey(), 'number' => 'IC-26-000001', 'state' => IdentityCheck::VERIFIED, 'nid_key' => str_repeat('a', 64), 'sent_at' => now(), 'decided_at' => now()])->save();
        $searches = [
            ['in' => 'fridges'], ['in' => 'electronics'], ['in' => 'vehicles'], ['q' => 'ফ্রিজ'], ['q' => 'ফ্রিজের'], ['q' => 'WALTON'], ['q' => 'ওয়ালটন'], ['q' => 'ওয়ালটন সাভার'], ['q' => 'savar'], ['q' => 'sav'], ['q' => 'বগুড়া'], ['q' => '২৫২'], ['q' => '252 লিটার'], ['q' => '100%'], ['q' => 'a_b'],
            ['q' => 'fridge'], ['q' => 'মোবাইল'], ['q' => 'samsung'], ['q' => mb_strtolower($model->name)], ['q' => 'মোটরসাইকেল'], ['q' => 'নেইএমন'], ['q' => 'ব্যাংক কলোনি'],
            ['in' => 'fridges', 'district' => 'dhaka'], ['in' => 'fridges', 'district' => 'dhaka', 'upazila' => 'সাভার'], ['in' => 'fridges', 'district' => 'division:rajshahi'], ['q' => 'ফ্রিজ', 'district' => 'bogura'],
            ['in' => 'fridges', 'min' => '১৫,০০০'], ['in' => 'fridges', 'max' => '15000'], ['in' => 'fridges', 'min' => '10000', 'max' => '20000'], ['in' => 'fridges', 'by' => 'person'], ['in' => 'fridges', 'by' => 'business'], ['in' => 'fridges', 'verified' => '1'], ['in' => 'fridges', 'condition' => 'good'],
            ['in' => 'fridges', 'brand' => 'Walton'], ['in' => 'mobile_phones', 'brand' => 'Samsung', 'model' => $model->name], ['in' => 'fridges', 'f' => ['litres' => ['from' => '200', 'to' => '300']]], ['in' => 'fridges', 'f' => ['litres' => ['from' => '৩০০']]],
            ['in' => 'fridges', 'f' => ['warranty' => 'none']], ['in' => 'motorcycles', 'f' => ['made_year' => ['from' => '2018', 'to' => '2020']]], ['in' => 'vehicles', 'q' => 'pulsar', 'f' => ['made_year' => ['to' => '2018']]],
        ];
        $ids = array_map(fn (array $s) => $this->keep($s), $searches);
        $this->travel(1)->minutes();

        $this->liveAd('Walton ফ্রিজ ২৫২ লিটার', over: ['ad_brand_id' => $walton->getKey(), 'condition' => 'good', 'details' => ['litres' => '252', 'warranty' => 'none']]);
        $this->liveAd('পুরোনো ফ্রিজ', over: ['brand_name' => 'walton', 'price_paisa' => 900000, 'district' => 'bogura', 'upazila' => 'শেরপুর', 'area' => 'কলেজ রোড', 'details' => ['litres' => '320']]);
        $this->liveAd('Fridge 100% ok a_b', over: ['price_paisa' => 1500000, 'details' => ['litres' => 'অনেক']]);
        $this->liveAd('দোকানের ফ্রিজ', over: ['business_id' => $shop->getKey(), 'price_paisa' => 500000], by: $marked);
        $this->liveAd('ঠান্ডা রাখার যন্ত্র', by: $marked);
        $this->liveAd('ফোন বিক্রি', 'mobile_phones', ['ad_brand_id' => $samsung->getKey(), 'ad_model_id' => $model->getKey()]);
        $this->liveAd('ভালো ফোন', 'mobile_phones', ['brand_name' => 'SAMSUNG', 'model_name' => mb_strtoupper($model->name)]);
        $this->liveAd('Bajaj Pulsar', 'motorcycles', ['details' => $bike]);
        $this->liveAd('Pulsar ২০১৭', 'motorcycles', ['details' => ['made_year' => '2017']]);
        $this->assertSame(9, AdSearchMatch::run());

        $some = 0;
        foreach ($searches as $i => $typed) {
            $filters = AdSearches::read($typed);
            $want = $filters->apply(Ad::query()->shown())->pluck('ads.id')->map(strval(...))->sort()->values()->all();
            $this->assertSame($want, $this->hits($ids[$i]), json_encode($typed, JSON_UNESCAPED_UNICODE));
            $some += count($want) > 0 && count($want) < 9 ? 1 : 0;
        }
        $this->assertGreaterThan(28, $some);
        // Seen once: the next run has nothing.
        $this->assertSame(0, AdSearchMatch::run());
    }

    public function test_never_ones_own_nor_blocked_nor_what_was_there_before(): void
    {
        $other = $this->newPerson(['name' => 'করিম', 'mobile' => '+8801755667788']);
        $before = $this->liveAd('ফ্রিজ আগে থেকে', over: ['live_at' => now()->subHour(), 'listed_at' => now()->subHour()]);
        $id = $this->keep(['in' => 'fridges']);
        $this->travel(1)->minutes();
        $own = $this->liveAd('নিজের ফ্রিজ', by: $this->person);
        $draft = $this->liveAd('খসড়া ফ্রিজ', over: ['state' => Ad::REVIEW]);
        $held = $this->liveAd('আটকানো ফ্রিজ', over: ['held_at' => now()]);
        $shut = $this->liveAd('বন্ধ মানুষের ফ্রিজ', by: User::factory()->create(['status' => 'suspended']));
        $good = $this->liveAd('নতুন ফ্রিজ', by: $other);
        AdSearchMatch::run();
        $this->assertSame([(string) $good->id], $this->hits($id));

        // An admin lets the held one go, and it is news then; one that was changed and went live again is not found twice.
        $held->forceFill(['held_at' => null])->save();
        $good->forceFill(['live_at' => now()->addMinute()])->save();
        $this->travel(2)->minutes();
        $this->assertSame(2, AdSearchMatch::run());
        $this->assertCount(2, $this->hits($id));

        // Blocked by either of the two, or stopped by HisabDali.
        AdChatBlocks::block((string) $other->id, (string) $this->person->id);
        $this->liveAd('করিমের আরেকটা ফ্রিজ', by: $other);
        AdChatBlocks::unblock((string) $other->id, (string) $this->person->id);
        AdSearchMatch::run();
        $this->assertCount(3, $this->hits($id));
        AdChatBlocks::block((string) $this->person->id, (string) $other->id);
        $this->liveAd('ফ্রিজ ৪', by: $other);
        AdSearchMatch::run();
        DB::transaction(fn () => AdChatBlocks::unblock((string) $this->person->id, (string) $other->id));
        DB::transaction(fn () => AdChatBlocks::stop((string) $other->id, null, (string) $shut->user_id));
        $this->liveAd('ফ্রিজ ৫', by: $other);
        AdSearchMatch::run();
        $this->assertCount(3, $this->hits($id));

        // Off: nothing; an account that is shut hears nothing.
        $this->person->forceFill(['status' => 'suspended'])->save();
        $this->liveAd('ফ্রিজ ৬');
        AdSearchMatch::run();
        $this->person->forceFill(['status' => 'active'])->save();
        AdSearches::set(AdSearches::mine($this->person, $id), false);
        $this->liveAd('ফ্রিজ ৭');
        AdSearchMatch::run();
        $this->assertCount(3, $this->hits($id));
        $this->assertNotContains((string) $before->id, $this->hits($id));
        $this->assertNotContains((string) $own->id, $this->hits($id));
        $this->assertNotContains((string) $draft->id, $this->hits($id));
    }

    public function test_as_many_questions_for_one_search_as_for_many(): void
    {
        $count = function (): int {
            $this->liveAd('ফ্রিজ '.Str::random(4));
            DB::flushQueryLog();
            DB::enableQueryLog();
            AdSearchMatch::run();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->keep(['q' => 'ফ্রিজ']);
        $count();
        $one = $count();

        for ($i = 0; $i < 30; $i++) {
            $this->keep(['q' => 'ফ্রিজ', 'min' => (string) (1000 + $i)], $this->newPerson());
        }

        $this->assertSame($one, $count());
        $this->assertSame(33, DB::table('ad_search_hits')->count());
    }
}
