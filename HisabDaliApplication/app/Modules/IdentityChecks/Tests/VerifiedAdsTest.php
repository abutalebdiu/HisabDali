<?php

namespace App\Modules\IdentityChecks\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\AdChats\Support\AdChats;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Classifieds\Database\Seeders\AdCategorySeeder;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdCatalog;
use App\Modules\Classifieds\Support\AdFilters;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Tests\LiveAds;
use App\Modules\IdentityChecks\Support\IdentityChecks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M80.13 with M80.04, M80.05: the mark on the card, the ad and the person's page, "only verified sellers", and a little higher among the newest. Added by hand (batch 22). */
class VerifiedAdsTest extends TestCase
{
    use IdentityTestSetup {
        setUp as setUpIdentity;
    }
    use LiveAds;

    protected function setUp(): void
    {
        $this->setUpIdentity();
        config(['hisabdali.storefront.sample_products' => false]);
        $this->seed(ProductCategorySeeder::class);
        $this->seed(AdCategorySeeder::class);
    }

    /** @return list<string> titles in the order of the list */
    private function titles(array $query = [], int $page = 1): array
    {
        return array_map(fn (array $t) => $t['ad']->title, AdCatalog::search(AdFilters::read(Request::create('/ads', 'GET', $query + ['district' => 'all'])), $page)->items());
    }

    public function test_the_mark_stands_on_card_ad_and_person_and_goes_with_the_end(): void
    {
        $user = $this->somebody(['name' => 'সোহেল', 'mobile' => '+8801712345678']);
        $ad = $this->liveAd('যাচাই করা মানুষের ফ্রিজ', by: $user);
        $list = route('ads.category', ['category' => 'fridges', 'district' => 'all']);
        $means = 'হিসাবডালি এই অ্যাকাউন্টের মালিকের NID';
        foreach ([$list, route('ads.show', $ad->slug), route('ads.person', $user->id)] as $url) {
            $this->get($url)->assertOk()->assertDontSee($means);
        }
        $this->get(route('ads.person', $user->id))->assertSee('পরিচয় যাচাই করা হয়নি');
        $check = $this->verified($user);
        foreach ([$list, route('ads.show', $ad->slug), route('ads.person', $user->id)] as $url) {
            $html = $this->get($url)->assertOk()->assertSee($means)->getContent();
            $this->noNumber($html, $ad);
            foreach (['9987654321', '4321', '৪৩২১', 'মোঃ সোহেল রানা', $check->number] as $secret) {
                $this->assertStringNotContainsString($secret, $html);
            }
        }
        IdentityChecks::end($check, 'misused', null, (string) $this->somebody()->id);
        $this->get(route('ads.show', $ad->slug))->assertOk()->assertDontSee($means);
    }

    public function test_an_ad_of_a_shop_has_the_mark_of_its_owner(): void
    {
        [$owner, $staff] = [$this->somebody(), $this->somebody()];
        $business = Business::query()->forceCreate(['owner_id' => $owner->id, 'name' => 'রানা ইলেকট্রনিক্স', 'type' => 'electronics', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->liveAd('দোকানের ফ্রিজ', over: ['business_id' => $business->id], by: $staff);
        $this->liveAd('কর্মীর নিজের ফ্রিজ', by: $staff);
        $mark = $this->verified($staff);
        $this->assertSame(['কর্মীর নিজের ফ্রিজ'], $this->titles(['verified' => '1']));
        IdentityChecks::end($mark, 'other_person', null, (string) $owner->id);
        $this->verified($owner, '1112223334');
        $this->assertSame(['দোকানের ফ্রিজ'], $this->titles(['verified' => '1']));
        $this->assertTrue(Ad::query()->where('title', 'দোকানের ফ্রিজ')->sole()->isVerified());
    }

    public function test_only_verified_sellers_is_a_filter(): void
    {
        $user = $this->somebody();
        $this->verified($user);
        $this->liveAd('ভালো ফ্রিজ এক', by: $user);
        $this->liveAd('ভালো ফ্রিজ দুই');
        $this->assertCount(2, $this->titles());
        $this->assertSame(['ভালো ফ্রিজ এক'], $this->titles(['verified' => '1']));
        $this->assertCount(2, $this->titles(['verified' => 'x']));
        $filters = AdFilters::read(Request::create('/ads', 'GET', ['verified' => '1', 'district' => 'all']));
        $this->assertSame(['1', false, true], [$filters->query()['verified'], $filters->isPlain(), $filters->everywhere()->verified]);
        $page = $this->get(route('ads.category', ['category' => 'fridges', 'district' => 'all', 'verified' => 1]))->assertOk()->assertSee('শুধু যাচাইকৃত বিক্রেতা')->assertSee('ভালো ফ্রিজ এক')->assertDontSee('ভালো ফ্রিজ দুই');
        $this->assertMatchesRegularExpression('/name="verified" value="1"\s+checked/', (string) $page->getContent());
        // Vehicles of showrooms stand in the same list and follow the same filter.
        $this->get(route('ads.category', ['category' => 'vehicles', 'district' => 'all', 'verified' => 1]))->assertOk();
    }

    public function test_a_verified_person_stands_a_little_higher_among_the_newest_only(): void
    {
        $user = $this->somebody();
        $this->verified($user);
        $at = fn (int $hours) => ['listed_at' => now()->subHours($hours), 'live_at' => now()->subHours($hours)];
        $this->liveAd('যাচাই ১০ ঘণ্টা', over: $at(10) + ['price_paisa' => 300], by: $user);
        $this->liveAd('সাধারণ ২ ঘণ্টা', over: $at(2) + ['price_paisa' => 200]);
        $this->liveAd('যাচাই ২০ ঘণ্টা', over: $at(20) + ['price_paisa' => 100], by: $user);
        $this->liveAd('TOP ৫০ ঘণ্টা', over: $at(50) + ['price_paisa' => 400, 'top_until' => now()->addDay()]);
        $this->liveAd('নিচে রাখা', over: $at(1) + ['price_paisa' => 500, 'low_until' => now()->addDay()], by: $user);
        $lifted = ['TOP ৫০ ঘণ্টা', 'যাচাই ১০ ঘণ্টা', 'সাধারণ ২ ঘণ্টা', 'যাচাই ২০ ঘণ্টা', 'নিচে রাখা'];
        $this->assertSame($lifted, $this->titles());
        $this->assertSame($lifted, AdCatalog::some(10)->pluck('title')->all());
        $this->assertSame(['যাচাই ২০ ঘণ্টা', 'সাধারণ ২ ঘণ্টা', 'যাচাই ১০ ঘণ্টা', 'TOP ৫০ ঘণ্টা', 'নিচে রাখা'], $this->titles(['sort' => 'price_low']));
        AdSettings::fake(['verified_lift_hours' => 0]);
        $this->assertSame(['TOP ৫০ ঘণ্টা', 'সাধারণ ২ ঘণ্টা', 'যাচাই ১০ ঘণ্টা', 'যাচাই ২০ ঘণ্টা', 'নিচে রাখা'], $this->titles());
    }

    public function test_every_ad_stands_on_one_page_and_a_long_list_asks_no_more(): void
    {
        $people = [];
        for ($i = 0; $i < 6; $i++) {
            $people[] = $this->somebody();
            $i % 2 === 0 && $this->verified($people[$i], '99900011'.str_pad((string) $i, 2, '0', STR_PAD_LEFT));
        }
        for ($i = 0; $i < 30; $i++) {
            $this->liveAd('ফ্রিজ নম্বর '.$i, over: ['listed_at' => now()->subHours(intdiv($i, 3))], by: $people[$i % 6]);
        }
        $pages = [...$this->titles(page: 1), ...$this->titles(page: 2)];
        $this->assertSame([30, 30], [count($pages), count(array_unique($pages))]);

        $asked = function (int $limit): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            AdCatalog::some($limit)->each(fn (Ad $ad) => $ad->isVerified());

            return count(DB::getQueryLog());
        };
        $this->assertSame($asked(3), $asked(24));
    }

    public function test_the_admin_sets_how_much_higher(): void
    {
        AdSettings::fake(null);
        $this->signInAdmin();
        $this->get(route('admin.ads.settings'))->assertOk()->assertSee('যাচাইকৃত মানুষের বিজ্ঞাপন কত ঘণ্টা নতুন ধরা হবে');
        $this->assertSame(12, AdSettings::get('verified_lift_hours'));
        $days = array_intersect_key(AdSettings::all(), array_flip(['life_days', 'renew_on', 'renew_days', 'warn_days']));
        $this->put(route('admin.ads.settings.save'), ['group' => 'days', 'verified_lift_hours' => '৬'] + $days)->assertSessionHasNoErrors();
        $this->assertSame(6, (int) AdSettings::get('verified_lift_hours'));
        $this->put(route('admin.ads.settings.save'), ['group' => 'days', 'verified_lift_hours' => '500'] + $days)->assertSessionHasErrors('verified_lift_hours');
    }

    public function test_the_head_of_a_talk_shows_the_mark(): void
    {
        $poster = $this->somebody();
        $ad = $this->liveAd('ফ্রিজ বিক্রি হবে', by: $poster);
        $this->verified($poster);
        $buyer = $this->signIn(User::factory()->create(['name' => 'করিম']));
        $chat = AdChats::start($buyer, (string) $ad->id, 'এখনো আছে?', []);
        $this->get(route('account.ad_chats.show', $chat))->assertOk()->assertSee('যাচাইকৃত');
        $this->signIn($poster);
        $this->get(route('account.ad_chats.show', $chat))->assertOk()->assertDontSee('যাচাইকৃত');
    }
}
