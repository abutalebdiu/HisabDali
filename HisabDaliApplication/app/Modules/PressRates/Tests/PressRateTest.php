<?php

namespace App\Modules\PressRates\Tests;

use App\Models\AuditLog;
use App\Modules\Items\Models\Item;
use App\Modules\PressRates\Models\PressFinish;
use App\Modules\PressRates\Models\PressMachine;
use App\Modules\PressRates\Models\PressPaper;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressRates\Support\PressItems;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressRates\Support\Rates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M46.02 Papers, machines, work after the printing and the rules on top. Added by hand (batch 28). */
class PressRateTest extends TestCase
{
    use PressSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPress(false);
    }

    public function test_everything_is_empty_at_the_start_and_samples_bring_no_price(): void
    {
        $this->assertSame([null, null, null], array_values(array_intersect_key(PressSettings::of($this->press), ['profit_bp' => 1, 'labour_job_paisa' => 1, 'labour_hour_paisa' => 1])));
        $this->get(route('panel.press_rates.index'))->assertOk()->assertSee('নমুনা থেকে নিন')->assertSee('দর লেখা হয়নি');
        $this->get(route('panel.press_rates.samples'))->assertOk()->assertSee('আর্ট কার্ড');
        $this->post(route('panel.press_rates.samples.take'), [])->assertSessionHasErrors('samples');
        $picked = ['papers' => ['offset_80', 'card_300', 'nothing'], 'machines' => ['two'], 'finishes' => ['gloss', 'cut']];
        $this->post(route('panel.press_rates.samples.take'), $picked)->assertRedirect(route('panel.press_rates.index'));
        $this->post(route('panel.press_rates.samples.take'), $picked);
        $this->assertSame([2, 1, 2], [PressPaper::query()->count(), PressMachine::query()->count(), PressFinish::query()->count()]);
        $this->assertSame(0, PressPaper::query()->whereNotNull('price_paisa')->count() + PressFinish::query()->whereNotNull('price_paisa')->count() + PressMachine::query()->whereNotNull('plate_paisa')->count());
        $this->get(route('panel.press_rates.index'))->assertOk()->assertSee('আর্ট কার্ড ৩০০ জিএসএম, ২২ × ২৮ ইঞ্চি');
    }

    public function test_a_paper_is_written_with_bangla_digits_and_changed(): void
    {
        $this->get(route('panel.press_papers.create'))->assertOk()->assertSee('কাগজের নাম');
        $this->post(route('panel.press_papers.store'), ['name' => 'আর্ট পেপার', 'gsm' => '১২০', 'width' => '২৩', 'height' => '৩৬.৫', 'price_per' => 'ream', 'price' => '৩,২৫০.৫০'])->assertSessionHasNoErrors()->assertRedirect(route('panel.press_rates.index'));
        $paper = PressPaper::query()->firstOrFail();
        $this->assertSame([120, '23.000', '36.500', 325050, 1], [$paper->gsm, $paper->width, $paper->height, $paper->price_paisa, $paper->sort]);
        $this->post(route('panel.press_papers.store'), [])->assertSessionHasErrors(['name', 'width', 'height', 'price_per']);
        $this->post(route('panel.press_papers.store'), ['name' => 'ক', 'width' => '0', 'height' => '500', 'price_per' => 'kg', 'price' => '-1'])->assertSessionHasErrors(['name', 'width', 'height', 'price_per', 'price']);
        // The same paper twice is refused, in another size it is another paper.
        $same = ['name' => ' আর্ট  পেপার', 'gsm' => '120', 'width' => '23', 'height' => '36.5', 'price_per' => 'ream'];
        $this->post(route('panel.press_papers.store'), $same)->assertSessionHasErrors('name');
        $this->post(route('panel.press_papers.store'), ['height' => '30'] + $same)->assertSessionHasNoErrors();
        // Emptied: not written again, not zero.
        $this->get(route('panel.press_papers.edit', $paper))->assertOk()->assertSee('value="৩২৫০.৫"', false);
        $this->put(route('panel.press_papers.update', $paper), ['price' => ''] + $same)->assertSessionHasNoErrors();
        $this->assertNull($paper->refresh()->price_paisa);
        $this->assertNotNull(AuditLog::query()->withoutGlobalScopes()->where('event', 'service.press.rate.updated')->first());
    }

    public function test_a_machine_and_a_work_after_the_printing(): void
    {
        $this->post(route('panel.press_machines.store'), ['name' => 'হাইডেলবার্গ', 'max_width' => '১৮', 'max_height' => '২৩', 'colours' => '২', 'plate_price' => '২০০', 'run_price' => '৩০০', 'ink_price' => '০', 'setup_sheets' => '৫০', 'waste' => '৪.৫'])->assertSessionHasNoErrors();
        $machine = PressMachine::query()->firstOrFail();
        $this->assertSame([2, 20000, 30000, 0, 50, 450, null], [$machine->colours, $machine->plate_paisa, $machine->run_paisa, $machine->ink_paisa, $machine->setup_sheets, $machine->waste_bp, $machine->min_width]);
        $this->get(route('panel.press_machines.edit', $machine))->assertOk()->assertSee('value="৪.৫"', false);
        $this->post(route('panel.press_finishes.store'), ['name' => 'ভাঁজ', 'basis' => 'thousand', 'price' => '৮০'])->assertSessionHasNoErrors();
        $finish = PressFinish::query()->firstOrFail();
        $this->assertSame(['thousand', 8000], [$finish->basis, $finish->price_paisa]);

        // Off the list, on it again; a new one with the name in between keeps it off.
        $this->post(route('panel.press_finishes.off', $finish))->assertRedirect(route('panel.press_finishes.index'));
        $this->get(route('panel.press_finishes.index'))->assertOk()->assertDontSee('/press_finishes/'.$finish->getKey(), false)->assertSee('সরিয়ে রাখা');
        $this->get(route('panel.press_finishes.index', ['show' => 'off']))->assertSee('/press_finishes/'.$finish->getKey(), false);
        Rates::save($this->press, 'finishes', null, ['name' => 'ভাঁজ', 'basis' => 'job']);
        $this->post(route('panel.press_finishes.on', $finish))->assertSessionHas('error');
        $this->assertFalse($finish->refresh()->active);
    }

    public function test_the_rules_on_top(): void
    {
        $this->get(route('panel.press_rates.settings'))->assertOk();
        $this->put(route('panel.press_rates.settings.save'), ['profit' => '২৫.৫', 'labour_job' => '৩০০', 'labour_hour' => '', 'gap' => '০.২৫', 'round_paisa' => '1000', 'full_thousand' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['profit_bp' => 2550, 'round_paisa' => 1000, 'labour_job_paisa' => 30000, 'labour_hour_paisa' => null, 'gap' => '0.25', 'full_thousand' => true, 'day_notice' => false,
            // Batch 29 (M46.03): on a page of their own, untouched here.
            'proof_check' => 'ask', 'proof_late_days' => 2, 'delivery_late_days' => 1, 'advance_bp' => null, 'advance_warn' => false, 'ask_due' => true, 'item_id' => null], PressSettings::of($this->press->fresh()));
        $this->put(route('panel.press_rates.settings.save'), ['profit' => '-1', 'gap' => '3', 'round_paisa' => '7'])->assertSessionHasErrors(['profit', 'gap', 'round_paisa']);
    }

    public function test_the_item_of_the_press_is_made_once(): void
    {
        $item = PressItems::work($this->press);
        $this->assertSame([(string) $item->getKey(), 'service', 'ছাপার কাজ'], [(string) PressItems::work($this->press)->getKey(), $item->item_type, $item->name]);
        $item->forceFill(['status' => 'archived', 'archived_at' => now()])->save();
        $this->assertSame(Item::ACTIVE, PressItems::work($this->press)->status);
        $this->assertSame(1, Item::query()->where('item_type', 'service')->count());
    }

    public function test_only_who_may_set_rates_and_never_those_of_another_press(): void
    {
        $paper = Rates::save($this->press, 'papers', null, ['name' => 'অফসেট', 'gsm' => 80, 'width' => '23', 'height' => '36', 'price_per' => 'ream', 'price_paisa' => 200000]);
        $this->asPressStaff('data_entry');
        $this->get(route('panel.press_rates.index'))->assertForbidden();
        $this->put(route('panel.press_papers.update', $paper), ['name' => 'x'])->assertForbidden();

        ['business' => $other] = $this->signInOwner('printing');
        $this->get(route('panel.press_papers.edit', $paper))->assertNotFound();
        $this->post(route('panel.press_papers.off', $paper))->assertNotFound();
        $this->get(route('panel.press_rates.index'))->assertOk()->assertDontSee('অফসেট ৮০');

        $this->expectException(PressException::class);
        Rates::save($other, 'papers', null, ['name' => 'অফসেট', 'width' => '23', 'height' => '36', 'price_per' => 'ream', 'item_id' => (string) PressItems::work($this->press)->getKey()]);
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        Rates::fromSamples($this->press, ['papers' => ['offset_80'], 'machines' => ['one'], 'finishes' => ['gloss']]);

        foreach (['press_rates.index', 'press_rates.settings', 'press_rates.samples', 'press_papers.index', 'press_papers.create', 'press_machines.index', 'press_machines.create', 'press_finishes.index', 'press_finishes.create'] as $route) {
            $html = $this->withSession(['locale' => 'en'])->get(route('panel.'.$route))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/press_(rates|papers|machines|finishes)\.[a-z]/', (string) preg_replace('/(name|href|action)="[^"]*"/', '', $html), $route);
            $this->assertDoesNotMatchRegularExpression('/@(if|else|end|allowed|foreach|include|unless|php|error|class)/', $html, $route);
        }
    }

    public function test_a_shop_has_no_such_page(): void
    {
        $this->signInOwner('retail');
        $this->assertNotSame(200, $this->get(route('panel.press_rates.index'))->getStatusCode());
    }
}
