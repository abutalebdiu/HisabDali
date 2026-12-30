<?php

namespace App\Modules\SafeDeals\Tests;

use App\Models\PlatformAdmin;
use App\Models\User;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\SafeDeals\Models\SafeDeal;
use App\Modules\SafeDeals\Models\SafeDealTrouble;
use App\Modules\SafeDeals\Support\SafeDeals;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M80.18 The two do not agree: they settle it, or an admin decides with one appeal; the money waits until it is final. Added by hand (batch 48). */
class SafeDealTroubleTest extends TestCase
{
    use SafeDealSetup;

    /** @param array<string, mixed> $over */
    private function decides(SafeDeal $deal, array $over = [], string $role = 'super'): TestResponse
    {
        $this->admin($role);

        return $this->post(route('admin.safe_deals.decide', $deal->number), $over + ['back' => '18000', 'words' => 'ছবিতে দেখা যাচ্ছে দরজা ভাঙা।']);
    }

    public function test_they_settle_it_with_a_part_back(): void
    {
        $this->openDeals();
        $deal = $this->troubled();
        $this->assertSame([SafeDeal::TROUBLE, 0], [$deal->state, $this->backs($deal)]);
        $this->as($this->person);
        $this->assertNoNumber($this->whole($this->get(route('account.safe_deals.show', $deal->number)))->assertSee('দরজা বন্ধ হয় না')->assertSee('নষ্ট বা ভাঙা'));
        $this->good($this->person, $deal, 'answer', ['words' => 'দেওয়ার সময় ঠিক ছিল।', 'photos' => [$this->picture(5)]]);
        $this->press($this->person, $deal, 'answer', ['words' => 'আবার লিখছি এখানে।'])->assertSessionHasErrors('deal');
        $this->press($this->person, $deal, 'offer', ['back' => '১৮,০০১'])->assertSessionHasErrors('back');
        $this->good($this->person, $deal, 'offer', ['back' => '২,০০০.৫০']);

        // Not one's own offer, and only exactly the one that stands there.
        $this->press($this->person, $deal, 'take', ['back' => '2000.50', 'goods' => '0'])->assertSessionHasErrors('deal');
        $this->good($this->person, $deal, 'offer', ['back' => '1500']);
        $this->press($this->asker, $deal, 'take', ['back' => '2000.50', 'goods' => '0'])->assertSessionHasErrors('deal');
        $deal = $this->good($this->asker, $deal, 'take', ['back' => '1500', 'goods' => '0']);
        $this->assertSame([SafeDeal::DONE, 150000, 1650000, Ad::SOLD], [$deal->state, $this->backs($deal), $deal->payout->net_paisa, $deal->ad->state]);
        $this->assertSame(1650000, $deal->ad->sold_paisa);
        $this->as($this->asker);
        $this->whole($this->get(route('account.safe_deals.show', $deal->number)))->assertSee('দুজন একমত')->assertSee('৳১,৫০০');
        $this->assertMoneyFits();
    }

    public function test_the_thing_goes_back_first_and_then_the_money(): void
    {
        $this->openDeals();
        $deal = $this->troubled();
        $this->good($this->asker, $deal, 'offer', ['back' => '18000', 'goods' => '1']);
        $deal = $this->good($this->person, $deal, 'take', ['back' => '18000', 'goods' => '1']);
        $this->assertSame([SafeDeal::RETURNING, 0], [$deal->state, $this->backs($deal)]);
        $this->as($this->asker);
        $this->whole($this->get(route('account.safe_deals.show', $deal->number)))->assertSee('বিক্রেতাকে ফেরত দিন');
        $this->press($this->asker, $deal, 'returned')->assertSessionHasErrors('deal');

        // The seller says nothing: after the days an admin hears it, and the buyer can ask for a look.
        $this->travel(8)->days();
        $this->assertSame(1, SafeDeals::run()['still']);
        $again = $this->good($this->asker, $deal, 'trouble', ['reason' => 'other', 'words' => 'ফেরত দিয়েছি, উনি কিছু বলছেন না।']);
        $this->assertSame([SafeDeal::TROUBLE, 2], [$again->state, $again->troubles()->count()]);
        $this->decides($again)->assertSessionHasNoErrors();
        $this->travel(49)->hours();
        $this->assertSame(1, SafeDeals::run()['final']);
        $this->assertSame([SafeDeal::OFF, 'all_back', 1800000, null], [$again->refresh()->state, $again->end_reason, $this->backs($again), $again->ad->reserved_at]);
        $this->assertMoneyFits();

        // The plain way: the seller has it back.
        $deal = $this->looking(deal: $this->agreed(deal: $this->asked($deal->ad)));
        $this->good($this->asker, $deal, 'trouble', ['reason' => 'missing', 'words' => 'তাক দুটো নেই।']);
        $this->good($this->person, $deal, 'offer', ['back' => '17000', 'goods' => '1']);
        $this->good($this->asker, $deal, 'take', ['back' => '17000', 'goods' => '1']);
        $deal = $this->good($this->person, $deal, 'returned');
        $this->assertSame([SafeDeal::DONE, 1700000, 100000, Ad::LIVE], [$deal->state, $this->backs($deal), $deal->payout->net_paisa, $deal->ad->refresh()->state]);
        $this->assertMoneyFits();
    }

    public function test_an_admin_decides_and_the_money_waits_for_the_appeal(): void
    {
        $this->openDeals();
        $deal = $this->troubled();
        $this->decides($deal, ['back' => '18001'])->assertSessionHasErrors('back');
        $this->decides($deal, ['back' => '৫,০০০'], 'operations')->assertSessionHasNoErrors();
        $first = auth('admin')->user();
        $deal->refresh();
        $this->assertSame([SafeDeal::TROUBLE, SafeDealTrouble::DECIDED, 0], [$deal->state, $deal->trouble()->state, $this->backs($deal)]);
        $this->assertSame(0, SafeDeals::run()['final']);
        $this->press($this->asker, $deal, 'appeal', ['words' => ''])->assertSessionHasErrors('words');
        $this->good($this->asker, $deal, 'appeal', ['words' => 'মেরামতে আরও বেশি লাগবে।']);
        $this->press($this->person, $deal, 'appeal', ['words' => 'আমিও আপিল করতে চাই।'])->assertSessionHasErrors('deal');
        $this->travel(5)->days();
        $this->assertSame([0, 1], [SafeDeals::run()['final'], SafeDeals::standing()->count()]);

        // Another admin has the last word.
        $this->actingAs($first, 'admin');
        $this->freshAccess();
        $this->whole($this->get(route('admin.safe_deals.show', $deal->number)))->assertSee('প্রথম সিদ্ধান্ত আপনার')->assertSee('মেরামতে আরও বেশি লাগবে');
        $this->post(route('admin.safe_deals.decide', $deal->number), ['back' => '1', 'words' => 'আমিই আবার দিলাম।'])->assertSessionHas('error');
        $this->admin();
        $this->whole($this->get(route('admin.safe_deals.show', $deal->number)))->assertSee('আপিলের শেষ সিদ্ধান্ত');
        $this->post(route('admin.safe_deals.decide', $deal->number), ['back' => '7000', 'words' => 'মেরামতের খরচ ধরা হলো।'])->assertSessionHasNoErrors();
        $deal->refresh();
        $this->assertSame([SafeDeal::DONE, 700000, 1100000], [$deal->state, $this->backs($deal), $deal->payout->net_paisa]);
        $this->assertMoneyFits();
        $this->whole($this->withSession(['locale' => 'en'])->get(route('admin.safe_deals.show', $deal->number)))->assertSee('Last decision');
        $this->post(route('admin.safe_deals.decide', $deal->number), ['back' => '1', 'words' => 'আরেকবার দিলাম।'])->assertSessionHas('error');
    }

    public function test_nobody_decides_about_his_own_deal_and_only_with_the_key(): void
    {
        $this->openDeals();
        $deal = $this->troubled();
        (new PlatformAdmin(['mobile' => $this->person->mobile, 'roles' => ['super'], 'reason' => 'পরীক্ষা']))->forceFill(['user_id' => $this->person->getKey(), 'name' => $this->person->name, 'status' => PlatformAdmin::ACTIVE])->save();
        $this->admin();
        $this->actingAs(User::query()->findOrFail($this->person->getKey()), 'admin');
        $this->freshAccess();
        $this->whole($this->get(route('admin.safe_deals.show', $deal->number)))->assertSee('আপনার নিজের লেনদেন')->assertDontSee('name="back"', false);
        $this->post(route('admin.safe_deals.decide', $deal->number), ['back' => '0', 'words' => 'টাকা আমার পাওনা।'])->assertSessionHas('error');
        $this->assertSame(SafeDealTrouble::OPEN, $deal->refresh()->trouble()->state);

        foreach (['finance', 'support'] as $role) {
            $this->decides($deal, [], $role)->assertForbidden();
            $this->get(route('admin.safe_deals.show', $deal->number))->assertOk();
        }
    }

    public function test_a_seller_without_the_code_and_a_deal_that_an_admin_takes(): void
    {
        $this->openDeals();
        $deal = $this->paid();
        $this->press($this->person, $deal, 'trouble', ['reason' => 'broken', 'words' => 'এটা আমার বলার নয়।'])->assertSessionHasErrors('deal');
        $deal = $this->good($this->person, $deal, 'trouble', ['reason' => 'no_code', 'words' => 'ফ্রিজ দিয়েছি, কোড বলেননি।']);
        $this->press($this->asker, $deal, 'off')->assertSessionHasErrors('deal');
        $this->travel(2)->days();
        $this->assertSame(0, SafeDeals::run()['not_handed']);
        $this->decides($deal, ['back' => '0'])->assertSessionHasNoErrors();
        $this->travel(3)->days();
        $this->assertSame(1, SafeDeals::run()['final']);
        $this->assertSame([SafeDeal::DONE, 0, 1800000], [$deal->refresh()->state, $this->backs($deal), $deal->payout->net_paisa]);

        $other = $this->good($this->person, $this->paid('courier', $this->agreed('courier', $this->asked($this->liveAd(['slug' => 'other-1'], 4)))), 'send', ['courier_name' => 'সুন্দরবন', 'courier_no' => 'SB-9']);
        $this->press($this->person, $other, 'trouble', ['reason' => 'no_word', 'words' => 'পৌঁছে গেছে, উত্তর নেই।'])->assertSessionHasErrors('deal');
        $this->admin('operations');
        $this->post(route('admin.safe_deals.look', $other->number), ['words' => 'অনেক দিন আটকে আছে, দেখছি।'])->assertSessionHasNoErrors();
        $this->assertSame([SafeDeal::TROUBLE, 'admin'], [$other->refresh()->state, $other->trouble()->side]);
        $this->good($this->person, $other, 'answer', ['words' => 'কুরিয়ারের রসিদ আছে।']);
        $this->decides($other, ['back' => '0'])->assertSessionHasNoErrors();
        $this->assertMoneyFits();
    }
}
