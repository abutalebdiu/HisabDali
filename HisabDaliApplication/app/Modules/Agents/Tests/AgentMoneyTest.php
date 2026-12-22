<?php

namespace App\Modules\Agents\Tests;

use App\Models\User;
use App\Models\Voucher;
use App\Modules\Agents\Models\AgentJob;
use App\Modules\Agents\Models\AgentSettlement;
use App\Modules\Agents\Support\AgentFigures;
use App\Modules\Agents\Support\AgentJobs;
use App\Modules\Agents\Support\AgentMoney;
use App\Modules\Agents\Support\Agents;
use App\Modules\CodRemits\Models\CodRemit;
use App\Modules\CodRemits\Support\CodRemits;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Settings\ShopRules;
use App\Modules\ShopOrders\Models\ShopOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M19.07 Cash from the agent to the seller, whole, short, refused and taken back; fees taken off or paid apart; limits; income; who may see it. The figures are worked out by hand. Added by hand (batch 17). */
class AgentMoneyTest extends TestCase
{
    use AgentTestSetup, RefreshDatabase;

    /** @param array<string, mixed> $over */
    private function give(array $over): array
    {
        return $over + ['way' => 'cash', 'paid_on' => now('Asia/Dhaka')->toDateString()];
    }

    public function test_the_whole_sum_with_the_fee_taken_off(): void
    {
        $agent = $this->agent();
        [$a, $b] = [$this->brought($agent, 5), $this->brought($agent, 1)];
        $before = $this->books($this->cash);
        $this->asAgent($agent);
        $this->get(route('agent.money'))->assertOk()->assertSee('৳৭৬০')->assertSee('৳১২০');
        $form = $this->give(['jobs' => [(string) $a->id, (string) $b->id], 'fees' => [(string) $a->id, (string) $b->id]]);
        $this->get(route('agent.money.create', $this->business->id))->assertOk()->assertSee('পুরো টাকাটা দিন');
        $this->post(route('agent.money.store', $this->business->id), $form)->assertSessionHasErrors('fees');

        $this->asSeller();
        $this->put(route('panel.agent_money.set_off'), ['set_off' => '1'])->assertSessionHas('success');
        $this->asAgent($agent);
        $this->get(route('agent.money.create', $this->business->id))->assertOk()->assertSee('ফি কেটে রাখলেন');
        $this->post(route('agent.money.store', $this->business->id), ['way' => 'bkash'] + $form)->assertSessionHasErrors('reference');
        $this->post(route('agent.money.store', $this->business->id), $form)->assertSessionHasNoErrors()->assertSessionHas('status');
        $row = $this->settlement();
        $this->assertSame(['cash', 'waiting', 76000, 12000, 64000, 'agent'], [$row->kind, $row->state, $row->cash_paisa, $row->fee_paisa, $row->said_paisa, $row->made_side]);
        // Told already: not again, and still in the agent's hand until it is confirmed.
        $this->get(route('agent.money.create', $this->business->id))->assertRedirect(route('agent.money'));
        $this->post(route('agent.money.store', $this->business->id), $form)->assertSessionHasErrors('jobs');
        $this->assertSame([76000, 'waiting'], [(int) AgentMoney::held($agent)->sum('left'), $a->refresh()->fee_state]);
        $this->assertSame($before, $this->books($this->cash));

        $this->asSeller();
        $this->get(route('panel.agent_money.index'))->assertOk()->assertSee($row->number)->assertSee('৳৬৪০');
        $this->get(route('panel.agent_money.show', $row))->assertOk()->assertSee('টাকা পেয়েছেন?');
        $url = route('panel.agent_money.confirm', $row);
        $this->post($url, ['account_id' => $this->cash, 'came' => '৬৪০'])->assertSessionHasErrors('fee_category_id');
        $this->post($url, ['account_id' => $this->cash, 'came' => '700', 'fee_category_id' => $this->heading()])->assertSessionHasErrors('came');
        $this->post($url, ['account_id' => $this->cash, 'came' => '৬৪০', 'fee_category_id' => $this->heading()])->assertSessionHasNoErrors()->assertSessionHas('success');
        $row->refresh();
        $this->assertSame(['confirmed', 64000, 'paid', 'paid', 0], [$row->state, $row->came_paisa, $a->refresh()->fee_state, $b->refresh()->fee_state, AgentMoney::held($agent)->count()]);
        // ৳760 in, ৳120 fee out of the same account, as an expense.
        $this->assertSame([64000, 12000], [$this->books($this->cash) - $before, $this->books($this->heading())]);
        $this->assertTrue($a->order->refresh()->isPaid() && $b->order->refresh()->isPaid());
        $this->assertSame(['agent', CodRemit::CONFIRMED], [$row->remit->carrier_kind, $row->remit->state]);
        $this->post($url, ['account_id' => $this->cash, 'came' => '640', 'fee_category_id' => $this->heading()])->assertSessionHasErrors('agent');
        $this->get(route('panel.agent_money.show', $row))->assertOk()->assertSee($row->remit->number);

        // A mistake: taken out of the books at the remit; money and fees are open again.
        CodRemits::takeBack($this->business, $row->remit, 'ভুল অ্যাকাউন্ট', $this->ownerId);
        $this->assertSame(['taken_back', 'due', 76000, $before], [$row->refresh()->state, $a->refresh()->fee_state, (int) AgentMoney::held($agent)->sum('left'), $this->books($this->cash)]);
    }

    public function test_less_than_said_pays_the_oldest_and_hisabdali_sees_it(): void
    {
        $agent = $this->agent();
        $old = $this->brought($agent, 2);
        $this->travel(1)->hours();
        $new = $this->brought($agent, 5);
        $admin = $this->signInAdmin(['operations']);
        // ৳270 and ৳600; ৳500 came.
        $row = AgentMoney::handOver($agent, $this->business, [(string) $new->id, (string) $old->id], [], ['way' => 'nagad', 'reference' => 'NG77', 'paid_on' => now('Asia/Dhaka')->toDateString()], (string) $agent->user_id);
        $this->asSeller();
        $url = route('panel.agent_money.confirm', $row);
        $this->post($url, ['account_id' => $this->cash, 'came' => '500'])->assertSessionHasErrors('reason');
        $this->post($url, ['account_id' => $this->cash, 'came' => '500', 'reason' => 'বাকিটা কাল দেবেন'])->assertSessionHasNoErrors();
        $this->assertSame([true, false, 37000], [$old->order->refresh()->isPaid(), $new->order->refresh()->isPaid(), SellerOrders::leftToPay($this->business, $new->order)]);
        $this->assertSame([37000, 37000], [$row->refresh()->shortPaisa(), (int) AgentMoney::held($agent)->sum('left')]);
        $this->assertSame(1, $this->heard((string) $admin->id, 'agent.for_support'));
        $this->signInAdmin(['operations']);
        $this->get(route('admin.delivery_agents.show', $agent))->assertOk()->assertSee('৳৩৭০')->assertSee('বাকিটা কাল দেবেন');
        $this->get(route('admin.cod_remits.index', ['status' => 'short']))->assertOk()->assertSee('সোহেল রানা (DA-00001)');

        // The rest later, written by the seller alone.
        $this->asSeller();
        $this->get(route('panel.agent_money.receive', $agent))->assertOk()->assertSee('৳৩৭০');
        $this->post(route('panel.agent_money.receive.store', $agent), $this->give(['jobs' => [(string) $new->id], 'account_id' => $this->cash, 'came' => '৩৭০']))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([true, 0], [$new->order->refresh()->isPaid(), AgentMoney::held($agent)->count()]);
    }

    public function test_the_seller_says_nothing_came_and_the_agent_takes_back(): void
    {
        $agent = $this->agent();
        $job = $this->brought($agent, 1);
        $give = fn () => AgentMoney::handOver($agent, $this->business, [(string) $job->id], [], ['way' => 'cash', 'reference' => null, 'paid_on' => now('Asia/Dhaka')->toDateString()], (string) $agent->user_id);
        $row = $give();
        $this->asSeller();
        $this->post(route('panel.agent_money.withdraw', $row))->assertSessionHasErrors('agent');
        $this->post(route('panel.agent_money.refuse', $row))->assertSessionHasErrors('reason');
        $this->post(route('panel.agent_money.refuse', $row), ['reason' => 'তিনি আসেননি'])->assertSessionHas('success');
        $this->assertSame(['refused', false], [$row->refresh()->state, AgentMoney::held($agent)->sole()->waiting]);
        $row = $give();
        $this->asAgent($agent);
        $this->get(route('agent.money'))->assertOk()->assertSee('তিনি আসেননি');
        $this->post(route('agent.money.withdraw', $row))->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $row->refresh()->state);

        // Paid on the order's own page meanwhile: the paper is out of date.
        $row = $give();
        SellerOrders::paid($this->business, $job->order, $this->cash, $this->ownerId);
        $this->asSeller();
        $this->post(route('panel.agent_money.confirm', $row), ['account_id' => $this->cash, 'came' => '160'])->assertSessionHasErrors('agent');
        $this->assertSame(['waiting', 0], [$row->refresh()->state, CodRemit::query()->withoutGlobalScopes()->count()]);
    }

    public function test_fees_paid_apart_and_confirmed_by_the_agent(): void
    {
        $agent = $this->agent();
        $job = $this->brought($agent, 5);
        $this->asSeller();
        $this->get(route('panel.agent_money.fees', $agent))->assertOk()->assertSee('৳৬০');
        $pay = fn () => $this->post(route('panel.agent_money.fees.store', $agent), $this->give(['way' => 'bkash', 'reference' => 'BK9', 'fees' => [(string) $job->id], 'account_id' => $this->cash, 'fee_category_id' => $this->heading()]));
        $before = $this->books($this->cash);
        $pay()->assertSessionHasNoErrors()->assertSessionHas('success');
        $row = $this->settlement();
        $this->assertSame(['fee', 'waiting', 6000, -6000, 'waiting'], [$row->kind, $row->state, $row->said_paisa, $this->books($this->cash) - $before, $job->refresh()->fee_state]);
        $pay()->assertSessionHasErrors('fees');

        // It never came: out of the books, due again.
        $this->asAgent($agent);
        $this->get(route('agent.money'))->assertOk()->assertSee('ফি পেয়েছি');
        $this->post(route('agent.money.answer', $row), ['got' => 'no'])->assertSessionHasErrors('reason');
        $this->post(route('agent.money.answer', $row), ['got' => 'no', 'reason' => 'কিছু আসেনি'])->assertSessionHasNoErrors();
        $this->assertSame(['refused', 'due', $before], [$row->refresh()->state, $job->refresh()->fee_state, $this->books($this->cash)]);
        $this->asSeller();
        $pay()->assertSessionHasNoErrors();
        $this->asAgent($agent);
        $this->post(route('agent.money.answer', $this->settlement()), ['got' => 'yes'])->assertSessionHasNoErrors();
        $this->assertSame(['paid', -6000], [$job->refresh()->fee_state, $this->books($this->cash) - $before]);
        $this->assertSame([60000, 0], [(int) AgentMoney::held($agent)->sum('left'), AgentMoney::dueFees($agent)->count()]);

        // Another agent can answer nothing of it.
        $this->asAgent($this->agent('অন্য জন'));
        $this->post(route('agent.money.answer', $row), ['got' => 'yes'])->assertNotFound();
    }

    public function test_the_seller_takes_a_wrong_fee_back_before_the_agent_answers(): void
    {
        $agent = $this->agent();
        $job = $this->brought($agent, 1);
        $this->asSeller();
        $before = $this->books($this->cash);
        $row = AgentMoney::payFees($this->business, $agent, [(string) $job->id], ['way' => 'cash', 'reference' => null, 'paid_on' => now('Asia/Dhaka')->toDateString()], $this->cash, $this->heading(), $this->ownerId);
        $this->get(route('panel.agent_money.show', $row))->assertOk()->assertSee('ভুল হয়েছে, তুলে নিন');
        $this->post(route('panel.agent_money.withdraw', $row))->assertSessionHas('success');
        $this->assertSame(['withdrawn', 'due', $before], [$row->refresh()->state, $job->refresh()->fee_state, $this->books($this->cash)]);
        $this->assertTrue(Voucher::withoutGlobalScopes()->findOrFail($row->voucher_id)->isReversed());
    }

    public function test_an_order_paid_online_has_a_fee_set_off_against_other_cash(): void
    {
        $agent = $this->agent();
        $cash = $this->brought($agent, 5);
        // As one paid online leaves it (AgentOnlineOrderTest): no cash for the agent, but a fee.
        $online = $this->brought($agent, 1);
        SellerOrders::paid($this->business, $online->order, $this->cash, $this->ownerId);
        $before = $this->books($this->cash);
        AgentMoney::saveSetOff($this->business, true);
        $row = AgentMoney::handOver($agent, $this->business->refresh(), [(string) $cash->id], [(string) $online->id], ['way' => 'cash', 'reference' => null, 'paid_on' => now('Asia/Dhaka')->toDateString()], (string) $agent->user_id);
        $this->assertSame([60000, 6000, 54000], [$row->cash_paisa, $row->fee_paisa, $row->said_paisa]);
        $this->asSeller();
        AgentMoney::confirm($this->business, $row, $this->cash, 54000, $this->heading(), null, $this->ownerId);
        $this->assertSame([54000, 'paid', 'due', 6000], [$this->books($this->cash) - $before, $online->refresh()->fee_state, $cash->refresh()->fee_state, (int) $row->refresh()->remit->other_charge_paisa]);
    }

    public function test_too_much_or_too_old_cash_brings_no_new_work(): void
    {
        $agent = $this->agent('সোহেল রানা', ['cash' => 1000]);
        $this->brought($agent, 5);
        $this->assertNull(AgentMoney::whyNotMore($agent, 40000));
        $this->assertSame('cash', AgentMoney::whyNotMore($agent, 40001));
        $order = $this->packed(5);
        $this->assertCount(0, AgentJobs::choices($this->business, $order)['agents']);
        $small = $this->packed(1);
        $job = AgentJobs::offer($this->business, $small, null, $this->ownerId);
        // Late since: three days are over.
        $this->travel(2)->hours();
        $this->assertNull(AgentMoney::whyNotMore($agent, 0));
        $this->travel(3)->days();
        $this->assertSame('late', AgentMoney::whyNotMore($agent, 0));
        $job->forceFill(['offer_until' => now()->addHour()])->save();
        $this->asAgent($agent);
        $this->get(route('agent.home'))->assertOk()->assertSee('আগে টাকা জমা দিন');
        $this->post(route('agent.jobs.take', $job))->assertSessionHasErrors('agent');
        // Written as given: not the agent's fault any more, though still counted.
        $held = AgentMoney::held($agent)->sole();
        $row = AgentMoney::handOver($agent, $this->business, [$held->job_id], [], ['way' => 'cash', 'reference' => null, 'paid_on' => now('Asia/Dhaka')->toDateString()], (string) $agent->user_id);
        $this->assertNull(AgentMoney::whyNotMore($agent, 0));
        $this->assertSame(0, AgentMoney::remind());
        $this->travel(3)->days();
        $this->assertSame([1, 0], [AgentMoney::remind(), AgentMoney::remind()]);
        $this->assertNotNull($row->refresh()->reminded_at);
    }

    public function test_income_by_day_and_month_and_the_file(): void
    {
        $this->travelTo(now('Asia/Dhaka')->startOfMonth()->addDays(9)->setTime(10, 0)->utc());
        $agent = $this->agent();
        $a = $this->brought($agent, 5);
        $this->travel(1)->days();
        $b = $this->brought($agent, 8);
        foreach ([$a, $b] as $job) {
            SellerOrders::paid($this->business, $job->order, $this->cash, $this->ownerId);
        }
        $this->travel(1)->months();
        $this->brought($agent, 1);
        $a->forceFill(['fee_state' => 'paid'])->save();
        $first = $a->over_at->copy()->timezone('Asia/Dhaka')->format('Y-m');
        $this->assertSame([[1, 6000, 0], [2, 13500, 6000]], AgentFigures::income($agent)->map(fn ($r) => [$r->jobs, $r->earned, $r->paid])->all());
        $this->assertSame([7500, 6000], AgentFigures::income($agent, $first)->pluck('earned')->all());
        $this->asAgent($agent);
        $this->get(route('agent.income', ['month' => $first]))->assertOk()->assertSee('৳১৩৫')->assertSee('৳৭৫');
        $csv = $this->get(route('agent.income.csv', ['month' => $first]))->assertOk()->streamedContent();
        $this->assertStringContainsString($a->order->number, $csv);
        $this->assertStringNotContainsString('করিম', $csv);
        $this->assertCount(3, array_filter(explode("\n", $csv)));
    }

    public function test_the_overview_for_the_admins_desk(): void
    {
        $agent = $this->agent();
        $this->brought($agent, 5);
        $this->carried($agent, $this->packed(1));
        Agents::decide($this->agent('থামা', ['zones' => ['সাভার' => []]]), 'pause', 'কারণ আছে', $this->ownerId);
        AgentJobs::offer($this->business, $this->packed(1), null, $this->ownerId);
        $all = AgentFigures::overview([]);
        $this->assertSame(['waiting' => 0, 'active' => 1, 'paused' => 1, 'stopped' => 0], $all['agents']);
        $this->assertSame(['offered' => 1, 'taken' => 0, 'with_agent' => 1, 'delivered' => 1, 'not_given' => 0, 'returned' => 0, 'late' => 0], $all['jobs']);
        $this->assertSame(['held_paisa' => 60000, 'over_limit' => 0, 'late' => 0], $all['cash']);
        $this->assertSame(['id', 'name', 'mobile', 'area', 'state', 'open_jobs', 'delivered', 'returned', 'held_paisa', 'limit_paisa', 'late', 'url'], array_keys($all['rows'][0]));
        $this->assertSame([1, 1, 60000, false], [$all['rows'][0]['open_jobs'], $all['rows'][0]['delivered'], $all['rows'][0]['held_paisa'], $all['rows'][0]['late']]);
        $this->assertStringContainsString('•', $all['rows'][0]['mobile']);
        $this->travel(4)->days();
        $this->assertSame([1, true], [AgentFigures::overview()['cash']['late'], AgentFigures::overview(['late' => true])['rows'][0]['late']]);
        $this->assertCount(1, AgentFigures::overview(['late' => true])['rows']);
        $this->assertCount(1, AgentFigures::overview(['state' => 'paused'])['rows']);
        $this->assertCount(2, AgentFigures::overview(['district' => 'dhaka', 'upazila' => 'সাভার'])['rows']);
        $this->assertCount(1, AgentFigures::overview(['q' => 'DA-০০০০১'])['rows']);
    }

    public function test_who_may_see_and_do_what(): void
    {
        $agent = $this->agent();
        $job = $this->brought($agent, 1);
        $row = AgentMoney::handOver($agent, $this->business, [(string) $job->id], [], ['way' => 'cash', 'reference' => null, 'paid_on' => now('Asia/Dhaka')->toDateString()], (string) $agent->user_id);
        $this->signInStaff($this->business, 'data_entry');
        $this->post(route('panel.agent_money.confirm', $row), ['account_id' => $this->cash, 'came' => '160'])->assertForbidden();
        $this->put(route('panel.agent_money.set_off'), ['set_off' => '1'])->assertForbidden();
        $stranger = $this->seller();
        $this->backAs($stranger);
        $this->get(route('panel.agent_money.show', $row))->assertNotFound();
        $this->get(route('panel.agent_money.index'))->assertOk()->assertDontSee($row->number);
        $this->post(route('panel.agent_money.confirm', $row), [])->assertSessionHasErrors();
        $this->assertSame('waiting', $row->refresh()->state);
        $this->visitor();
        $this->get(route('agent.money'))->assertRedirect(route('login'));
        $this->asBuyer(User::factory()->create());
        $this->get(route('agent.money'))->assertNotFound();

        // A courier's page sends an agent's money to its own.
        $this->asSeller();
        $this->get(route('panel.cod_remits.create', ['kind' => 'agent', 'name' => $agent->carrierName()]))->assertRedirect(route('panel.agent_money.index'));
        $this->post(route('panel.cod_remits.store'), ['carrier_kind' => 'agent', 'holder_name' => $agent->carrierName(), 'remitted_on' => now('Asia/Dhaka')->toDateString(), 'account_id' => $this->cash])->assertSessionHasErrors('carrier_kind');
    }

    public function test_every_page_in_english(): void
    {
        ShopRules::fake(['door_code' => true]);
        $agent = $this->agent('Sohel Rana');
        $job = $this->brought2($agent);
        $offer = AgentJobs::offer($this->business, $this->packed(1), (string) $agent->id, $this->ownerId);
        $taken = $this->taken($agent, $this->packed(1));
        $with = $this->carried($agent, $this->packed(1));
        $row = AgentMoney::handOver($agent, $this->business, [(string) $job->id], [], ['way' => 'cash', 'reference' => null, 'paid_on' => now('Asia/Dhaka')->toDateString()], (string) $agent->user_id);
        $second = $this->brought2($agent);
        $see = function (string $url) {
            $text = strip_tags((string) preg_replace('/<script.*?<\/script>/s', '', $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent()));
            $this->assertDoesNotMatchRegularExpression('/\b(agents|agent_jobs|agent_money|delivery|cod_remit)\.[a-z_]+/', $text, $url);
        };
        $this->asAgent($agent);
        foreach ([route('agent.home'), route('agent.money'), route('agent.money.create', $this->business->id), route('agent.income'), route('agent.me'), ...array_map(fn (AgentJob $j) => route('agent.jobs.show', $j), [$offer, $taken, $with, $job])] as $url) {
            $see($url);
        }
        $this->asSeller();
        foreach ([route('panel.agent_money.index'), route('panel.agent_money.show', $row), route('panel.agent_money.receive', $agent), route('panel.agent_money.fees', $agent), ...array_map(fn (AgentJob $j) => route('panel.seller_orders.show', $j->seller_order_id), [$offer, $taken, $with, $second])] as $url) {
            $see($url);
        }
        $this->signInAdmin();
        $see(route('admin.delivery_agents.index', ['status' => 'active']));
        $see(route('admin.delivery_agents.show', $agent));
        $this->assertSame([[], []], [ShopOrder::query()->pluck('id')->all(), AgentSettlement::query()->pluck('id')->all()]);
    }

    /** Delivered without a code while codes are on. */
    private function brought2($agent): AgentJob
    {
        return AgentJobs::deliver($agent, $this->carried($agent, $this->packed(1)), ['code' => null, 'why' => 'ফোন বন্ধ'], $this->picture(), (string) $agent->user_id);
    }
}
