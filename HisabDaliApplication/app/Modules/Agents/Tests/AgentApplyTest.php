<?php

namespace App\Modules\Agents\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\Agents\Models\AgentPaper;
use App\Modules\Agents\Models\DeliveryAgent;
use App\Modules\Agents\Support\AgentPapers;
use App\Modules\Agents\Support\Agents;
use App\Modules\Agents\Support\AgentSettings;
use App\Modules\DataExports\Support\ExportSets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M19.05 Applying, private papers, the admin's decision, zones and limits, the switch, settings, and what happens when the account is deleted. Added by hand (batch 17). */
class AgentApplyTest extends TestCase
{
    use AgentTestSetup, RefreshDatabase;

    public function test_a_person_applies_with_bangla_digits_and_private_papers(): void
    {
        $this->visitor();
        $this->get(route('agent.apply'))->assertRedirect(route('login'));
        $user = $this->asBuyer();
        $this->get(route('account.home'))->assertOk()->assertSee('Delivery agent হয়ে আয় করুন');
        $this->get(route('agent.apply'))->assertOk()->assertSee('বিক্রেতার কোড লিখুন')->assertSee('NID নম্বর');
        $this->get(route('agent.home'))->assertRedirect(route('agent.apply'));

        $this->post(route('agent.apply.store'), $this->application(['agree' => null]))->assertSessionHasErrors('agree');
        $this->post(route('agent.apply.store'), $this->application(['birth_date' => now('Asia/Dhaka')->subYears(18)->addDay()->toDateString()]))->assertSessionHasErrors('birth_date');
        $this->post(route('agent.apply.store'), $this->application(['nid' => '১২৩৪৫']))->assertSessionHasErrors('nid');
        $this->post(route('agent.apply.store'), $this->application(['zones' => [['upazila' => '', 'unions' => '']]]))->assertSessionHasErrors('zones.0.upazila');
        $this->post(route('agent.apply.store'), $this->application(['zones' => [['upazila' => 'বাগেরহাট সদর']]]))->assertSessionHasErrors('zones.0.upazila');
        $this->post(route('agent.apply.store'), $this->application(['relative_mobile' => $user->mobile]))->assertSessionHasErrors('relative_mobile');
        $this->post(route('agent.apply.store'), $this->application(['to_time' => '08:00']))->assertSessionHasErrors('to_time');
        $papers = $this->application()['papers'];
        unset($papers['nid_back']);
        $this->post(route('agent.apply.store'), $this->application(['papers' => $papers]))->assertSessionHasErrors('papers.nid_back');
        $this->assertSame(0, DeliveryAgent::query()->count());

        $admin = $this->supportAdmin();
        $this->asBuyer($user);
        $this->post(route('agent.apply.store'), $this->application(['zones' => [['upazila' => 'সাভার', 'unions' => 'আশুলিয়া, বিরুলিয়া'], ['upazila' => 'ধামরাই', 'unions' => '']]]))->assertSessionHasNoErrors()->assertSessionHas('status');
        $agent = DeliveryAgent::query()->sole();
        $this->assertSame(['waiting', 'DA-00001', '1234567890', '7890', '1995-04-10', '+8801811223344', '09:00'], [$agent->state, $agent->number, $agent->nid, $agent->nid_last4, $agent->birth_date, $agent->relative_mobile, $agent->from_time]);
        $this->assertSame([[], ['আশুলিয়া', 'বিরুলিয়া']], $agent->zones()->orderByDesc('upazila')->get()->map(fn ($z) => $z->unions)->sortBy(fn ($u) => count($u))->values()->all());
        $raw = json_encode(DB::table('delivery_agents')->first());
        $this->assertStringNotContainsString('1234567890', $raw);
        $this->assertStringNotContainsString('1995-04-10', $raw);
        $this->assertSame(1, $this->heard((string) $admin->id, 'agent.for_support'));

        // The files are encrypted, and only their owner and an admin who decides open them.
        $paper = AgentPaper::query()->where('kind', 'nid_front')->sole();
        $this->assertStringNotContainsString('JFIF', (string) AgentPapers::disk()->get($paper->file_path));
        $this->get(route('agent.paper', 'nid_front'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('agent.apply'))->assertOk()->assertSee('যাচাই শেষে জানানো হবে')->assertSee('৭৮৯০')->assertDontSee('1234567890')->assertDontSee('১২৩৪৫৬৭৮৯০');
        $this->asBuyer();
        $this->get(route('agent.paper', 'nid_front'))->assertNotFound();

        // Again while it waits: number and pictures may be left out.
        $this->asBuyer($user);
        $this->post(route('agent.apply.store'), $this->application(['nid' => '', 'papers' => [], 'transport' => 'bicycle']))->assertSessionHasNoErrors();
        $this->assertSame(['1234567890', 'bicycle', 1, 3], [$agent->refresh()->nid, $agent->transport, DeliveryAgent::query()->count(), AgentPaper::query()->count()]);
    }

    public function test_the_admin_approves_refuses_pauses_and_stops(): void
    {
        $user = $this->asBuyer();
        $this->post(route('agent.apply.store'), $this->application())->assertSessionHasNoErrors();
        $agent = DeliveryAgent::query()->sole();
        $home = ['district' => 'dhaka', 'zones' => [['upazila' => 'সাভার', 'unions' => ''], ['upazila' => 'ধামরাই', 'unions' => 'কুল্লা']]];

        $this->signInAdmin(['support']);
        $this->get(route('admin.delivery_agents.index'))->assertOk()->assertSee('DA-00001')->assertDontSee($user->localMobile());
        $this->get(route('admin.delivery_agents.show', $agent))->assertOk()->assertSee('••••৭৮৯০')->assertDontSee('1234567890')->assertDontSee('১০-০৪-১৯৯৫')->assertDontSee('Agent হিসেবে নিন');
        $this->get(route('admin.delivery_agents.paper', [$agent, 'photo']))->assertForbidden();
        $this->post(route('admin.delivery_agents.approve', $agent), $home)->assertForbidden();

        $admin = $this->signInAdmin(['operations']);
        $this->get(route('admin.delivery_agents.show', $agent))->assertOk()->assertSee('১০-০৪-১৯৯৫')->assertDontSee('1234567890');
        $this->get(route('admin.delivery_agents.paper', [$agent, 'nid_back']))->assertOk();
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('event', 'admin.delivery_agent.paper_viewed')->count());
        // The whole number: a reason and the authenticator's code, for one view, written down.
        $this->post(route('admin.delivery_agents.reveal', $agent), ['reveal_reason' => 'ছবির সাথে মেলাতে', 'code' => '000000'])->assertSessionHasErrors('code');
        config(['hisabdali.sellers.reveal_needs_code' => false]);
        $this->post(route('admin.delivery_agents.reveal', $agent), ['reveal_reason' => 'ছবির সাথে মেলাতে'])->assertOk()->assertSee('১২৩৪৫৬৭৮৯০');
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('event', 'admin.delivery_agent.revealed')->count());
        $this->post(route('admin.delivery_agents.decide', $agent), ['decision' => 'refuse'])->assertSessionHasErrors('reason');
        $this->post(route('admin.delivery_agents.decide', $agent), ['decision' => 'refuse', 'reason' => 'ছবি পরিষ্কার না'])->assertSessionHas('success');
        $this->asBuyer($user);
        $this->get(route('agent.apply'))->assertOk()->assertSee('ছবি পরিষ্কার না');
        $this->get(route('agent.money'))->assertNotFound();
        $this->post(route('agent.apply.store'), $this->application())->assertSessionHasNoErrors();
        $this->assertSame('waiting', $agent->refresh()->state);

        $this->actingAs($admin, 'admin');
        $this->post(route('admin.delivery_agents.approve', $agent), $home + ['cash_limit' => '৩,০০০', 'jobs_limit' => '২'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $agent->refresh()->load('zones');
        $this->assertSame(['active', 300000, 2, 'সাভার, ধামরাই (কুল্লা)'], [$agent->state, $agent->cash_limit_paisa, $agent->jobs_limit, $agent->zones->sortBy(fn ($z) => count($z->unions))->map(fn ($z) => $z->label())->join(', ')]);
        $this->assertSame(2, $this->heard((string) $user->id, 'agent.for_agent'));

        $this->asBuyer($user);
        $this->get(route('agent.apply'))->assertRedirect(route('agent.home'));
        $this->get(route('agent.home'))->assertOk()->assertSee('এখন নতুন কাজ নেই');
        $this->post(route('agent.rest'), ['resting' => '1'])->assertRedirect(route('agent.home'));
        $this->assertTrue($agent->refresh()->resting);
        $this->put(route('agent.me.save'), ['relative_name' => 'করিম', 'relative_mobile' => '01911223344', 'transport' => 'van', 'days' => ['fri'], 'from_time' => '10:00', 'to_time' => '20:00'])->assertSessionHasNoErrors();
        $this->assertSame(['van', ['fri'], '+8801911223344'], [$agent->refresh()->transport, $agent->days, $agent->relative_mobile]);

        $this->actingAs($admin, 'admin');
        $this->post(route('admin.delivery_agents.decide', $agent), ['decision' => 'pause', 'reason' => 'অভিযোগ এসেছে'])->assertSessionHas('success');
        $this->post(route('admin.delivery_agents.decide', $agent), ['decision' => 'refuse', 'reason' => 'এখন আর নয়'])->assertSessionHas('error');
        $this->post(route('admin.delivery_agents.decide', $agent), ['decision' => 'resume'])->assertSessionHas('success');
        $this->post(route('admin.delivery_agents.decide', $agent), ['decision' => 'stop', 'reason' => 'টাকা দেননি'])->assertSessionHas('success');
        $this->assertSame(['stopped', ['applied', 'refuse', 'applied', 'approved', 'changed', 'pause', 'resume', 'stop']], [$agent->refresh()->state, $agent->steps()->get()->reverse()->pluck('action')->values()->all()]);
        $this->get(route('admin.delivery_agents.show', $agent))->assertOk()->assertSee('টাকা দেননি');
    }

    public function test_one_nid_works_once_and_the_service_can_be_off(): void
    {
        $first = $this->agent();
        $user = $this->asBuyer();
        $this->post(route('agent.apply.store'), $this->application(['nid' => $first->nid]))->assertSessionHasNoErrors();
        $second = DeliveryAgent::query()->where('user_id', $user->id)->sole();
        $this->signInAdmin();
        $this->get(route('admin.delivery_agents.show', $second))->assertOk()->assertSee($first->number);
        $this->post(route('admin.delivery_agents.approve', $second), ['district' => 'dhaka', 'zones' => [['upazila' => 'সাভার']], 'cash_limit' => '1000', 'jobs_limit' => '1'])->assertSessionHas('error');
        $this->assertSame('waiting', $second->refresh()->state);

        AgentSettings::fake(['enabled' => 0]);
        $this->asBuyer($user);
        $this->get(route('agent.apply'))->assertNotFound();
        $this->post(route('agent.apply.store'), $this->application())->assertNotFound();
        $this->get(route('account.home'))->assertOk()->assertDontSee('Delivery agent হয়ে আয় করুন')->assertDontSee(route('agent.apply'));
        $this->asAgent($first);
        $this->get(route('agent.home'))->assertNotFound();
        $this->assertFalse((bool) AgentSettings::defaults()['enabled']);
    }

    public function test_the_admin_changes_settings_and_the_rules_get_a_new_version(): void
    {
        AgentSettings::fake(null);
        $this->signInAdmin(['operations']);
        $form = collect(AgentSettings::defaults())->map(fn ($v) => (string) $v)->all() + ['rules_bn' => "নিয়ম এক\nনিয়ম দুই", 'rules_en' => "Rule one\nRule two"];
        $this->get(route('admin.delivery_agents.settings'))->assertOk()->assertSee('শুধু সুপার অ্যাডমিন');
        $this->put(route('admin.delivery_agents.settings.save'), $form)->assertForbidden();
        $this->signInAdmin();
        $this->put(route('admin.delivery_agents.settings.save'), array_replace($form, ['fee_upazila' => '৮০']))->assertSessionHasErrors('fee_district');
        $before = AgentSettings::rulesVersion();
        $this->put(route('admin.delivery_agents.settings.save'), array_replace($form, ['enabled' => '1', 'fee_union' => '২৫']))->assertSessionHasNoErrors()->assertSessionHas('success');
        AgentSettings::fake(null);
        $this->assertSame([true, 25, "নিয়ম এক\nনিয়ম দুই"], [AgentSettings::on(), AgentSettings::get('fee_union'), AgentSettings::rules('bn')]);
        $this->assertNotSame($before, AgentSettings::rulesVersion());
    }

    public function test_a_deleted_account_takes_the_person_away_and_the_copy_has_no_secrets(): void
    {
        $agent = $this->agent();
        $user = User::query()->findOrFail($agent->user_id);
        $set = collect(ExportSets::personal($user))->firstWhere('key', 'delivery_agent');
        $this->assertNotContains('nid_enc', $set['columns']);
        $this->assertSame(1, $set['query']->count());
        $paths = AgentPaper::query()->pluck('file_path')->all();
        $request = AccountDeletion::request($user, 'web', null);
        $this->travel(31)->days();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $agent->refresh();
        $this->assertSame(['stopped', null, null, null, 0, 0], [$agent->state, $agent->nid, $agent->birth_date, $agent->relative_mobile, $agent->zones()->count(), $agent->papers()->count()]);
        $this->assertStringNotContainsString('সোহেল', $agent->name);
        AgentPapers::disk()->assertMissing($paths);
    }

    public function test_pages_in_english_have_every_word(): void
    {
        $user = $this->asBuyer(User::factory()->create(['locale' => 'en', 'district' => null, 'upazila' => null]));
        app()->setLocale('en');
        $this->withSession(['locale' => 'en']);
        $see = fn (string $url) => tap($this->get($url)->assertOk(), fn ($r) => $this->assertDoesNotMatchRegularExpression('/\b(agents|agent_jobs|agent_money)\.[a-z_]+/', strip_tags((string) preg_replace('/<script.*?<\/script>/s', '', $r->getContent()))));
        $see(route('agent.apply'))->assertSee('Rules for agents');
        $this->post(route('agent.apply.store'), $this->application())->assertSessionHasNoErrors();
        $agent = Agents::of($user);
        $see(route('agent.apply'));
        Agents::approve($agent, [['district' => 'dhaka', 'upazila' => 'সাভার', 'unions' => []]], 500000, 5, (string) $user->id);
        foreach (['agent.home', 'agent.me', 'agent.money', 'agent.income'] as $route) {
            $see(route($route));
        }
        $this->signInAdmin();
        $this->withSession(['locale' => 'en']);
        foreach ([route('admin.delivery_agents.index'), route('admin.delivery_agents.show', $agent), route('admin.delivery_agents.settings')] as $url) {
            $see($url);
        }
    }

    private function supportAdmin(): User
    {
        return $this->signInAdmin(['operations']);
    }
}
