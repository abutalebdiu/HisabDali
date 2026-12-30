<?php

namespace App\Modules\Hatchery\Tests;

use App\Models\AuditLog;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\Hatchery\Database\Seeders\HatcheryDemo;
use App\Modules\Hatchery\Models\HatchBrood;
use App\Modules\Hatchery\Models\HatchLot;
use App\Modules\Hatchery\Models\HatchRun;
use App\Modules\Hatchery\Models\HatchSale;
use App\Modules\Hatchery\Support\Broods;
use App\Modules\Hatchery\Support\FromHatchery;
use App\Modules\Hatchery\Support\HatchCosts;
use App\Modules\Hatchery\Support\Lots;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M85.05 The pages of the hatchery: Bangla digits, refusals, who sees money, another person's rows, every link and form. Added by hand (batch 47). */
class HatcheryPagesTest extends TestCase
{
    use HatchSetup, PageWalk, RefreshDatabase;

    public function test_a_round_from_the_brood_fish_to_the_receipt_in_bangla_digits(): void
    {
        $this->get(route('panel.hatchery.index'))->assertOk()->assertSee('আমার হ্যাচারি আছে');
        $this->post(route('panel.hatchery.broods.store'), ['form_key' => $this->key(), 'species' => 'রুই', 'origin' => 'river', 'since' => '২০২৬-১২-০১', 'females' => '১২', 'males' => '১০', 'avg_kg' => '৩.৫'])->assertSessionHasNoErrors()->assertRedirect();
        $brood = HatchBrood::query()->sole();
        $this->assertSame(['females' => 12, 'males' => 10], Broods::heads($brood));
        $this->put(route('panel.hatchery.broods.update', $brood), ['species' => 'রুই (নদীর)', 'origin' => 'river', 'place' => 'ট্যাংক ১', 'females' => '99'])->assertSessionHasNoErrors();
        $this->assertSame(['রুই (নদীর)', 12], [$brood->refresh()->species, Broods::heads($brood)['females']]);
        $this->post(route('panel.hatchery.broods.move', $brood), ['form_key' => $this->key(), 'kind' => 'sold', 'females' => '২', 'day' => '2026-12-10', 'amount' => '১,৫০০', 'pay' => 'now', 'payment_account_id' => $this->account('1010')])->assertSessionHasNoErrors();
        $this->assertSame([10, 150000], [Broods::heads($brood)['females'], $this->balance('1010')]);
        $this->from(route('panel.hatchery.broods.show', $brood))->post(route('panel.hatchery.broods.move', $brood), ['form_key' => $this->key(), 'kind' => 'dead', 'females' => '৫০', 'day' => '2026-12-10'])->assertSessionHasErrors('females');

        $this->post(route('panel.hatchery.rounds.store'), ['form_key' => $this->key(), 'hatch_brood_id' => $brood->id, 'day' => '২০২৬-১২-১১', 'females' => '৪', 'males' => '৪', 'injection' => 'পিজি', 'eggs' => '২.৫', 'eggs_unit' => 'kg', 'hours' => '১০.৫'])->assertSessionHasNoErrors()->assertRedirect();
        $run = HatchRun::query()->sole();
        $this->assertSame([2500, 'রুই (নদীর)'], [$run->eggs_gram, $run->species]);
        $this->post(route('panel.hatchery.costs.store', ['on' => 'round', 'of' => $run]), ['form_key' => $this->key(), 'source' => 'bought', 'kind' => 'hormone', 'name' => 'পিজি', 'cost' => '২,৫০০', 'day' => '2026-12-11', 'from_whom' => 'আলম স্টোর', 'pay' => 'now', 'payment_account_id' => $this->account('1010')])->assertSessionHasNoErrors()->assertRedirect(route('panel.hatchery.rounds.show', $run));
        $this->post(route('panel.hatchery.rounds.lot', $run), ['form_key' => $this->key(), 'qty' => '১.২', 'unit' => 'kg', 'day' => '2026-12-14'])->assertSessionHasNoErrors();
        $spawn = HatchLot::query()->sole();
        $this->assertSame(['spawn', 1200], [$spawn->stage, Lots::left($spawn)]);
        $this->get(route('panel.hatchery.rounds.show', $run))->assertOk()->assertSee('আলম স্টোর')->assertSee('১.২ কেজি')->assertSee('৳২,৫০০');

        $this->from(route('panel.hatchery.lots.show', $spawn))->post(route('panel.hatchery.lots.nurse', $spawn), ['form_key' => $this->key(), 'qty' => '২', 'unit' => 'kg', 'day' => '2026-12-15'])->assertSessionHasErrors('qty', null, 'nurse');
        $this->post(route('panel.hatchery.lots.nurse', $spawn), ['form_key' => $this->key(), 'qty' => '৪০০', 'unit' => 'gram', 'day' => '2026-12-15', 'place' => 'নার্সারি'])->assertSessionHasNoErrors();
        $fry = HatchLot::query()->where('stage', 'fry')->sole();
        $this->get(route('panel.hatchery.index'))->assertOk()->assertSee('এখনো গোনা হয়নি');
        $this->from(route('panel.hatchery.lots.show', $fry))->post(route('panel.hatchery.lots.counted', $fry), ['form_key' => $this->key(), 'day' => '2026-12-20'])->assertSessionHasErrors('kg', null, 'nurse');
        // "২.৫ কেজি, কেজিতে ৮০০টা".
        $this->post(route('panel.hatchery.lots.counted', $fry), ['form_key' => $this->key(), 'day' => '2026-12-20', 'kg' => '২.৫', 'per_kg' => '৮০০', 'size' => 'আঙুলে'])->assertSessionHasNoErrors();
        $this->assertSame(2000, Lots::left($fry));
        $this->post(route('panel.hatchery.lots.move', $fry), ['form_key' => $this->key(), 'kind' => 'dead', 'qty' => '৫০', 'unit' => 'piece', 'day' => '2026-12-21'])->assertSessionHasNoErrors();

        // The first row is empty; the refusal of the third stands at the third.
        $lines = [0 => ['lot_id' => '', 'qty' => '', 'unit' => 'gram', 'rate' => ''], 2 => ['lot_id' => $fry->id, 'qty' => '৯', 'unit' => 'thousand', 'rate' => '৯০০']];
        $to = ['form_key' => $this->key(), 'day' => '2026-12-21', 'pay' => 'part', 'paid' => '৫০০', 'party_name' => 'জামাল পোনা', 'payment_account_id' => $this->account('1010')];
        $this->from(route('panel.hatchery.sales.create'))->post(route('panel.hatchery.sales.store'), ['lines' => $lines] + $to)->assertSessionHasErrors('lines.2.qty');
        $this->get(route('panel.hatchery.sales.create'))->assertOk()->assertSee('আছে মাত্র ১,৯৫০টি');
        $lines[2]['qty'] = '১.৫';
        $lines[2]['free'] = '৭৫';
        $this->post(route('panel.hatchery.sales.store'), ['lines' => $lines] + $to)->assertSessionHasNoErrors()->assertRedirect();
        $sale = HatchSale::query()->sole();
        $this->assertSame([135000, 375, 85000], [$sale->total_paisa, Lots::left($fry), $sale->voucher->duePaisa()]);
        $this->get(route('panel.hatchery.sales.show', $sale))->assertOk()->assertSee('জামাল পোনা')->assertSee('৭৫টি ফাও')->assertSee('৳৮৫০');
        $this->get(route('panel.hatchery.sales.receipt', $sale))->assertOk()->assertSee('হাজার')->assertSee('জামাল পোনা');
        $this->post(route('panel.hatchery.sales.undo', $sale), ['reason' => 'ভুল লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame(1950, Lots::left($fry));
        $this->from(route('panel.hatchery.rounds.show', $run))->post(route('panel.hatchery.rounds.cancel', $run), ['reason' => 'ভুল লেখা হয়েছিল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.hatchery.rounds.finish', $run), ['finished_on' => '2026-12-21'])->assertSessionHasNoErrors();
        $this->assertSame('done', $run->refresh()->state);
        $this->assertStringNotContainsString('জামাল', AuditLog::query()->withoutGlobalScopes()->get()->filter(fn (AuditLog $l) => str_contains($l->toJson(), 'agri.fishery'))->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_every_page_link_and_form_in_both_languages(): void
    {
        $this->clockAt('2026-12-22 12:00');
        HatcheryDemo::fill($this->business, (string) $this->user->id);
        HatcheryDemo::fill($this->business, (string) $this->user->id);
        $this->assertSame([2, 2, 2], [HatchBrood::query()->count(), HatchRun::query()->count(), HatchSale::query()->count()]);
        $fry = HatchLot::query()->where('stage', 'fry')->sole();
        FromHatchery::take($this->business, $fry, 500, $this->cycle(), '2026-12-20', (string) $this->user->id, 40000);
        $this->feed();
        $run = HatchRun::query()->where('state', 'done')->sole();
        $names = [...DB::table('hatch_broods')->pluck('species')->all(), ...DB::table('hatch_costs')->pluck('name')->all(), 'হরমোন (নমুনা)', 'নমুনা টেকনিশিয়ান', 'নমুনা ঔষধের দোকান', 'নার্সারি ক্রেতা (নমুনা)', 'সার্কুলার ট্যাংক (নমুনা)', 'ব্রুড ট্যাংক (নমুনা)', 'নার্সারি (নমুনা)', 'নমুনা ব্যাচ', 'নমুনা নদী', 'ধানি', 'বড় পুকুর', 'শীতের চক্র', 'নমুনা', 'গমের ভুসি', $this->business->name, $this->user->name, 'কাতলা', 'আঙুলে', 'পাঙাশ', 'kg'];
        $starts = [route('panel.hatchery.index'), route('panel.hatchery.report'), route('panel.hatchery.rounds.show', $run), route('panel.hatchery.lots.show', $fry), route('panel.hatchery.sales.index'), route('panel.hatchery.sales.index', ['period' => 'this_year']), route('panel.hatchery.costs.create', ['on' => 'round', 'of' => $run, 'source' => 'stock']), route('panel.hatchery.costs.create', ['on' => 'round', 'of' => $run, 'source' => 'words'])];

        foreach (['bn', 'en'] as $lang) {
            $walk = $this->walkPages($starts, '#^/panel/hatchery(?!.*/receipt)#', $lang, $names, 120);
            $this->assertSame([], $walk['faults'], $lang);
            $this->assertGreaterThan(20, $walk['pages']);
        }
        foreach (['rounds', 'report', 'sales'] as $what) {
            $this->get(route('panel.hatchery.export', ['what' => $what, 'period' => 'this_year']))->assertOk();
        }
    }

    public function test_odd_values_never_break_a_page(): void
    {
        $run = $this->round();
        $spawn = $this->spawn($run);
        $fry = $this->fry($run);
        $this->feed();
        $this->assertSame([], $this->sendOddForms([
            route('panel.hatchery.index'), route('panel.hatchery.broods.create'), route('panel.hatchery.broods.show', $this->brood()), route('panel.hatchery.rounds.create'), route('panel.hatchery.rounds.show', $run), route('panel.hatchery.rounds.edit', $run),
            route('panel.hatchery.costs.create', ['on' => 'round', 'of' => $run]), route('panel.hatchery.costs.create', ['on' => 'round', 'of' => $run, 'source' => 'bought']), route('panel.hatchery.lots.show', $spawn), route('panel.hatchery.lots.show', $fry), route('panel.hatchery.sales.create'),
        ]));
    }

    public function test_staff_write_the_work_and_see_no_money(): void
    {
        $run = $this->round();
        $fry = $this->fry($run);
        $sale = $this->sell([['lot_id' => (string) $fry->id, 'qty' => '1', 'unit' => 'thousand', 'rate_paisa' => 77700]], ['party_name' => 'জামাল পোনা']);
        HatchCosts::write($run, ['form_key' => $this->key(), 'kind' => 'oxygen', 'source' => 'bought', 'day' => '2026-12-06', 'cost_paisa' => 81300, 'payment_account_id' => $this->account('1010')], (string) $this->user->id);
        $this->signInStaff($this->business, 'data_entry');
        foreach ([route('panel.hatchery.index'), route('panel.hatchery.rounds.show', $run), route('panel.hatchery.lots.show', $fry), route('panel.hatchery.report'), route('panel.hatchery.print', 'rounds')] as $url) {
            $page = $this->get($url)->assertOk();
            $page->assertDontSee('৳৭৭৭')->assertDontSee('৳৮১৩')->assertDontSee('জামাল পোনা');
        }
        $this->get(route('panel.hatchery.sales.index'))->assertForbidden();
        $this->get(route('panel.hatchery.print', 'sales'))->assertForbidden();
        $this->post(route('panel.hatchery.sales.undo', $sale), ['reason' => 'ভুল লেখা হয়েছিল'])->assertForbidden();
        $this->post(route('panel.hatchery.lots.undo', $fry), ['reason' => 'ভুল লেখা হয়েছিল'])->assertForbidden();
        $this->post(route('panel.hatchery.lots.move', $fry), ['form_key' => $this->key(), 'kind' => 'dead', 'qty' => '5', 'unit' => 'piece', 'day' => '2026-12-20'])->assertSessionHasNoErrors();
        $this->assertSame(8995, Lots::left($fry));
        // Buying touches the cash box: not his.
        $this->from(route('panel.hatchery.index'))->post(route('panel.hatchery.costs.store', ['on' => 'round', 'of' => $run]), ['form_key' => $this->key(), 'source' => 'bought', 'kind' => 'oxygen', 'cost' => '100', 'day' => '2026-12-12', 'pay' => 'now', 'payment_account_id' => $this->account('1010')])->assertSessionHasErrors('source');
        $brood = $this->brood();
        $this->post(route('panel.hatchery.broods.move', $brood), ['form_key' => $this->key(), 'kind' => 'sold', 'females' => '1', 'day' => '2026-12-10', 'amount' => '500', 'pay' => 'now', 'payment_account_id' => $this->account('1010')])->assertSessionHasNoErrors();
        $this->assertNull($brood->moves()->where('kind', 'sold')->sole()->voucher_id, 'the number goes down, no money is written');
    }

    public function test_another_farm_and_a_farm_without_the_module_get_nothing(): void
    {
        [$run, $brood] = [$this->round(), $this->brood()];
        $fry = $this->fry($run);
        $sale = $this->sell([['lot_id' => (string) $fry->id, 'qty' => '1', 'unit' => 'thousand', 'rate_paisa' => 100]]);
        $cost = HatchCosts::write($run, ['form_key' => $this->key(), 'kind' => 'medicine', 'source' => 'words', 'name' => 'লবণ', 'day' => '2026-12-06'], (string) $this->user->id);
        $move = $fry->moves()->where('kind', 'made')->sole();
        [, $other] = $this->owner('fish');
        $this->livestockOn($other);

        foreach ([route('panel.hatchery.rounds.show', $run), route('panel.hatchery.broods.show', $brood), route('panel.hatchery.lots.show', $fry), route('panel.hatchery.sales.show', $sale), route('panel.hatchery.sales.receipt', $sale), route('panel.hatchery.costs.create', ['on' => 'round', 'of' => $run])] as $url) {
            $this->get($url)->assertNotFound();
        }
        foreach ([route('panel.hatchery.costs.undo', $cost), route('panel.hatchery.lots.undo_move', $move), route('panel.hatchery.broods.undo', $brood->moves()->sole()), route('panel.hatchery.sales.undo', $sale)] as $url) {
            $this->post($url, ['reason' => 'ভুল লেখা হয়েছিল'])->assertNotFound();
        }
        $this->from(route('panel.hatchery.sales.create'))->post(route('panel.hatchery.sales.store'), ['form_key' => $this->key(), 'day' => '2026-12-21', 'pay' => 'now', 'lines' => [['lot_id' => $fry->id, 'qty' => '1', 'unit' => 'piece', 'rate' => '1']]])->assertSessionHasErrors('lines.0.lot_id');
        $this->owner('farm');
        $this->assertNotSame(200, $this->get(route('panel.hatchery.index'))->status());
    }
}
