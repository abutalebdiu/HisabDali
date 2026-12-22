<?php

namespace App\Modules\BigListings\Tests;

use App\Modules\BigListings\Models\ListingViewing;
use App\Modules\BigListings\Support\BigListings;
use App\Modules\BigListings\Support\BigSettings;
use App\Modules\BigListings\Support\ViewingTimes;
use App\Modules\BigListings\Support\Viewings;
use App\Modules\Listings\Models\OnlineListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** M15.14 Asking for a time to come, both sides' answers, reminders and what a stranger cannot see. Added by hand (batch 17). */
class ViewingsTest extends TestCase
{
    use BigTestSetup;
    use RefreshDatabase;

    private const ASK = ['day' => '2026-12-24', 'time' => '11:00', 'name' => 'করিম মিয়া', 'mobile' => '০১৮১১-২২৩৩৪৪', 'note' => 'সাথে মিস্ত্রি আনব'];

    private function ask(OnlineListing $listing, array $over = []): ListingViewing
    {
        $this->post(route('shop.big.viewing', $listing->slug), $over + self::ASK)->assertSessionHasNoErrors()->assertRedirect();

        return ListingViewing::query()->latest('created_at')->orderByDesc('id')->firstOrFail();
    }

    private function step(ListingViewing $viewing, array $data): \Illuminate\Testing\TestResponse
    {
        return $this->from(route('panel.viewings.index'))->post(route('panel.viewings.step', $viewing), $data);
    }

    public function test_the_buyer_asks_and_the_seller_agrees(): void
    {
        $listing = $this->inShop();
        $user = $this->buyer();
        $viewing = $this->ask($listing);
        $this->assertSame(['asked', '2026-12-24 05:00', '+8801811223344'], [$viewing->state, $viewing->wanted_at->format('Y-m-d H:i'), $viewing->person_mobile]);
        $this->assertSame(1, $this->heard((string) $this->owner['user']->id, 'viewing.for_seller'));
        $page = route('shop.viewings.show', $viewing);
        $this->reads($page)->assertSee('১১:০০')->assertDontSee('1711223344');
        $this->reads(route('shop.viewings.index'))->assertSee('টাটা পিকআপ ১ টন');
        $this->reads(route('shop.show', $listing->slug))->assertSee(__('big_listings.site.viewing_open'));
        // Once for a thing.
        $this->post(route('shop.big.viewing', $listing->slug), self::ASK)->assertSessionHasErrors('day');

        $this->backAs($this->owner);
        $this->reads(route('panel.viewings.index'))->assertSee('করিম মিয়া')->assertSee('সাথে মিস্ত্রি আনব')->assertSee('tel:+8801811223344', false);
        $this->step($viewing, ['step' => 'done'])->assertSessionHasErrors('step');
        $this->step($viewing, ['step' => 'accept'])->assertSessionHasNoErrors();
        $this->assertSame(['agreed', '2026-12-24 05:00'], [$viewing->refresh()->state, $viewing->meets_at->format('Y-m-d H:i')]);
        $this->assertSame(1, $this->heard((string) $user->id, 'viewing.for_buyer'));
        $this->reads(route('panel.viewings.index', ['show' => 'agreed']))->assertSee('করিম মিয়া');

        // Both are reminded once, a few hours before.
        $this->assertSame(0, Viewings::run()['reminded']);
        Carbon::setTestNow(Carbon::parse('2026-12-24 03:00:00'));
        $this->assertSame([1, 0], [Viewings::run()['reminded'], Viewings::run()['reminded']]);
        $this->assertSame([2, 2], [$this->heard((string) $user->id, 'viewing.for_buyer'), $this->heard((string) $this->owner['user']->id, 'viewing.for_seller')]);
        $this->step($viewing, ['step' => 'missed'])->assertSessionHasErrors('step');
        Carbon::setTestNow(Carbon::parse('2026-12-24 08:00:00'));
        $this->step($viewing, ['step' => 'done'])->assertSessionHasNoErrors();
        $this->assertSame('done', $viewing->refresh()->state);
        $this->reads(route('panel.viewings.index', ['show' => 'over']))->assertSee('করিম মিয়া');
        $this->actingAs($user, 'web');
        $this->get($page)->assertOk()->assertDontSee(__('listing_viewings.buyer_steps.withdraw'));

        // After some months nothing of the person is left.
        Carbon::setTestNow(now()->addMonths(7));
        $this->assertSame(1, Viewings::run()['deleted']);
    }

    public function test_another_time_back_and_forth(): void
    {
        $listing = $this->inShop();
        $user = $this->buyer();
        $viewing = $this->ask($listing);
        $this->backAs($this->owner);
        $this->step($viewing, ['step' => 'offer'])->assertSessionHasErrors(['day', 'time']);
        $this->step($viewing, ['step' => 'offer', 'day' => '2026-12-25', 'time' => '23:00'])->assertSessionHasErrors('time');
        $this->step($viewing, ['step' => 'offer', 'day' => '2026-12-25', 'time' => '15:00', 'answer' => 'সকালে বাইরে থাকব'])->assertSessionHasNoErrors();
        $this->assertSame('offered', $viewing->refresh()->state);

        $this->actingAs($user, 'web');
        $go = route('shop.viewings.step', $viewing);
        $this->reads(route('shop.viewings.show', $viewing))->assertSee('সকালে বাইরে থাকব')->assertSee(__('listing_viewings.buyer_steps.accept'));
        $this->post($go, ['step' => 'again', 'day' => '2026-12-26', 'time' => '12:00'])->assertSessionHasNoErrors();
        $this->assertSame(['asked', '2026-12-26 06:00'], [$viewing->refresh()->state, $viewing->wanted_at->format('Y-m-d H:i')]);
        $this->post($go, ['step' => 'accept'])->assertSessionHasErrors('step');

        $this->backAs($this->owner);
        $this->step($viewing, ['step' => 'offer', 'day' => '2026-12-27', 'time' => '10:00'])->assertSessionHasNoErrors();
        $this->actingAs($user, 'web');
        $this->post($go, ['step' => 'accept'])->assertSessionHasNoErrors();
        $this->assertSame(['agreed', '2026-12-27 04:00'], [$viewing->refresh()->state, $viewing->meets_at->format('Y-m-d H:i')]);
        // Now the buyer needs the number to find the place.
        $this->get(route('shop.viewings.show', $viewing))->assertSee('tel:+8801711223344', false);
        $this->post($go, ['step' => 'withdraw'])->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $viewing->refresh()->state);

        // Refused and called off need a reason the buyer reads.
        $second = $this->ask($listing);
        $this->backAs($this->owner);
        $this->step($second, ['step' => 'refuse'])->assertSessionHasErrors('answer');
        $this->step($second, ['step' => 'refuse', 'answer' => 'গাড়ি মেরামতে আছে'])->assertSessionHasNoErrors();
        $this->actingAs($user, 'web');
        $this->get(route('shop.viewings.show', $second))->assertSee('গাড়ি মেরামতে আছে');
    }

    public function test_a_visitor_without_an_account_has_a_key_and_strangers_see_nothing(): void
    {
        $listing = $this->inShop();
        $answer = $this->post(route('shop.big.viewing', $listing->slug), self::ASK)->assertSessionHasNoErrors();
        $viewing = ListingViewing::query()->sole();
        $mine = route('shop.viewings.show', [$viewing->id, $viewing->view_key]);
        $answer->assertRedirect($mine);
        $this->reads($mine)->assertSee(__('listing_viewings.keep_link'))->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get(route('shop.viewings.show', $viewing))->assertNotFound();
        $this->get(route('shop.viewings.show', [$viewing->id, str_repeat('a', 40)]))->assertNotFound();
        $this->post(route('shop.viewings.step', $viewing), ['step' => 'withdraw'])->assertNotFound();
        $this->get(route('shop.viewings.index'))->assertRedirect(route('login'));
        // The same number asks from another browser.
        $this->visitor();
        $this->post(route('shop.big.viewing', $listing->slug), ['time' => '15:00'] + self::ASK)->assertSessionHasErrors('day');

        $other = $this->newSeller('bogura', 'যমুনা মোটরস', 'jamuna');
        $this->backAs($other);
        $this->get(route('panel.viewings.index'))->assertOk()->assertDontSee('করিম মিয়া');
        $this->step($viewing, ['step' => 'accept'])->assertNotFound();
        $this->visitor();
        $this->buyer('+8801911223344');
        $this->get(route('shop.viewings.show', $viewing))->assertNotFound();

        $this->visitor();
        $this->post(route('shop.viewings.step', $viewing), ['step' => 'withdraw', 'key' => $viewing->view_key])->assertRedirect($mine);
        $this->assertSame('withdrawn', $viewing->refresh()->state);

        BigSettings::fake(['guest_viewings' => 0]);
        $this->reads(route('shop.show', $listing->slug))->assertSee(__('big_listings.site.viewing_login'))->assertDontSee('name="day"', false);
        $this->post(route('shop.big.viewing', $listing->slug), self::ASK)->assertSessionHasErrors('mobile');
    }

    public function test_only_the_sellers_days_and_hours(): void
    {
        BigSettings::fake(['days_ahead' => 10, 'notice_hours' => 4, 'slot_minutes' => 90]);
        $listing = $this->inShop(['view_days' => ['tue', 'thu'], 'view_from' => '১০:০০', 'view_to' => '15:00']);
        $big = $this->big($listing);
        $this->assertSame(['10:00', '11:30', '13:00'], array_keys(ViewingTimes::times($big)));
        // It is Tuesday 12:00 now: today is too late for four hours before.
        $this->assertSame(['2026-12-24', '2026-12-29', '2026-12-31'], array_keys(ViewingTimes::days($big)));
        $send = fn (array $over) => $this->post(route('shop.big.viewing', $listing->slug), $over + self::ASK);
        foreach ([['day' => '2026-12-23'], ['time' => '12:00'], ['day' => '2027-03-04'], ['day' => '2026-12-22', 'time' => '13:00'], ['day' => '2026-12-17', 'time' => '10:00']] as $wrong) {
            $send($wrong)->assertSessionHasErrors('time');
        }
        $send(['day' => 'কাল', 'name' => '1', 'mobile' => '55'])->assertSessionHasErrors(['day', 'name', 'mobile']);
        $send(['time' => '11:30'])->assertSessionHasNoErrors();
    }

    public function test_the_limits_the_own_business_and_silence(): void
    {
        BigSettings::fake(['max_open' => 1]);
        $first = $this->inShop();
        $second = $this->inShop(['name' => 'হিনো ট্রাক']);
        $this->backAs($this->owner);
        $this->post(route('shop.big.viewing', $first->slug), self::ASK)->assertSessionHasErrors('day');
        $this->get(route('shop.show', $first->slug))->assertSee(__('big_listings.site.own'))->assertDontSee('name="day"', false);

        $user = $this->buyer();
        $viewing = $this->ask($first);
        $this->post(route('shop.big.viewing', $second->slug), self::ASK)->assertSessionHasErrors('day');
        // Nobody answered in time.
        Carbon::setTestNow(Carbon::parse('2026-12-24 06:00:00'));
        $this->assertSame(1, Viewings::run()['over']);
        $this->assertSame(['no_answer', 1], [$viewing->refresh()->state, $this->heard((string) $user->id, 'viewing.for_buyer')]);

        // Sold: whoever wanted to come hears it.
        $next = $this->ask($second, ['day' => '2026-12-28']);
        BigListings::sold($this->business, $second, null);
        $this->assertSame(['called_off', 'বিক্রি হয়ে গেছে।'], [$next->refresh()->state, $next->answer]);
        $this->assertSame(2, $this->heard((string) $user->id, 'viewing.for_buyer'));
        $this->reads(route('shop.viewings.show', $next))->assertSee(__('listing_viewings.gone'));

        // Somebody who may not work with orders.
        $this->signInStaff($this->business, 'viewer');
        $this->step($next, ['step' => 'accept'])->assertForbidden();
    }
}
