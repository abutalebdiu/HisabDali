<?php

namespace App\Modules\BakerWages\Tests;

use App\Modules\BakerWages\Models\BakerWageRun;
use App\Modules\BakerWages\Support\Makers;
use App\Modules\BakerWages\Support\Pays;
use App\Modules\BakerWages\Support\Reckon;
use App\Modules\BakerWages\Support\Work;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M67.05 The role of a worker comes only with HR in a bakery (the owner, 29 Dec 2026). Added by hand (batch 40). */
class BakerWageHrTest extends TestCase
{
    use MakerSetup;
    use RefreshDatabase;

    public function test_the_role_is_offered_only_with_hr(): void
    {
        $this->assertContains('worker', Party::offeredRoles($this->business));
        $this->assertSame(['Karim', 'Rahim'], array_values(Makers::options($this->business)));
        $this->hr(false);
        $this->assertContains('M67', $this->business->enabledModules());
        $this->assertNotContains('worker', Party::offeredRoles($this->business));
        $this->assertSame([], Makers::options($this->business));
        $this->get('/panel/parties/create')->assertOk()->assertDontSee('value="worker"', false);
        $this->post('/panel/parties', ['name' => 'New maker', 'roles' => ['worker']])->assertSessionHasErrors();
        $this->assertFalse(Party::query()->where('name', 'New maker')->exists());
    }

    public function test_without_hr_nothing_new_and_nothing_lost(): void
    {
        $this->rate(null, 300, 'batch');
        $batch = $this->bake('rasgulla', 100, ['maker_party_id' => (string) $this->karim->id]);
        $run = $this->reckon([$this->karim])->first();
        $free = $this->bake('rasgulla', 100, ['maker_party_id' => (string) $this->karim->id]);
        $roles = PartyRole::query()->orderBy('id')->get()->toArray();
        $this->hr(false);
        $this->assertSame($roles, PartyRole::query()->orderBy('id')->get()->toArray());
        $this->assertSame(300_00, $this->owedTo($this->karim));

        // Nobody new, no maker written, no new reckoning, no advance.
        $this->refuses('hr_off', fn () => Makers::add($this->business, ['name' => 'Selim']));
        $this->refuses('hr_off', fn () => $this->reckon([$this->karim]));
        $this->refuses('hr_off', fn () => $this->pay($this->rahim, 100, true));
        $this->refuses('hr_off', fn () => Work::divide($this->business, $free, [(string) $this->rahim->id => 1]));
        $this->refuses('hr_off', fn () => Work::give($this->business, (string) $this->rahim->id, [(string) $free->id]));
        $this->post('/panel/baker_wages/people', ['name' => 'Selim'])->assertSessionHasErrors('form');
        $this->assertFalse(Party::query()->where('name', 'Selim')->exists());
        $this->assertSame(1, BakerWageRun::query()->count());

        // The pages open, say what to switch on and offer no name to choose or add.
        foreach (['', '/reckon', '/pay', '/report', '/people/'.$this->karim->id, '/runs/'.$run->id, '/batches/'.$free->id] as $page) {
            $html = $this->clean($this->get('/panel/baker_wages'.$page))->getContent();
            $this->assertStringNotContainsString('action="'.route('panel.baker_wages.add').'"', $html, $page);
            $this->assertStringNotContainsString('<option value="'.$this->rahim->id.'"', $html, $page);
        }
        $this->get('/panel/baker_wages')->assertSee(__('baker_wages.hr_off.title'))->assertSee(route('panel.modules.index'), false);
        $this->get('/panel/baker_wage_rates/create')->assertOk()->assertDontSee('<option value="'.$this->karim->id.'"', false);

        // What is owed is paid, and can be taken back.
        $pay = $this->pay($this->karim, 300);
        $this->assertSame(0, $this->owedTo($this->karim));
        Pays::undo($pay, 'Written wrongly', $this->by);
        Reckon::undo($run, 'Written wrongly', $this->by);
        $this->assertSame(0, $this->owedTo($this->karim));

        // Switched on again, both batches are reckoned.
        $this->hr(true);
        $this->assertSame(600_00, $this->reckon([$this->karim])->first()->total_paisa);
        $this->assertTrue($batch->fresh()->isDone());
    }
}
