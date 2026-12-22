<?php

namespace App\Modules\AdBoosts\Tests;

use App\Models\JournalLine;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\AdBoosts\Support\AdIncome;
use App\Modules\AdBoosts\Support\AdLife;
use App\Modules\AdReview\Support\AdReviews;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSms;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdStats;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M80.09 "My ads": tabs, figures and days left; sold, renewed, given again; the job that warns and ends; and the money of a sale in the person's own book. Added by hand (batch 20). */
class MyAdsTest extends TestCase
{
    use AdBoostTestSetup, RefreshDatabase;

    public function test_tabs_show_each_ad_where_it_stands(): void
    {
        $live = $this->myAd(['expires_at' => now()->addDays(12)], 'চালু ফ্রিজ');
        $this->myAd(['state' => Ad::SOLD, 'sold_at' => now(), 'sold_paisa' => 1700000], 'বিক্রি হওয়া ফ্রিজ');
        $this->myAd(['state' => Ad::EXPIRED, 'expires_at' => now()->subDay()], 'শেষ হওয়া ফ্রিজ');
        $this->myAd(['state' => Ad::REJECTED, 'admin_reason' => 'নিষিদ্ধ'], 'বাতিল ফ্রিজ');
        $this->liveAd('অন্যের ফ্রিজ');
        AdStats::count($live, 'views');
        AdStats::count($live, 'views');

        $page = $this->asPerson()->get(route('account.ads'))->assertOk()->assertSee('চালু ফ্রিজ')->assertSee('বিক্রি হওয়া ফ্রিজ')->assertDontSee('অন্যের ফ্রিজ');
        $page->assertSee(__('ad_boosts.mine.what.views').': <strong>২</strong>', false)->assertSee('১২')->assertSee('১৭,০০০');
        $this->get(route('account.ads', ['show' => 'over']))->assertOk()->assertSee('বিক্রি হওয়া ফ্রিজ')->assertSee('শেষ হওয়া ফ্রিজ')->assertDontSee('চালু ফ্রিজ');
        $this->get(route('account.ads', ['show' => 'rejected']))->assertOk()->assertSee('বাতিল ফ্রিজ')->assertDontSee('চালু ফ্রিজ');
        $this->get(route('account.ads', ['show' => 'draft']))->assertOk()->assertSee(__('ad_boosts.mine.none_here'));
        $this->get(route('account.ads', ['show' => ['x']]))->assertOk();
        $this->get(route('account.ads.show', $live))->assertOk()->assertSee('২');
    }

    public function test_the_list_asks_no_more_for_more_ads(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->asPerson()->get(route('account.ads'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->myAd();
        $this->myAd();
        $few = $count();
        for ($i = 0; $i < 6; $i++) {
            $this->myAd();
        }
        $this->assertLessThanOrEqual($few + 1, $count());
    }

    public function test_sold_with_and_without_the_sum(): void
    {
        $ad = $this->myAd();
        $this->asPerson()->post(route('account.ads.sold', $ad), ['sold_for' => 'অনেক'])->assertSessionHasErrors('sold_for');
        $this->post(route('account.ads.sold', $ad), ['sold_for' => '১৭,৫০০'])->assertSessionHasNoErrors()->assertRedirect(route('account.ads.show', $ad));
        $this->assertSame([Ad::SOLD, 1750000], [$ad->refresh()->state, $ad->sold_paisa]);
        $this->get(route('ads.index'))->assertDontSee($ad->title);
        $this->post(route('account.ads.sold', $ad))->assertSessionHasErrors('ad');
        $this->assertStringNotContainsString('1750000', (string) json_encode(DB::table('audit_logs')->where('event', 'market.ad.sold')->get()));

        $other = $this->liveAd('অন্যের ফ্রিজ');
        foreach (['sold', 'renew', 'again', 'income'] as $step) {
            $this->post(route('account.ads.'.$step, $other))->assertNotFound();
        }
        $this->get(route('account.ads.show', $other))->assertNotFound();
        $this->post(route('account.ads.sold', $this->myAd()))->assertSessionHasNoErrors();
        $this->assertNull(Ad::query()->where('user_id', $this->person->getKey())->whereNull('sold_paisa')->sole()->sold_paisa);
    }

    public function test_renewed_once_in_a_week_and_the_last_day_stays(): void
    {
        $ad = $this->myAd();
        $last = $ad->expires_at;
        $this->asPerson()->post(route('account.ads.renew', $ad))->assertSessionHasErrors('ad');
        $this->travel(7)->days();
        $this->post(route('account.ads.renew', $ad))->assertSessionHasNoErrors();
        $this->assertTrue($ad->refresh()->listed_at->equalTo(now()));
        $this->assertTrue($ad->expires_at->equalTo($last));
        $this->post(route('account.ads.renew', $ad))->assertSessionHasErrors('ad');

        // A paid lift in between takes nothing from the free renewal.
        $this->travel(6)->days();
        $this->paid($ad, 'bump::2000');
        $this->travel(1)->days();
        $this->post(route('account.ads.renew', $ad))->assertSessionHasNoErrors();

        $this->travel(7)->days();
        AdSettings::fake(['renew_on' => 0]);
        $this->post(route('account.ads.renew', $ad))->assertSessionHasErrors('ad');
    }

    public function test_the_job_warns_once_and_ends_the_ad(): void
    {
        AdSettings::fake(['sms_expiring' => 1]);
        $ad = $this->myAd(['expires_at' => now()->addDays(10)]);
        $this->assertSame([0, 0], array_values(array_intersect_key(AdLife::run(), ['warned' => 0, 'ended' => 0])));
        $this->travel(8)->days();
        $this->assertSame(1, AdLife::run()['warned']);
        $this->assertSame(0, AdLife::run()['warned']);
        $this->assertStringContainsString((string) $ad->number, $this->told());
        $this->assertSame(1, AdSms::query()->where('user_id', $this->person->getKey())->count());
        $this->travel(3)->days();
        $this->assertSame(1, AdLife::run()['ended']);
        $this->assertSame(Ad::EXPIRED, $ad->refresh()->state);
        $this->get(route('ads.show', $ad->slug))->assertDontSee($ad->contact_mobile);
        $this->artisan('schedule:list')->assertSuccessful()->expectsOutputToContain('ad-life');
    }

    public function test_given_again_with_one_press(): void
    {
        $ad = $this->asPerson()->sentAd();
        AdReviews::approve((string) $ad->getKey(), (string) User::factory()->create()->getKey());
        $this->travel(61)->days();
        AdLife::run();
        $this->asPerson()->get(route('account.ads'))->assertOk()->assertSee(route('account.ads.again', $ad));
        $this->post(route('account.ads.again', $ad))->assertSessionHasNoErrors()->assertRedirect(route('account.ads'));
        $number = $ad->number;
        $this->assertSame([Ad::REVIEW, $number, 1], [$ad->refresh()->state, $ad->number, $ad->photos()->count()]);
        AdReviews::approve((string) $ad->getKey(), (string) User::factory()->create()->getKey());
        $this->assertTrue($ad->refresh()->expires_at->equalTo(now()->addDays(60)));
        $this->asPerson()->post(route('account.ads.again', $ad))->assertSessionHasErrors('ad');

        // No free place left: it waits as a draft, with the reason.
        $this->post(route('account.ads.sold', $ad), ['sold_for' => '100'])->assertSessionHasNoErrors();
        AdSettings::fake(['free_electronics' => 0, 'free_other' => 0]);
        $this->post(route('account.ads.again', $ad))->assertRedirect(route('ads.look', $ad))->assertSessionHasErrors('ad');
        $this->assertSame([Ad::DRAFT, null, null], [$ad->refresh()->state, $ad->sold_at, $ad->sold_paisa]);
    }

    public function test_the_money_of_a_sale_in_the_own_book(): void
    {
        $home = BusinessSetup::create($this->person, ['name' => 'বাড়ির হিসাব', 'type' => 'personal', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $shop = BusinessSetup::create($this->person, ['name' => 'রহিম স্টোর', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $strange = BusinessSetup::create($this->newPerson(), ['name' => 'অন্যের বাড়ি', 'type' => 'personal', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $ad = $this->myAd(['state' => Ad::SOLD, 'sold_at' => now()->subDay(), 'sold_paisa' => 1750000]);
        $choices = AdIncome::choices($this->person, $ad);
        $this->assertSame(['বাড়ির হিসাব'], array_keys($choices));
        $this->asPerson()->get(route('account.ads.show', $ad))->assertOk()->assertSee('বাড়ির হিসাব')->assertDontSee('রহিম স্টোর');
        $pick = (string) array_key_first($choices['বাড়ির হিসাব']);
        $account = explode(':', $pick)[1];

        foreach (['', 'x', $strange->getKey().':'.$account, $shop->getKey().':'.$account, $home->getKey().':'.$home->getKey()] as $bad) {
            $this->post(route('account.ads.income', $ad), ['income' => $bad])->assertSessionHasErrors('income');
        }
        $this->assertSame(0, Voucher::withoutGlobalScope('business')->count());

        $this->post(route('account.ads.income', $ad), ['income' => $pick])->assertSessionHasNoErrors();
        $voucher = Voucher::withoutGlobalScope('business')->sole();
        $this->assertSame([$home->getKey(), 1750000, '2027-01-09'], [$voucher->business_id, (int) $voucher->total_paisa, $voucher->voucher_date->toDateString()]);
        $this->assertSame((string) $voucher->getKey(), (string) $ad->refresh()->income_voucher_id);
        $this->assertSame(1750000, (int) JournalLine::withoutGlobalScope('business')->where('account_id', $account)->sum('debit'));
        $this->post(route('account.ads.income', $ad), ['income' => $pick])->assertSessionHasErrors('income');
        $link = $this->get(route('account.ads.show', $ad))->assertOk()->assertSee($voucher->number);
        preg_match('#href="([^"]*panel/[^"]*'.$voucher->getKey().'[^"]*)"#', (string) $link->getContent(), $found);
        if ($found !== []) {
            $this->withSession([CurrentBusiness::SESSION_KEY => $home->getKey()])->get(html_entity_decode($found[1]))->assertOk()->assertSee($voucher->number);
        }
        $this->assertNotSame([], $found);

        CurrentBusiness::clear();
        // The business the ad was posted for is offered as well; without a sum nothing is.
        $forShop = $this->myAd(['state' => Ad::SOLD, 'sold_at' => now(), 'sold_paisa' => 5000, 'business_id' => $shop->getKey()]);
        $this->assertCount(2, AdIncome::choices($this->person, $forShop));
        $this->assertSame([], AdIncome::choices($this->person, $this->myAd(['state' => Ad::SOLD, 'sold_at' => now()])));

        // Nothing is left of the book that was open.
        $this->assertNull(CurrentBusiness::id());
    }
}
