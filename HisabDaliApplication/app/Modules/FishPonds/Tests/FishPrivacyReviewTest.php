<?php

namespace App\Modules\FishPonds\Tests;

use App\Models\BusinessModule;
use App\Models\ScheduleOccurrence;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\FishCycles\Tests\FishSetup;
use App\Modules\FishPonds\Models\FishLease;
use App\Modules\FishPonds\Support\Leases;
use App\Modules\Operations\Support\ReminderJob;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ModuleSwitch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M85 Who sees the money of a leased pond on the common pages of plans and in the news, and what is left of an account that is gone. Added by hand (batch 47, review). */
class FishPrivacyReviewTest extends TestCase
{
    use FishSetup, RefreshDatabase;

    /** ৳23,456 due on the 24th; the clock stands at the 22nd. */
    private function lease(): FishLease
    {
        return Leases::create($this->business, ['form_key' => (string) Str::uuid(), 'ponds' => [(string) $this->water('ক', 33)->id], 'party_name' => 'রমজান আলী', 'from_on' => '2026-12-24', 'to_on' => '2027-12-31', 'freq' => 'yearly', 'timing' => 'advance', 'amount_paisa' => 2345600], (string) $this->user->id);
    }

    public function test_the_lease_of_a_pond_is_in_plans_and_news_only_for_who_may_see_leases_of_ponds(): void
    {
        $this->lease();
        $day = ScheduleOccurrence::query()->withoutGlobalScope('business')->sole();
        $this->get(route('panel.tasks.index'))->assertOk()->assertSee('২৩,৪৫৬');
        $this->post(route('panel.tasks.done', $day))->assertNotFound();

        $viewer = $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.fish_leases.index'))->assertForbidden();
        $this->get(route('panel.tasks.index'))->assertOk()->assertDontSee('২৩,৪৫৬');
        $this->get(route('panel.schedules.show', $day->schedule_id))->assertForbidden();

        foreach ([route('panel.schedules.index'), route('panel.home'), route('panel.livestock.show', \App\Modules\Livestock\Models\LivestockUnit::query()->sole()->id), route('panel.fish_ponds.show', \App\Modules\Livestock\Models\LivestockUnit::query()->sole()->id)] as $page) {
            $this->assertStringNotContainsString('২৩,৪৫৬', (string) $this->get($page)->getContent(), $page);
        }

        ReminderJob::run('2026-12-22');
        $told = DB::table('notifications')->pluck('user_id')->map(strval(...))->all();
        $this->assertContains((string) $this->user->id, $told, 'the owner is told');
        $this->assertNotContains((string) $viewer->id, $told);
    }

    public function test_words_of_a_closed_fish_farm_go_with_the_account_of_its_owner(): void
    {
        $lease = $this->lease();
        $lease->forceFill(['note' => 'রমজান ভাইয়ের ফোন বিকেলে'])->save();
        DB::table('businesses')->where('id', $this->business->getKey())->update(['status' => 'closed']);
        $request = AccountDeletion::request($this->user, 'web', null);
        $this->travel(31)->days();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $this->assertNull($lease->refresh()->note);
        $this->assertSame(2345600, $lease->amount_paisa, 'the figures stay in the books');
    }

    /** The owner's word: in a fish farm and a garage only HR opens the role of a worker, on no other road. */
    public function test_no_road_makes_a_worker_without_hr(): void
    {
        foreach (['fish' => ['M85', 'M05', 'M09', 'M41'], 'garage' => ['M84', 'M09', 'M12', 'M41']] as $type => $modules) {
            ['business' => $b] = $this->signInOwner($type);

            foreach ($modules as $module) {
                BusinessModule::query()->updateOrCreate(['business_id' => $b->getKey(), 'module' => $module], ['enabled' => true]);
            }

            ModuleSwitch::flush();
            $this->assertNotContains('worker', Party::offeredRoles($b->fresh()), $type);
            $this->post(route('panel.parties.store'), ['name' => 'কামাল', 'roles' => ['worker'], 'party_type' => 'person']);
            $party = Party::query()->create(['name' => 'জামাল']);
            $this->post(route('panel.parties.role_open', [$party, 'worker']));
            $this->put(route('panel.parties.update', $party), ['name' => 'জামাল', 'roles' => ['worker'], 'party_type' => 'person']);
            $this->assertNotSame(200, $this->get(route('panel.workers.create'))->getStatusCode());
            $this->post(route('panel.workers.store'), ['name' => 'কামাল', 'default_rate' => '500']);
            $this->assertDatabaseCount('labour_workers', 0);
            $this->assertDatabaseMissing('party_roles', ['role_key' => 'worker']);
        }
    }

    public function test_fry_of_another_hatchery_are_refused_in_words(): void
    {
        $theirs = (string) Str::uuid();
        $this->post(route('panel.fish_cycles.store'), ['form_key' => (string) Str::uuid(), 'unit_id' => (string) $this->water()->id, 'starts_on' => '2026-12-20', 'origin' => 'own', 'rows' => [['name' => 'রুই', 'heads' => 100, 'hatch_lot_id' => $theirs]]])
            ->assertRedirect()->assertSessionHas('error');
        $this->assertDatabaseCount('fish_stockings', 0);
    }
}
