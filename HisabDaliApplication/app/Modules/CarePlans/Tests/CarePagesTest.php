<?php

namespace App\Modules\CarePlans\Tests;

use App\Modules\CarePlans\Database\Seeders\CarePlansDemo;
use App\Modules\CarePlans\Models\CarePlan;
use App\Modules\CarePlans\Models\CareTask;
use App\Modules\CarePlans\Support\CareDrafts;
use App\Modules\CarePlans\Support\CarePlans;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Tests\LivestockSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M57.03, M58.04 The pages of vaccines and medicine: samples, plans, days, rights, another farm, both languages. Added by hand (batch 35). */
class CarePagesTest extends TestCase
{
    use LivestockSetup;
    use RefreshDatabase;

    protected function farmType(): string
    {
        return str_contains($this->name(), 'cow') ? 'dairy' : 'poultry';
    }

    public function test_a_sample_only_fills_the_form_and_a_plan_is_kept_with_bangla_digits(): void
    {
        $this->get(route('panel.care_plans.index'))->assertOk()->assertSee(__('care_plans.nothing_yet'));
        $this->get(route('panel.care_plans.plans.index'))->assertOk()->assertSee('ব্রয়লারের টিকা (নমুনা)')->assertDontSee('গরুর টিকা (নমুনা)');
        $this->get(route('panel.care_plans.plans.create', ['draft' => 'layer']))->assertOk()->assertSee(__('care_plans.drafts.open_note'))->assertSee(CareDrafts::S1)->assertSee('গামবোরো')->assertDontSee('<option value="cow"', false);
        // A flock of sonali has a sample of its own.
        $this->assertSame(['sonali', 10], [CareDrafts::get('sonali')['used_for'], count(CareDrafts::get('sonali')['steps'])]);
        $this->assertSame(0, CarePlan::query()->count());

        $row = fn (array $r = []) => $r + ['id' => '', 'kind' => 'vaccine', 'name' => '', 'at_age' => '', 'at_unit' => 'day', 'every' => '', 'every_unit' => 'day', 'how' => '', 'remind_days' => '', 'note' => ''];
        $form = ['name' => 'আমার তালিকা', 'used_for' => 'broiler', 'is_usual' => '1', 'source' => 'হ্যাচারি', 'steps' => [$row(['name' => 'রাণীক্ষেত', 'at_age' => '৫', 'how' => 'চোখে ফোঁটা', 'remind_days' => '২']), $row(), $row(['name' => 'গামবোরো', 'at_age' => '১০', 'every' => '৭'])]];
        $this->post(route('panel.care_plans.plans.store'), ['steps' => [$row(), $row(['at_age' => 'x', 'name' => ''])]] + $form)->assertSessionHasErrors(['steps.1.name', 'steps.1.at_age']);
        $this->post(route('panel.care_plans.plans.store'), ['steps' => [$row()]] + $form)->assertSessionHasErrors('steps');
        $this->post(route('panel.care_plans.plans.store'), $form)->assertSessionHasNoErrors();
        $plan = CarePlan::query()->with('steps')->sole();
        $this->assertSame([['রাণীক্ষেত', 5, null, 2], ['গামবোরো', 10, 7, 1]], $plan->steps->map(fn ($s) => [$s->name, $s->at_age, $s->every, $s->remind_days])->all());
        $this->get(route('panel.care_plans.plans.show', $plan))->assertOk()->assertSee('৫ দিন বয়সে')->assertSee('তারপর প্রতি ৭ দিনে');
        $this->get(route('panel.care_plans.plans.edit', $plan))->assertOk();
        $this->get(route('panel.care_plans.plans.create', ['copy' => $plan->id]))->assertOk()->assertSee('আমার তালিকা (নতুন)');

        // Changed: the line keeps its id, the other goes; a second usual plan takes the mark from the first.
        $first = (string) $plan->steps[0]->id;
        $this->put(route('panel.care_plans.plans.update', $plan), ['steps' => [$row(['id' => $first, 'name' => 'রাণীক্ষেত', 'at_age' => '6'])]] + $form)->assertSessionHasNoErrors();
        $this->assertSame([[$first, 6]], $plan->steps()->get()->map(fn ($s) => [(string) $s->id, $s->at_age])->all());
        $this->post(route('panel.care_plans.plans.store'), ['name' => 'দ্বিতীয়'] + $form)->assertSessionHasNoErrors();
        $this->assertSame('দ্বিতীয়', CarePlan::query()->where('is_usual', true)->sole()->name);
        $this->delete(route('panel.care_plans.plans.destroy', $plan))->assertRedirect(route('panel.care_plans.plans.index'));
        $this->assertSame(1, CarePlan::query()->count());
    }

    public function test_from_start_to_given_and_back_on_the_pages(): void
    {
        $flock = $this->hens(100);
        $plan = CarePlans::save($this->business, null, ['name' => 'তালিকা', 'used_for' => 'other', 'steps' => [['kind' => 'vaccine', 'name' => 'ক টিকা', 'at_age' => 5], ['kind' => 'vaccine', 'name' => 'খ টিকা', 'at_age' => 40]]], null);
        [$gone, $next] = $plan->steps->map(fn ($s) => (string) $s->id)->all();
        $key = 'b-'.$flock->id;
        $this->get(route('panel.care_plans.start'))->assertOk();
        $this->get(route('panel.care_plans.start', ['of' => $key, 'plan' => $plan->id]))->assertOk()->assertSee(__('care_plans.start_past'))->assertSee('value="2026-12-31"', false);
        $this->post(route('panel.care_plans.start.store'), ['plan' => $plan->id, 'of' => $key, 'set_days' => 1, 'days' => [$gone => '', $next => '২০২৬-১২-২২']])->assertSessionHasNoErrors()->assertRedirect(route('panel.care_plans.of', $key));
        $task = CareTask::query()->sole();
        $this->get(route('panel.care_plans.index'))->assertOk()->assertSee('খ টিকা')->assertSee(route('panel.care_plans.give', ['tasks' => [(string) $task->id]]));
        $this->get(route('panel.care_plans.tasks.show', $task))->assertOk()->assertSee(__('care_plans.given'));
        $this->post(route('panel.care_plans.tasks.move', $task), ['due_on' => '2026-12-01'])->assertSessionHasErrors('due_on');
        $this->post(route('panel.care_plans.tasks.move', $task), ['due_on' => '২০২৬-১২-২৪'])->assertSessionHasNoErrors();
        $this->get(route('panel.care_plans.give', ['tasks' => [(string) $task->id]]))->assertOk()->assertSee(__('livestock.waits.eggs'))->assertSee('খ টিকা');
        $give = ['form_key' => (string) Str::uuid(), 'tasks' => [(string) $task->id], 'kind' => 'vaccine', 'name' => 'খ টিকা', 'done_on' => '২০২৬-১২-২২', 'source' => 'bought', 'cost' => '৩৫০', 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'wait' => ['eggs' => '৩', 'meat' => ''], 'by_whom' => 'নিজে'];
        $this->post(route('panel.care_plans.give.store'), $give)->assertSessionHasNoErrors()->assertRedirect(route('panel.care_plans.of', $key));
        $this->post(route('panel.care_plans.give.store'), $give)->assertSessionHasNoErrors();
        $this->post(route('panel.care_plans.give.store'), ['form_key' => (string) Str::uuid()] + $give)->assertSessionHasErrors('tasks');
        $this->assertSame([35000, 'done'], [$this->balance('5982'), $task->refresh()->state]);
        $this->get(route('panel.care_plans.give', ['tasks' => [(string) $task->id]]))->assertRedirect(route('panel.care_plans.index'));
        $this->get(route('panel.care_plans.tasks.show', $task))->assertOk()->assertSee(__('care_plans.undo_note'));
        $this->get(route('panel.care_plans.paper', $key))->assertOk()->assertSee(__('care_plans.paper.sign'))->assertSee('নিজে');
        $this->post(route('panel.care_plans.tasks.undo', $task), ['reason' => 'ভুল ব্যাচে লেখা হয়েছে'])->assertSessionHasNoErrors()->assertRedirect(route('panel.care_plans.of', $key));
        $this->assertSame([0, 'open'], [$this->balance('5982'), $task->refresh()->state]);
        $this->post(route('panel.care_plans.tasks.drop', $task))->assertSessionHasNoErrors();
        $this->post(route('panel.care_plans.tasks.restore', $task))->assertSessionHasNoErrors();

        $this->post(route('panel.care_plans.tasks.store'), ['form_key' => (string) Str::uuid(), 'of' => $key, 'kind' => 'medicine', 'name' => 'ওষুধ', 'due_on' => '2026-12-22', 'days' => '৫'])->assertSessionHasNoErrors();
        $this->assertSame(5, CareTask::query()->where('name', 'ওষুধ')->count());
        $this->post(route('panel.care_plans.tasks.store'), ['form_key' => (string) Str::uuid(), 'kind' => 'medicine', 'name' => 'ওষুধ', 'due_on' => '2026-12-22'])->assertSessionHasErrors('units');
        $this->post(route('panel.care_plans.give.store'), ['form_key' => (string) Str::uuid(), 'kind' => 'vaccine', 'name' => 'ক', 'done_on' => '2026-12-22', 'source' => 'none'])->assertSessionHasErrors('units');
        // Other work is a word in the history, never a cost.
        $this->post(route('panel.care_plans.give.store'), ['form_key' => (string) Str::uuid(), 'of' => $key, 'kind' => 'other', 'name' => 'ঠোঁট কাটা', 'done_on' => '2026-12-22', 'source' => 'bought', 'cost' => '5'])->assertSessionHasNoErrors();
        $this->assertSame(['ঠোঁট কাটা', null], [LivestockRecord::query()->where('kind', 'note')->sole()->detail('note'), LivestockRecord::query()->where('kind', 'note')->sole()->voucher_id]);
    }

    public function test_one_press_for_all_cows_from_the_page(): void
    {
        $cows = collect(['লালী', 'কালী', 'ধলী'])->map(fn ($n) => $this->cow(['name' => $n]));
        $this->get(route('panel.care_plans.give'))->assertOk()->assertSee(__('care_plans.give.herd'))->assertSee('লালী');
        $this->post(route('panel.care_plans.give.store'), ['form_key' => (string) Str::uuid(), 'units' => $cows->pluck('id')->all(), 'kind' => 'vaccine', 'name' => 'ক্ষুরা রোগ', 'done_on' => '2026-12-22', 'source' => 'bought', 'cost' => '১০০', 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'every' => '৪', 'every_unit' => 'month'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', __('care_plans.done.given', ['n' => '৩']));
        $this->assertSame([10000, 3, 3], [$this->balance('5982'), LivestockRecord::query()->where('kind', 'vaccine')->count(), CareTask::query()->where('state', 'open')->where('due_on', '2027-04-22')->count()]);
        $this->clockAt('2027-04-20 09:00');
        $open = CareTask::query()->where('state', 'open')->pluck('id')->all();
        $this->get(route('panel.care_plans.index'))->assertOk()->assertSee('৩টা গরু')->assertSee(__('care_plans.given_all'));
        $this->get(route('panel.care_plans.give', ['tasks' => $open]))->assertOk()->assertSee(__('care_plans.give.untick'));
        // Two of the three got it.
        $this->post(route('panel.care_plans.give.store'), ['form_key' => (string) Str::uuid(), 'tasks' => array_slice($open, 0, 2), 'kind' => 'vaccine', 'name' => 'ক্ষুরা রোগ', 'done_on' => '2027-04-20', 'source' => 'none'])->assertSessionHasNoErrors();
        $this->assertSame(1, CareTask::query()->where('state', 'open')->where('due_on', '2027-04-22')->count());
        $this->post(route('panel.care_plans.give.store'), ['form_key' => (string) Str::uuid(), 'units' => [(string) Str::uuid()], 'kind' => 'vaccine', 'name' => 'ক', 'done_on' => '2027-04-20', 'source' => 'none'])->assertSessionHasErrors('units');
        CarePlansDemo::dairy($this->business, (string) $this->user->id);
        CarePlansDemo::dairy($this->business, (string) $this->user->id);
        $this->assertSame(1, CarePlan::query()->count());
        $this->everywhere('u-'.$cows[0]->id, CarePlan::query()->sole());
        $this->get(route('panel.care_plans.plans.index'))->assertOk()->assertSee('Vaccines for cows (sample)')->assertDontSee('Vaccines for broilers');
    }

    public function test_rights_and_another_farm(): void
    {
        $flock = $this->hens(100);
        $plan = CarePlans::save($this->business, null, ['name' => 'তালিকা', 'used_for' => 'other', 'steps' => [['kind' => 'vaccine', 'name' => 'গোপন টিকা', 'at_age' => 40]]], null);
        CarePlans::start($flock, (string) $plan->id, null);
        $task = CareTask::query()->sole();
        $key = 'b-'.$flock->id;
        $give = ['form_key' => (string) Str::uuid(), 'tasks' => [(string) $task->id], 'kind' => 'vaccine', 'name' => 'গোপন টিকা', 'done_on' => '2026-12-22', 'source' => 'none'];

        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.care_plans.index'))->assertOk()->assertDontSee(route('panel.care_plans.give'));
        $this->post(route('panel.care_plans.give.store'), $give)->assertForbidden();
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.care_plans.of', $key))->assertOk()->assertSee('গোপন টিকা')->assertDontSee(route('panel.care_plans.start', ['of' => $key]));
        foreach ([route('panel.care_plans.plans.create'), route('panel.care_plans.start'), route('panel.care_plans.plans.edit', $plan)] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('panel.care_plans.tasks.move', $task), ['due_on' => '2026-12-30'])->assertForbidden();
        $this->post(route('panel.care_plans.give.store'), $give)->assertSessionHasNoErrors();
        $this->post(route('panel.care_plans.tasks.undo', $task), ['reason' => 'ভুল করে লেখা'])->assertForbidden();

        [, $other] = $this->owner('poultry');
        $this->livestockOn($other);
        foreach (['tasks.show' => $task, 'of' => $key, 'paper' => $key, 'plans.show' => $plan, 'plans.edit' => $plan] as $name => $id) {
            $this->get(route('panel.care_plans.'.$name, $id))->assertNotFound();
        }
        $this->get(route('panel.care_plans.index'))->assertOk()->assertDontSee('গোপন টিকা');
        $this->post(route('panel.care_plans.give.store'), ['form_key' => (string) Str::uuid()] + $give)->assertSessionHasErrors('tasks');
        $this->post(route('panel.care_plans.start.store'), ['plan' => $plan->id, 'of' => $key])->assertSessionHasErrors('of');
        [, $farm] = $this->owner('farm');
        $this->livestockOn($farm);
        $this->get(route('panel.care_plans.index'))->assertStatus(302);
    }

    public function test_every_page_in_both_languages(): void
    {
        $flock = $this->hens(100);
        \App\Modules\CarePlans\Support\CareTasks::add(collect([$flock->unit]), $flock, ['form_key' => (string) Str::uuid(), 'kind' => 'worming', 'name' => 'নমুনা', 'due_on' => '2026-12-22', 'every' => 30], null);
        CarePlansDemo::poultry($this->business, (string) $this->user->id);
        $this->assertSame(2, CarePlan::query()->count());
        $this->record($flock, 'vaccine', ['name' => 'আলাদা টিকা', 'next_on' => '2026-12-28']);
        $this->everywhere('b-'.$flock->id, CarePlan::query()->where('used_for', 'layer')->sole());
        $this->get(route('panel.care_plans.index'))->assertSee('আলাদা টিকা');
        $this->get(route('panel.poultry_flocks.show', $flock))->assertOk()->assertSee(route('panel.care_plans.of', 'b-'.$flock->id));
    }

    private function everywhere(string $key, CarePlan $plan): void
    {
        $task = CareTask::query()->where('state', 'open')->first();
        $pages = ['index' => [], 'of' => [$key], 'paper' => [$key], 'tasks.show' => [$task], 'tasks.create' => ['of' => $key], 'give' => ['of' => $key], 'start' => ['of' => $key, 'plan' => $plan->id], 'plans.index' => [], 'plans.show' => [$plan], 'plans.edit' => [$plan], 'plans.create' => []];

        foreach (['bn', 'en'] as $locale) {
            $this->user->forceFill(['locale' => $locale])->save();
            $this->withSession(['locale' => $locale]);
            $urls = array_map(fn (string $name) => route('panel.care_plans.'.$name, $pages[$name]), array_keys($pages));
            $urls = [...$urls, route('panel.care_plans.give'), route('panel.care_plans.tasks.create'), route('panel.care_plans.start', ['plan' => $plan->id]), ...array_map(fn ($d) => route('panel.care_plans.plans.create', ['draft' => $d]), ['broiler', 'layer', 'duck', 'cow', 'calf'])];

            foreach ($urls as $url) {
                $html = (string) $this->get($url)->assertOk()->getContent();
                $this->assertSame(0, preg_match('/(?<![\w.\/])(care_plans|livestock)\.[a-z_]+(\.[a-z_]+)*(?![\w(\/])/', $html, $m), $url.' '.($m[0] ?? ''));
                $locale === 'en' && $this->assertStringContainsString('lang="en"', $html);
            }
        }
    }
}
