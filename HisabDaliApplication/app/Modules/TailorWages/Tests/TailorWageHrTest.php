<?php

namespace App\Modules\TailorWages\Tests;

use App\Models\BusinessModule;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyRole;
use App\Modules\TailorWages\Models\TailorWageLine;
use App\Modules\TailorWages\Support\WageBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M62.04 A clothing shop has its tailors with HR and without it (the owner, 29 Dec 2026; for batch 39 it was only with HR). Added by hand (batch 39, turned in batch 40). */
class TailorWageHrTest extends TestCase
{
    use RefreshDatabase;
    use WageSetup;

    public function test_the_role_is_offered_without_hr(): void
    {
        $this->assertNotContains('M79', $this->shop->enabledModules());
        $this->assertContains('worker', Party::offeredRoles($this->shop));
        $this->get('/panel/parties/create')->assertOk()->assertSee('value="worker"', false);
        $this->post('/panel/parties', ['name' => 'নতুন দর্জি', 'roles' => ['worker']])->assertSessionHasNoErrors();
        $this->assertSame(['worker'], Party::query()->where('name', 'নতুন দর্জি')->sole()->roleKeys());

        // A role that was closed is opened again.
        PartyRole::query()->where('party_id', $this->rahim->getKey())->update(['archived_at' => now()]);
        $this->post(route('panel.parties.role_open', [$this->rahim, 'worker']))->assertSessionHas('success');
        $this->assertSame(['worker'], $this->rahim->fresh()->roleKeys());

        // It goes with the tailoring module.
        BusinessModule::query()->withoutGlobalScopes()->where('business_id', $this->shop->getKey())->where('module', 'M62')->update(['enabled' => false]);
        $this->assertNotContains('worker', Party::offeredRoles($this->shop->fresh()));
    }

    public function test_the_whole_work_goes_without_hr(): void
    {
        $id = (string) $this->shop->getKey();
        $this->post('/panel/tailor_wages/people', ['name' => 'সেলিম দর্জি'])->assertSessionHasNoErrors();
        $selim = Party::query()->where('name', 'সেলিম দর্জি')->sole();
        $this->assertSame(['worker'], $selim->roleKeys());
        $this->pay($selim, 100, true);
        $this->assertSame(-100_00, WageBook::owedTo($id, (string) $selim->getKey()));
        $this->sewn($selim);
        $run = $this->reckon([$selim])->first();
        $this->assertSame((int) $run->total_paisa - 100_00, WageBook::owedTo($id, (string) $selim->getKey()));

        foreach (['', '/reckon', '/pay', '/report', '/people/'.$selim->getKey()] as $page) {
            $this->get('/panel/tailor_wages'.$page)->assertOk()->assertDontSee(route('panel.modules.index').'" class="btn-secondary', false);
        }
        $this->get('/panel/tailor_wages')->assertSee('tailor_wages/reckon"', false);
    }

    /** What became ready while the wages were closed for shops without HR (batch 39) is reckoned, and once; HR on or off changes nothing of that. */
    public function test_a_piece_is_reckoned_once_whatever_hr_does_in_between(): void
    {
        $this->hr(true);
        $this->sewn($this->karim);
        $one = (int) $this->reckon([$this->karim])->first()->total_paisa;
        $this->hr(false);
        $this->sewn($this->karim);
        $this->assertSame($one, (int) $this->reckon([$this->karim])->first()->total_paisa);
        $this->hr(true);
        $this->refuses('nothing', fn () => $this->reckon([$this->karim]));
        $this->assertSame(2 * $one, WageBook::owedTo((string) $this->shop->getKey(), (string) $this->karim->getKey()));
        $this->assertSame(TailorWageLine::query()->count(), TailorWageLine::query()->distinct()->count('piece_id'));
    }

    /** An old tailor keeps the role whoever changes the party, by the form and from the phone; HR off and on writes nothing. */
    public function test_an_old_tailor_is_changed_without_hr_and_keeps_the_role(): void
    {
        $this->hr(true);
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
        // Another role besides.
        $this->put('/panel/parties/'.$id, ['name' => 'করিম মাস্টার', 'roles' => ['customer', 'worker']])->assertSessionHasNoErrors();
        $this->assertSame(['customer', 'worker'], $this->karim->load('roles')->roleKeys());
        $this->get('/panel/parties?role=worker')->assertOk();

        // From the phone: only the name, and the whole form.
        foreach ([['name' => 'করিম খলিফা'], ['name' => 'করিম দর্জি', 'roles' => ['customer', 'worker']]] as $data) {
            $version = $this->karim->refresh()->syncVersion();
            $this->postJson(route('panel.api_sync_push'), ['device_uuid' => 'test-device', 'changes' => [['entity' => 'party', 'op' => 'update', 'client_uuid' => (string) Str::uuid7(), 'record_id' => $id, 'base_version' => $version, 'data' => $data, 'client_time' => now()->toIso8601String()]]])
                ->assertOk()->assertJsonPath('results.0.status', 'applied');
            $this->assertSame([$data['name'], ['customer', 'worker']], [$this->karim->refresh()->name, $this->karim->load('roles')->roleKeys()]);
        }

        $this->put(route('panel.modules.update', 'M79'), ['on' => 1])->assertSessionHas('success');
        $this->assertSame(array_slice($before, 1), array_slice($all(), 1));
    }
}
