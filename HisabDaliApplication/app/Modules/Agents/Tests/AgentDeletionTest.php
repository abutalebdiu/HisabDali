<?php

namespace App\Modules\Agents\Tests;

use App\Models\User;
use App\Modules\AccountSecurity\Models\DeletionRequest;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\AccountSecurity\Support\DeletionBlocked;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\Agents\Models\AgentJob;
use App\Modules\Agents\Support\AgentException;
use App\Modules\Agents\Support\AgentJobs;
use App\Modules\Agents\Support\AgentMoney;
use App\Modules\Agents\Support\Agents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M01.05 with M19.06 and M19.07: an agent with goods or money of sellers cannot delete the account before both are handed over. Added by hand (batch 18). */
class AgentDeletionTest extends TestCase
{
    use AgentTestSetup, RefreshDatabase;

    public function test_goods_first_then_money_then_the_account_can_go(): void
    {
        $agent = $this->agent();
        $user = User::query()->findOrFail($agent->user_id);
        $job = $this->taken($agent);
        // Only promised to fetch: nothing in hand yet.
        $this->assertNull(Agents::mustHandOver($user));
        $job = AgentJobs::fetched($agent, $job, (string) $job->fetch_code, (string) $user->id);
        $this->assertSame(['goods' => 1, 'orders' => 0, 'cash_paisa' => 0], Agents::mustHandOver($user));

        $this->asAgent($agent);
        $this->get(route('account.deletion.show'))->assertOk()->assertSee('পণ্য আছে: ১টা')->assertDontSee(__('account_deletion.submit'));
        Otp::$sent = [];
        $this->post(route('account.deletion.code'))->assertRedirect();
        $form = ['code' => (string) end(Otp::$sent)['code'], 'confirm_text' => 'মুছে ফেলুন'];
        $this->post(route('account.deletion.store'), $form)->assertRedirect(route('account.deletion.show'))->assertSessionHas('error');
        $this->assertSame(0, DeletionRequest::query()->count());

        $job = AgentJobs::deliver($agent, $job, ['code' => null, 'why' => null], $this->picture(), (string) $user->id);
        $this->assertSame(['goods' => 0, 'orders' => 1, 'cash_paisa' => (int) $job->collect_paisa], Agents::mustHandOver($user));
        $this->asAgent($agent);
        $this->get(route('account.deletion.show'))->assertOk()->assertSee('বিক্রেতার টাকা আছে');

        // Told, not confirmed: still in the agent's hand.
        $row = AgentMoney::handOver($agent, $this->business, [(string) $job->id], [], ['way' => 'cash', 'reference' => null, 'paid_on' => now('Asia/Dhaka')->toDateString()], (string) $user->id);
        $this->assertNotNull(AccountDeletion::whyNot($user));
        $this->asSeller();
        AgentMoney::confirm($this->business, $row, $this->cash, (int) $row->said_paisa, null, null, $this->ownerId);
        $this->assertNull(AccountDeletion::whyNot($user));
        $this->assertTrue(AccountDeletion::request($user, 'web', null)->isOpen());
    }

    public function test_an_open_request_takes_no_new_jobs_and_the_last_day_waits_for_the_hand_over(): void
    {
        $agent = $this->agent();
        $user = User::query()->findOrFail($agent->user_id);
        $offered = AgentJobs::offer($this->business, $this->packed(), (string) $agent->id, $this->ownerId);
        $request = AccountDeletion::request($user, 'web', null);
        $this->assertCount(0, AgentJobs::choices($this->business, $this->packed(1))['agents']);

        try {
            AgentJobs::take($agent, $offered);
            $this->fail('A job was taken while the account is going to be deleted.');
        } catch (AgentException $e) {
            $this->assertSame('more_deleting', $e->reason);
        }

        // Goods that came into their hand all the same (an old row): the night does not delete the account.
        AgentJob::query()->withoutGlobalScopes()->whereKey($offered->id)->update(['state' => AgentJob::WITH_AGENT, 'delivery_agent_id' => $agent->id, 'taken_at' => now(), 'left_at' => now()]);
        $this->travel(31)->days();
        $this->assertSame(0, AccountDeletion::runDue());
        $this->assertSame([true, 'active'], [$request->refresh()->isOpen(), $user->refresh()->status]);

        AgentJob::query()->withoutGlobalScopes()->whereKey($offered->id)->update(['state' => AgentJob::WITHDRAWN]);
        $this->assertSame(1, AccountDeletion::runDue());
        $this->assertSame('deleted', $user->refresh()->status);
    }

    public function test_the_service_refuses_it_and_the_page_is_there_in_english(): void
    {
        $agent = $this->agent();
        $this->carried($agent);
        $user = User::query()->findOrFail($agent->user_id);
        $user->forceFill(['locale' => 'en'])->save();
        $this->asAgent($agent);
        $this->withSession(['locale' => 'en'])->get(route('account.deletion.show'))->assertOk()->assertSee('Goods you have: 1')->assertDontSee('account_deletion.');
        $this->expectException(DeletionBlocked::class);
        AccountDeletion::request($user, 'web', null);
    }
}
