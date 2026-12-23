<?php

namespace App\Modules\AdSearches\Tests;

use App\Models\User;
use App\Modules\AdChats\Support\AdChatBlocks;
use App\Modules\AdSearches\Models\AdSearch;
use App\Modules\AdSearches\Support\AdSearches;
use App\Modules\AdSearches\Support\AdSearchNews;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSms;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdSmsSender;
use App\Modules\Classifieds\Tests\AdTestSetup;
use App\Modules\Classifieds\Tests\LiveAds;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M80.15 News of kept searches: several ads in one notice, each once, once a day for who wants that, an SMS only when switched on and asked for, and the end after long silence, told before. Added by hand (batch 24). */
class AdSearchNewsTest extends TestCase
{
    use AdTestSetup {
        setUp as setUpAds;
    }
    use LiveAds, RefreshDatabase;

    protected function setUp(): void
    {
        $this->setUpAds();
        $this->travelTo(Carbon::parse('2026-12-24 10:00', 'Asia/Dhaka'));
    }

    private function keep(array $typed, string $how = 'now', bool $sms = false, ?User $by = null): AdSearch
    {
        return AdSearches::keep($by ?? $this->person, AdSearches::read($typed), null, $how, $sms)[0];
    }

    /** @return list<string> "title | body" of the notices, the oldest first */
    private function news(?User $of = null): array
    {
        return DB::table('notifications')->where('user_id', ($of ?? $this->person)->getKey())->where('type', 'ad.search')->where('channel', 'in_app')->orderBy('created_at')->orderBy('id')->get()->map(fn ($n) => $n->title.' | '.$n->body)->all();
    }

    public function test_several_ads_are_one_notice_and_each_is_told_once(): void
    {
        $search = $this->keep(['in' => 'fridges']);
        $second = $this->keep(['q' => 'walton']);
        $this->assertSame(['ads' => 0, 'told' => 0, 'warned' => 0, 'ended' => 0], AdSearchNews::run());

        $this->liveAd('ঠান্ডা মেশিন');
        $this->travel(5)->minutes();
        $this->assertSame(1, AdSearchNews::run()['told']);
        $this->assertSame(['আপনার খোঁজে নতুন বিজ্ঞাপন | ঠান্ডা মেশিন ('.$search->name.')'], $this->news());
        $this->assertSame(route('account.ad_searches.open', $search, absolute: false), DB::table('notifications')->where('type', 'ad.search')->value('url'));

        // Not again within half an hour; then all together, the one that fits both searches counted once.
        $this->liveAd('Walton ফ্রিজ');
        $this->travel(5)->minutes();
        $this->assertSame([1, 0], [AdSearchNews::run()['ads'], count($this->news()) - 1]);
        $gone = $this->liveAd('বিক্রি হয়ে যাওয়া ফ্রিজ');
        $this->liveAd('ছোট ফ্রিজ');
        AdSearchNews::run();
        $gone->forceFill(['state' => Ad::SOLD, 'sold_at' => now(), 'closed_at' => now()])->save();
        $this->travel(31)->minutes();
        AdSearchNews::run();
        $this->assertSame('আপনার খোঁজে নতুন ২ টা বিজ্ঞাপন | ২ টা খোঁজে নতুন বিজ্ঞাপন এসেছে।', $this->news()[1]);
        $this->assertSame(0, DB::table('ad_search_hits')->whereNull('told_at')->count());

        // Changed and live again: told before. The other search alone brings nothing new either.
        Ad::query()->where('title', 'ছোট ফ্রিজ')->sole()->forceFill(['title' => 'Walton ছোট ফ্রিজ', 'live_at' => now()])->save();
        $this->travel(40)->minutes();
        AdSearchNews::run();
        $this->assertCount(2, $this->news());
        $this->assertSame(2, DB::table('ad_search_hits')->where('ad_search_id', $second->getKey())->count());
    }

    public function test_once_a_day_at_the_hour_and_in_the_persons_language(): void
    {
        $this->person->forceFill(['locale' => 'en'])->save();
        $this->keep(['in' => 'fridges'], 'daily');
        $this->liveAd('ফ্রিজ ১');
        $this->travel(5)->minutes();
        AdSearchNews::run();
        $this->liveAd('ফ্রিজ ২');
        $blocked = $this->liveAd('বিরক্ত করে এমন মানুষের ফ্রিজ');
        $this->travelTo(Carbon::parse('2026-12-25 08:55', 'Asia/Dhaka'));
        AdSearchNews::run();
        $this->assertSame([], $this->news());
        $this->travelTo(Carbon::parse('2026-12-25 09:05', 'Asia/Dhaka'));
        $this->liveAd('ফ্রিজ ৩');
        // Blocked between the find and the news.
        AdChatBlocks::block((string) $blocked->user_id, (string) $this->person->id);
        AdSearchNews::run();
        $this->assertCount(1, $this->news());
        $this->assertStringStartsWith('2 new ads for your search | ', $this->news()[0]);
        $this->travelTo(Carbon::parse('2026-12-25 23:55', 'Asia/Dhaka'));
        AdSearchNews::run();
        $this->assertCount(1, $this->news());
        $this->travelTo(Carbon::parse('2026-12-26 09:00:01', 'Asia/Dhaka'));
        AdSearchNews::run();
        $this->assertStringStartsWith('A new ad for your search | ফ্রিজ ৩', $this->news()[1]);
    }

    public function test_an_sms_only_when_it_is_on_and_was_asked_for_and_so_many_a_day(): void
    {
        $this->assertSame(0, AdSettings::defaults()['sms_search']);
        $this->assertFalse($this->keep(['in' => 'fridges'], sms: true)->with_sms);
        $quiet = $this->newPerson();
        AdSettings::fake(['sms_search' => 1, 'search_sms_day' => 1]);
        $this->assertTrue($this->keep(['in' => 'fridges'], sms: true)->with_sms);
        $this->keep(['in' => 'fridges'], by: $quiet);
        $unproved = $this->newPerson(['mobile_verified_at' => null]);
        $this->assertFalse($this->keep(['in' => 'fridges'], sms: true, by: $unproved)->with_sms);

        $this->liveAd('ফ্রিজ ১');
        AdSearchNews::run();
        $sms = AdSms::query()->sole();
        $this->assertSame([(string) $this->person->id, 'search'], [(string) $sms->user_id, $sms->event]);
        $this->assertStringContainsString('১ টা', $sms->body);
        $this->travel(31)->minutes();
        $this->liveAd('ফ্রিজ ২');
        AdSearchNews::run();
        $this->assertSame([1, 2], [AdSms::query()->count(), count($this->news())]);
        $this->travel(1)->days();
        $this->liveAd('ফ্রিজ ৩');
        AdSearchNews::run();
        $this->assertSame(2, AdSms::query()->count());
        // Switched off again by the admin.
        AdSettings::fake(['sms_search' => 0]);
        $this->travel(1)->days();
        $this->liveAd('ফ্রিজ ৪');
        AdSearchNews::run();
        $this->assertSame([2, 4], [AdSms::query()->count(), count($this->news())]);
        $this->assertContains('search', AdSmsSender::EVENTS);
    }

    public function test_it_ends_after_long_silence_and_says_so_before(): void
    {
        $search = $this->keep(['in' => 'fridges']);
        $other = $this->keep(['q' => 'টিভি']);
        $this->travel(82)->days();
        $this->assertSame(0, AdSearchNews::run()['warned']);
        AdSearches::visited($other);
        $this->travel(2)->days();
        $this->assertSame(1, AdSearchNews::run()['warned']);
        $this->assertSame(0, AdSearchNews::run()['warned']);
        $this->assertStringContainsString('৭ দিন পরে বন্ধ হবে', $this->news()[0]);
        $this->travel(5)->days();
        $this->assertSame(0, AdSearchNews::run()['ended']);
        $this->travel(3)->days();
        $this->assertSame(1, AdSearchNews::run()['ended']);
        $this->assertSame([false, true], [$search->refresh()->is_on, $other->refresh()->is_on]);
        $this->assertNotNull($search->ended_at);

        // The job stood still: the warning still comes first, and pressing "keep it on" is enough.
        $this->travel(200)->days();
        $done = AdSearchNews::run();
        $this->assertSame([1, 0], [$done['warned'], $done['ended']]);
        $this->actingAs($this->person, 'web');
        $this->post(route('account.ad_searches.go_on', $other))->assertRedirect();
        $this->travel(8)->days();
        $this->assertSame(0, AdSearchNews::run()['ended']);
    }

    public function test_switched_off_by_the_admin_nothing_is_told_later(): void
    {
        $this->keep(['in' => 'fridges']);
        AdSettings::fake(['searches_on' => 0]);
        $this->liveAd('ফ্রিজ ১');
        $this->assertSame(0, AdSearchNews::run()['told']);
        AdSettings::fake();
        AdSearchNews::run();
        $this->assertSame([], $this->news());
        $this->liveAd('ফ্রিজ ২');
        AdSearchNews::run();
        $this->assertCount(1, $this->news());
    }
}
