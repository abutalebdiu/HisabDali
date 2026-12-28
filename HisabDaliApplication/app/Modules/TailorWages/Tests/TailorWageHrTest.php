<?php

namespace App\Modules\TailorWages\Tests;

use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyRole;
use App\Modules\TailorWages\Models\TailorWageLine;
use App\Modules\TailorWages\Models\TailorWageRun;
use App\Modules\TailorWages\Support\Pays;
use App\Modules\TailorWages\Support\Reckon;
use App\Modules\TailorWages\Support\WageBook;
use App\Modules\TailorWages\Support\WagePeople;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M62.04 The role of a worker comes only with HR in a clothing shop (the owner, 29 Dec 2026): what a shop without HR can and cannot do. Added by hand (batch 39). */
class TailorWageHrTest extends TestCase
{
    use RefreshDatabase;
    use WageSetup;

    public function test_the_role_is_offered_only_with_hr(): void
    {
        $this->assertContains('worker', Party::offeredRoles($this->shop));
        $this->hr(false);
        $this->assertContains('M62', $this->shop->enabledModules());
        $this->assertNotContains('worker', Party::offeredRoles($this->shop));
        $this->get('/panel/parties/create')->assertOk()->assertDontSee('value="worker"', false);
        // The party form does not take it from outside either.
        $this->post('/panel/parties', ['name' => 'নতুন দর্জি', 'roles' => ['worker']])->assertSessionHasErrors();
        $this->assertFalse(Party::query()->where('name', 'নতুন দর্জি')->exists());

        // Nor is a closed role of a worker opened again while HR is off.
        PartyRole::query()->where('party_id', $this->rahim->getKey())->update(['archived_at' => now()]);
        $this->post(route('panel.parties.role_open', [$this->rahim, 'worker']))->assertSessionHas('error');
        $this->assertSame([], $this->rahim->fresh()->roleKeys());
        $this->hr(true);
        $this->post(route('panel.parties.role_open', [$this->rahim, 'worker']))->assertSessionHas('success');
        $this->assertSame(['worker'], $this->rahim->fresh()->roleKeys());
    }

    public function test_without_hr_nothing_new_and_nothing_lost(): void
    {
        $this->sewn($this->karim);
        $run = $this->reckon([$this->karim])->first();
        $this->sewn($this->karim);
        $runs = TailorWageRun::query()->orderBy('id')->get()->toArray();
        $lines = TailorWageLine::query()->orderBy('id')->get()->toArray();
        $roles = PartyRole::query()->orderBy('id')->get()->toArray();
        $id = (string) $this->karim->getKey();
        $owed = WageBook::owedTo((string) $this->shop->getKey(), $id);
        $this->assertGreaterThan(0, $owed);
        $this->hr(false);

        // Nothing written changed.
        $this->assertSame($runs, TailorWageRun::query()->orderBy('id')->get()->toArray());
        $this->assertSame($lines, TailorWageLine::query()->orderBy('id')->get()->toArray());
        $this->assertSame($roles, PartyRole::query()->orderBy('id')->get()->toArray());
        $this->assertSame($owed, WageBook::owedTo((string) $this->shop->getKey(), $id));

        // Nobody new, no new reckoning, no advance.
        $this->refuses('hr_off', fn () => WagePeople::add($this->shop, ['name' => 'সেলিম দর্জি']));
        $this->refuses('hr_off', fn () => $this->reckon([$this->karim]));
        $this->refuses('hr_off', fn () => $this->pay($this->rahim, 100, true));
        $this->post('/panel/tailor_wages/people', ['name' => 'সেলিম দর্জি'])->assertSessionHasErrors('form');
        $this->assertFalse(Party::query()->where('name', 'সেলিম দর্জি')->exists());
        $this->assertSame(1, TailorWageRun::query()->count());

        // What is owed is paid, and can be taken back.
        $pay = $this->pay($this->karim, intdiv($owed, 100));
        $this->assertSame(0, WageBook::owedTo((string) $this->shop->getKey(), $id));
        Pays::undo($pay, 'ভুল করে লেখা হয়েছে', $this->by);
        Reckon::undo($run, 'ভুল করে লেখা হয়েছে', $this->by);
        $this->assertSame(0, WageBook::owedTo((string) $this->shop->getKey(), $id));

        // Switched on again, all pieces are reckoned.
        $this->hr(true);
        $this->assertSame(2 * $owed, $this->reckon([$this->karim])->first()->total_paisa);
    }

    public function test_the_pages_say_what_to_switch_on(): void
    {
        $this->sewn($this->karim);
        $run = $this->reckon([$this->karim])->first();
        $this->get('/panel/tailor_wages')->assertOk()->assertDontSee(__('tailor_wages.hr_off.title'))->assertSee('tailor_wages/reckon');
        $this->hr(false);

        foreach (['', '/reckon', '/pay', '/report', '/people/'.$this->karim->getKey()] as $page) {
            $this->get('/panel/tailor_wages'.$page)->assertOk()->assertSee(__('tailor_wages.hr_off.title'))->assertSee(route('panel.modules.index'))->assertDontSee('name="mobile"', false);
        }

        $this->get('/panel/tailor_wages')->assertDontSee('tailor_wages/reckon"', false);
        $this->get('/panel/tailor_wages/runs/'.$run->getKey())->assertOk();
        $this->get('/panel/tailor_work')->assertOk();
        // Who sews a piece is still written, by name.
        $order = $this->order();
        $this->post('/panel/tailor_work/'.$order->getKey().'/worker', ['pieces' => [(string) $order->pieces()->first()->getKey()], 'worker' => 'সেলিম দর্জি'])->assertSessionHas('success');
        app()->setLocale('en');
        $this->get('/panel/tailor_wages?lang=en')->assertOk();
    }

    /** An old tailor keeps the role whoever changes the party, by the form and from the phone; HR off and on writes nothing. */
    public function test_an_old_tailor_is_changed_without_hr_and_keeps_the_role(): void
    {
        $this->sewn($this->karim);
        $this->reckon([$this->karim]);
        $id = (string) $this->karim->getKey();
        $all = fn () => array_map(fn (string $t) => DB::table($t)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(), ['party_roles', 'vouchers', 'voucher_lines', 'tailor_wage_runs', 'tailor_wage_lines']);
        $before = $all();
        $this->put(route('panel.modules.update', 'M79'), ['on' => 0])->assertSessionHas('success');
        $this->assertNotContains('M79', $this->shop->fresh()->enabledModules());
        $this->assertSame($before, $all());

        // The page of the party: the role is ticked and stays ticked.
        $this->get('/panel/parties/'.$id)->assertOk();
        $this->get('/panel/parties/'.$id.'/edit')->assertOk()->assertSee('value="worker"', false);
        $this->put('/panel/parties/'.$id, ['name' => 'করিম মাস্টার', 'roles' => ['worker']])->assertSessionHasNoErrors();
        $this->assertSame(['করিম মাস্টার', ['worker']], [$this->karim->refresh()->name, $this->karim->load('roles')->roleKeys()]);
        // Another role besides, but nobody new becomes a worker.
        $this->put('/panel/parties/'.$id, ['name' => 'করিম মাস্টার', 'roles' => ['customer', 'worker']])->assertSessionHasNoErrors();
        $this->assertSame(['customer', 'worker'], $this->karim->load('roles')->roleKeys());
        $this->put('/panel/parties/'.$this->malek->getKey(), ['name' => 'আবদুল মালেক', 'roles' => ['customer', 'worker']])->assertSessionHasErrors('roles.1');
        $this->get('/panel/parties?role=worker')->assertOk();

        // From the phone: only the name, and the whole form.
        foreach ([['name' => 'করিম খলিফা'], ['name' => 'করিম দর্জি', 'roles' => ['customer', 'worker']]] as $data) {
            $version = $this->karim->refresh()->syncVersion();
            $this->postJson(route('panel.api_sync_push'), ['device_uuid' => 'test-device', 'changes' => [['entity' => 'party', 'op' => 'update', 'client_uuid' => (string) Str::uuid7(), 'record_id' => $id, 'base_version' => $version, 'data' => $data, 'client_time' => now()->toIso8601String()]]])
                ->assertOk()->assertJsonPath('results.0.status', 'applied');
            $this->assertSame([$data['name'], ['customer', 'worker']], [$this->karim->refresh()->name, $this->karim->load('roles')->roleKeys()]);
        }

        $this->postJson(route('panel.api_sync_push'), ['device_uuid' => 'test-device', 'changes' => [['entity' => 'party', 'op' => 'create', 'client_uuid' => (string) Str::uuid7(), 'data' => ['name' => 'নতুন দর্জি', 'roles' => ['worker']], 'client_time' => now()->toIso8601String()]]])->assertOk();
        $this->assertFalse(Party::query()->where('name', 'নতুন দর্জি')->exists());
        $this->put(route('panel.modules.update', 'M79'), ['on' => 1])->assertSessionHas('success');
        $this->assertSame(array_slice($before, 1), array_slice($all(), 1));
    }

    /** Whoever may not switch modules is told to ask the owner, and gets no link that says no. */
    public function test_the_notice_for_somebody_without_the_right_to_switch(): void
    {
        $this->hr(false);
        $this->only(['commerce.tailoring.wage.view', 'commerce.tailoring.wage.manage']);
        $this->get('/panel/tailor_wages')->assertOk()->assertSee(__('tailor_wages.hr_off.ask'))->assertDontSee(route('panel.modules.index'));
        $this->get('/panel/tailor_wages/people/'.$this->karim->getKey())->assertOk()->assertSee(__('tailor_wages.hr_off.ask'))->assertDontSee(__('tailor_wages.hr_off.go'));
    }
}
