<?php

namespace App\Modules\FishCycles\Tests;

use App\Modules\FishCycles\Models\FishMove;
use App\Modules\FishCycles\Models\FishStocking;
use App\Modules\FishCycles\Support\Cycles;
use App\Modules\FishCycles\Support\Moves;
use App\Modules\FishPonds\Support\Ponds;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use App\Modules\Purchases\Support\Suppliers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M85.02 The cycles of a fish farm: stocking, more fish, moving, the end. Added by hand (batch 47). */
class FishCyclesTest extends TestCase
{
    use FishSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function form(array $data = []): array
    {
        return $data + ['form_key' => (string) Str::uuid(), 'pond' => 'দক্ষিণ পুকুর', 'pond_size' => '৪০', 'starts_on' => '২০২৬-১২-০১', 'origin' => 'bought', 'source' => 'নমুনা হ্যাচারি', 'amount' => '৫,০০০', 'pay' => 'part', 'paid' => '২০০০', 'payment_account_id' => $this->account('1010'), 'party_name' => 'হ্যাচারি মালিক', 'transport' => '৩০০',
            'rows' => [['name' => 'রুই', 'heads' => '৪০০', 'dead' => '১০', 'size' => '২ ইঞ্চি'], ['name' => 'কাতলা', 'kg' => '২০', 'per_kg' => '৮০'], ['name' => '', 'heads' => '']]];
    }

    public function test_pond_fish_and_price_are_written_in_one_form(): void
    {
        $this->clean($this->get(route('panel.fish_cycles.create')))->assertSee('পাঙাশ');
        $form = $this->form();
        $this->post(route('panel.fish_cycles.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.fish_cycles.store'), $form)->assertRedirect();
        $batch = LivestockBatch::query()->sole();
        $batch = Cycles::find($this->business, (string) $batch->id);
        $this->assertSame('দক্ষিণ পুকুর: রুই, কাতলা, ডিসেম্বর ২০২৬', Cycles::name($batch));
        $this->assertSame([390, 1600], [Cycles::alive($batch)[$this->kind($batch, 'রুই')], Cycles::alive($batch)[$this->kind($batch, 'কাতলা')]]);
        $this->assertSame(40.0, Ponds::area($batch->unit));

        // ৳5,000 for 2,000 pieces: ৳1,000 for 400 rui, ৳4,000 for 1,600 catla; ৳3,000 is owed, the carriage paid.
        $rows = FishStocking::query()->sole()->rows;
        $this->assertSame([[400, 100000, 10], [1600, 400000, null]], $rows->map(fn ($r) => [$r->heads, $r->amount_paisa, $r->dead])->all());
        $op = (string) $batch->operation_id;
        $this->assertSame([500000, -230000], [$this->balance('5980', null, $op), $this->balance('1010')]);
        $this->assertSame(300000, Suppliers::owed($this->business, (string) FishStocking::query()->sole()->trade->party_id));

        $page = $this->clean($this->get(route('panel.fish_cycles.show', $batch)));
        $page->assertSee('১,৯৯০')->assertSee('২২ দিন')->assertSee('নমুনা হ্যাচারি');
        $this->clean($this->get(route('panel.fish_cycles.index')))->assertSee('দক্ষিণ পুকুর');
        $this->clean($this->get(route('panel.fish_ponds.index')))->assertSee('১,৯৯০');
    }

    public function test_the_form_refuses_what_is_missing_and_keeps_what_was_typed(): void
    {
        $refuse = fn (array $data, string $field) => $this->from(route('panel.fish_cycles.create'))->post(route('panel.fish_cycles.store'), $this->form($data))->assertSessionHasErrors($field);
        $refuse(['rows' => []], 'rows');
        $refuse(['rows' => 'x'], 'rows');
        $refuse(['rows' => [['name' => 'রুই']]], 'rows.0.heads');
        $refuse(['rows' => [['name' => 'রুই', 'kg' => '5']]], 'rows.0.per_kg');
        $this->clean($this->get(route('panel.fish_cycles.create')))->assertSee('দক্ষিণ পুকুর');
        $refuse(['rows' => [['heads' => '5']]], 'rows.0.name');
        $refuse(['rows' => [['name' => 'রুই', 'heads' => '5'], ['name' => ' রুই ', 'heads' => '6']]], 'rows.1.name');
        $refuse(['rows' => [['name' => 'রুই', 'heads' => '5', 'dead' => '6']]], 'rows.0.dead');
        $refuse(['rows' => [['name' => 'রুই', 'heads' => '5', 'amount' => '10']], 'amount' => '20'], 'amount');
        $refuse(['amount' => '', 'pay' => 'now'], 'amount');
        $refuse(['starts_on' => '2027-01-05'], 'starts_on');
        $refuse(['pond' => ''], 'pond');
        $refuse(['paid' => '9000'], 'paid');
        $this->assertSame([0, 0, 0], [LivestockBatch::query()->count(), FishStocking::query()->count(), DB::table('vouchers')->count()]);

        // One cycle at a time in a pond.
        $batch = $this->stocked();
        $refuse(['unit_id' => (string) $batch->livestock_unit_id, 'pond' => ''], 'starts_on');
    }

    public function test_kilos_wait_for_a_weight_and_go_by_species(): void
    {
        $batch = $this->stocked();
        [$rui, $catla] = [$this->kind($batch, 'রুই'), $this->kind($batch, 'কাতলা')];
        $this->assertNull(Cycles::lastWeight($batch));
        $this->assertNull(Cycles::inWater($batch));
        $weigh = fn (string $day, float $kg, ?string $kind, int $sample = 10) => Records::write($batch->unit, $batch, 'weight', ['form_key' => (string) Str::uuid(), 'done_on' => $day, 'qty' => $kg, 'sample' => $sample, 'kind_id' => $kind], (string) $this->user->id);
        $weigh('2026-12-10', 0.1, $rui);
        $weigh('2026-12-20', 0.2, $rui, 30);
        $weigh('2026-12-20', 0.4, $rui, 10);
        $this->assertSame(['kg' => 0.25, 'day' => '2026-12-20'], Cycles::lastWeight($batch, $rui));
        $this->assertNull(Cycles::lastWeight($batch, $catla));
        // Only the rui can be told: 1,000 × 0.25.
        $this->assertSame(250.0, Cycles::inWater($batch));
        $weigh('2026-12-21', 0.5, $catla);
        $this->assertSame(450.0, Cycles::inWater($batch));
        // 140 died, nobody said which: a tenth of all.
        Records::write($batch->unit, $batch, 'death', ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-21', 'heads' => 140], (string) $this->user->id);
        $this->assertSame(405.0, Cycles::inWater($batch));
        $this->assertSame(1260, array_sum(Cycles::alive($batch)));
        $this->clean($this->get(route('panel.fish_cycles.show', $batch)))->assertSee('৪০৫')->assertSee('২৫০ গ্রাম');
    }

    public function test_more_fish_go_in_and_a_stocking_is_taken_back_whole(): void
    {
        $batch = $this->stocked();
        $this->clean($this->get(route('panel.fish_cycles.more', $batch)));
        $this->clean($this->get(route('panel.fish_cycles.more', ['cycle' => $batch, 'origin' => 'free'])));
        $this->post(route('panel.fish_cycles.stock', $batch), ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-10', 'origin' => 'bought', 'rows' => [['name' => 'মৃগেল', 'heads' => '৫০০', 'dead' => '20', 'amount' => '১০০০']], 'pay' => 'now', 'payment_account_id' => $this->account('1010')])->assertSessionHasNoErrors()->assertRedirect(route('panel.fish_cycles.show', $batch));
        $this->assertSame([1880, 600000], [Heads::of($batch)->alive, $this->balance('5980')]);
        $more = FishStocking::query()->where('done_on', '2026-12-10')->sole();

        // Given by somebody: no money.
        $this->post(route('panel.fish_cycles.stock', $batch), ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-11', 'origin' => 'free', 'rows' => [['name' => 'মৃগেল', 'heads' => '100']], 'amount' => '999'])->assertSessionHasNoErrors();
        $this->assertSame([1980, 600000], [Heads::of($batch)->alive, $this->balance('5980')]);

        $this->post(route('panel.fish_cycles.unstock', [$batch, $more]), ['reason' => 'ভুল পুকুরে লেখা'])->assertSessionHasNoErrors();
        $this->assertSame([1500, 500000, 0], [Heads::of($batch)->alive, $this->balance('5980'), Heads::of($batch)->dead]);
        $this->post(route('panel.fish_cycles.unstock', [$batch, $more]), ['reason' => 'ভুল পুকুরে লেখা'])->assertSessionHasErrors('reason');

        // The price goes back on the page of the voucher: the fish stay, and the page asks for the price again.
        $first = FishStocking::query()->where('done_on', '2026-12-01')->sole();
        \App\Modules\Vouchers\Support\Vouchers::reverse($first->trade->voucher, 'দাম ভুল ছিল', (string) $this->user->id);
        $this->assertSame([1500, 0], [Heads::of($batch)->alive, $this->balance('5980')]);
        $this->clean($this->get(route('panel.fish_cycles.show', $batch)))->assertSee(__('fish_cycles.show.no_price'));
        // Someone without the key for money may take back only what cost none.
        $free = FishStocking::query()->where('origin', 'free')->sole();
        $this->post(route('panel.fish_cycles.unstock', [$batch, $free]), ['reason' => 'ভুল লেখা হয়েছে'])->assertSessionHasNoErrors();
    }

    public function test_fish_move_to_an_empty_pond_and_to_one_with_a_cycle_and_come_back(): void
    {
        $from = $this->stocked($this->water('নার্সারি', 10, ['use' => 'nursery']));
        $grow = $this->water('বড় পুকুর', 66);
        $rui = $this->kind($from, 'রুই');
        $catla = $this->kind($from, 'কাতলা');
        // A medicine still counts for the fish that are moved.
        Records::write($from->unit, $from, 'treatment', ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-18', 'name' => 'নমুনা ঔষধ', 'wait' => ['fish' => 10]], (string) $this->user->id);
        $this->clean($this->get(route('panel.fish_cycles.moving', $from)))->assertSee('বড় পুকুর')->assertSee('২৮');
        $form = ['form_key' => (string) Str::uuid(), 'to_unit_id' => (string) $grow->id, 'done_on' => '২০২৬-১২-২০', 'rows' => [['kind_id' => $rui, 'heads' => '৬০০', 'kg' => '12'], ['kind_id' => $catla, 'heads' => '']]];
        $this->post(route('panel.fish_cycles.move', $from), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.fish_cycles.move', $from), $form)->assertRedirect();
        $move = FishMove::query()->sole();
        $to = Cycles::in($grow);
        $this->assertSame([800, 600, true, '2026-12-20'], [Heads::of($from)->alive, Heads::of($to)->alive, $move->opened, $to->operation->starts_on->toDateString()]);
        $this->assertSame('2026-12-28', Records::waiting($to->unit, $to)['fish']['until']);
        $this->clean($this->get(route('panel.fish_cycles.show', $from)))->assertSee(__('fish_cycles.now.moved_out'));
        $this->clean($this->get(route('panel.fish_cycles.show', $to)));

        // A second time into the cycle that runs there now.
        $second = Moves::write($from, ['form_key' => (string) Str::uuid(), 'to_unit_id' => (string) $grow->id, 'done_on' => '2026-12-21', 'rows' => [['kind_id' => $catla, 'heads' => 100]]], (string) $this->user->id);
        $this->assertFalse($second->opened);
        $this->assertSame([700, 700], [Heads::of($from)->alive, Heads::of($to)->alive]);
        $this->assertSame('too_many_fish', $this->refused(fn () => Moves::write($from, ['form_key' => (string) Str::uuid(), 'to_unit_id' => (string) $grow->id, 'done_on' => '2026-12-21', 'rows' => [['kind_id' => $catla, 'heads' => 301]]], null)));
        $this->assertSame('same_pond', $this->fishRefusal(fn () => Moves::write($from, ['form_key' => (string) Str::uuid(), 'to_unit_id' => (string) $from->livestock_unit_id, 'done_on' => '2026-12-21', 'rows' => [['kind_id' => $catla, 'heads' => 1]]], null)));

        // Both go back; the cycle that began with them goes away.
        $this->post(route('panel.fish_cycles.unmove', [$to, $second]), ['reason' => 'ভুল লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->post(route('panel.fish_cycles.unmove', [$from, $move]), ['reason' => 'ভুল লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(1400, Heads::of($from)->alive);
        $this->assertNull(Cycles::in($grow));
        $this->assertCount(1, Cycles::all($this->business));
        $this->assertSame('undone', $this->fishRefusal(fn () => Moves::undo($move, 'আবার', null)));
    }

    public function test_the_end_needs_a_word_for_the_rest_and_can_be_opened_again(): void
    {
        $batch = $this->stocked();
        $this->clean($this->get(route('panel.fish_cycles.finish', $batch)))->assertSee('১,৪০০');
        $this->from(route('panel.fish_cycles.finish', $batch))->post(route('panel.fish_cycles.close', $batch), ['on' => '2026-12-20', 'dead' => '১০০'])->assertSessionHasErrors('left_reason');
        $this->from(route('panel.fish_cycles.finish', $batch))->post(route('panel.fish_cycles.close', $batch), ['on' => '2026-12-20', 'dead' => '1401'])->assertSessionHasErrors('dead');
        $this->assertSame(1400, Heads::of($batch)->alive);
        $this->post(route('panel.fish_cycles.close', $batch), ['on' => '২০২৬-১২-২০', 'dead' => '১০০', 'left_reason' => 'পুকুর শুকিয়ে শেষ মাছ ধরা'])->assertSessionHasNoErrors();
        $this->assertSame([0, 100], [Heads::of($batch)->alive, Heads::of($batch)->dead]);
        $this->clean($this->get(route('panel.fish_cycles.show', $batch)));
        $this->clean($this->get(route('panel.fish_cycles.index')));
        $this->get(route('panel.fish_cycles.more', $batch))->assertRedirect(route('panel.fish_cycles.show', $batch));

        // Another cycle runs in the pond now: the first cannot be opened.
        $this->clockAt('2026-12-23 12:00');
        $next = $this->stocked($batch->unit, ['starts_on' => '2026-12-22']);
        $this->post(route('panel.fish_cycles.reopen', $batch), ['reason' => 'ভুল করে শেষ করেছি'])->assertSessionHasErrors('reason');
        $this->post(route('panel.fish_cycles.cancel', $next), ['reason' => 'ভুলে খোলা হয়েছে'])->assertSessionHasNoErrors()->assertRedirect(route('panel.fish_cycles.index'));
        $this->post(route('panel.fish_cycles.reopen', $batch), ['reason' => 'ভুল করে শেষ করেছি'])->assertSessionHasNoErrors();
        $this->assertSame(1300, Heads::of($batch)->alive);
    }

    public function test_a_cycle_opened_by_mistake_goes_away_with_its_money_only_while_nothing_else_stands_on_it(): void
    {
        $batch = $this->stocked();
        $feed = Records::write($batch->unit, $batch, 'feed', ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-05', 'name' => 'কুঁড়া', 'qty' => 5, 'unit' => 'kg', 'source' => 'none'], (string) $this->user->id);
        $this->post(route('panel.fish_cycles.cancel', $batch), ['reason' => 'ভুলে খোলা হয়েছে'])->assertSessionHasErrors('reason');
        $this->assertSame([1400, 500000], [Heads::of($batch)->alive, $this->balance('5980')]);
        Records::cancel($feed, 'ভুল লেখা', (string) $this->user->id);
        $this->post(route('panel.fish_cycles.cancel', $batch), ['reason' => 'ভুলে খোলা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 0], [Heads::of($batch)->alive, $this->balance('5980'), Cycles::all($this->business)->count()]);
        $this->assertSame('cancelled', $batch->operation->refresh()->status);
        // The pond is free for the same day.
        $this->assertTrue($this->stocked($batch->unit)->isRunning());
    }

    public function test_a_cycle_of_the_pages_of_animals_and_fish_that_were_there_before(): void
    {
        $old = $this->cycle($this->pond('পুরোনো পুকুর'));
        $this->clean($this->get(route('panel.fish_cycles.show', $old)));
        $this->put(route('panel.fish_cycles.update', $old), ['title' => 'শীতের চক্র', 'target_g' => '৮০০', 'planned_end_on' => '2027-03-01', 'note' => 'বাজারের দিকে'])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.fish_cycles.show', $old)))->assertSee('৮০০ গ্রাম');
        $this->clean($this->get(route('panel.fish_cycles.edit', $old)));

        $this->clean($this->get(route('panel.fish_cycles.create', ['origin' => 'had'])));
        $this->post(route('panel.fish_cycles.store'), ['form_key' => (string) Str::uuid(), 'pond' => 'নতুন', 'starts_on' => '2026-10-01', 'origin' => 'had', 'before' => '২৫০০০', 'rows' => [['name' => 'পাঙাশ', 'heads' => '3000']]])->assertSessionHasNoErrors();
        $batch = Cycles::running($this->business)->first(fn ($b) => $b->unit->asset->name === 'নতুন');
        $this->assertSame([true, 2500000, 0], [$batch->cycle->was_there, $batch->cycle->before_paisa, DB::table('vouchers')->count()]);
    }

    public function test_keys_and_another_farm(): void
    {
        $batch = $this->stocked();
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.fish_cycles.show', $batch))->assertOk();
        $this->get(route('panel.fish_cycles.create'))->assertForbidden();
        $this->post(route('panel.fish_cycles.finish', $batch), ['on' => '2026-12-20'])->assertForbidden();

        // Data entry writes the pond but sees no money.
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.fish_cycles.show', $batch))->assertOk()->assertDontSee('৫,০০০');

        [, $other] = $this->owner('fish');
        $this->livestockOn($other);
        $this->get(route('panel.fish_cycles.show', $batch))->assertNotFound();
        $this->get(route('panel.fish_cycles.moving', $batch))->assertNotFound();
        $this->post(route('panel.fish_cycles.cancel', $batch), ['reason' => 'ভুলে খোলা হয়েছে'])->assertNotFound();
        // A pond of another farm is no place to move fish to, nor to begin in.
        $this->from(route('panel.fish_cycles.create'))->post(route('panel.fish_cycles.store'), ['unit_id' => (string) $batch->livestock_unit_id, 'pond' => '', 'party_name' => '', 'amount' => '', 'paid' => '1', 'pay' => 'now', 'transport' => '', 'payment_account_id' => ''] + $this->form())->assertSessionHasErrors('unit_id');
    }

    public function test_the_pages_and_the_first_page_in_english(): void
    {
        $batch = $this->stocked();
        $this->language('en');

        foreach (['index' => [], 'create' => [], 'show' => [$batch], 'edit' => [$batch], 'more' => [$batch], 'moving' => [$batch], 'finish' => [$batch]] as $page => $with) {
            $this->clean($this->get(route('panel.fish_cycles.'.$page, $with)))->assertDontSee('আনুমানিক');
        }

        $this->clean($this->get(route('panel.home')))->assertSee('Ponds with fish')->assertSee('1 of 1');
        $this->assertSame(0, LivestockRecord::query()->where('kind', 'feed')->count());
    }
}
