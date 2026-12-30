<?php

namespace App\Modules\Hatchery\Tests;

use App\Models\Voucher;
use App\Modules\Hatchery\Models\HatchCost;
use App\Modules\Hatchery\Models\HatchLot;
use App\Modules\Hatchery\Models\HatchRun;
use App\Modules\Hatchery\Support\Broods;
use App\Modules\Hatchery\Support\HatchCosts;
use App\Modules\Hatchery\Support\HatchFigures;
use App\Modules\Hatchery\Support\Lots;
use App\Modules\Hatchery\Support\Rounds;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M85.05 Brood fish, rounds, what was used, spawn into fry. Added by hand (batch 47). */
class RoundsTest extends TestCase
{
    use HatchSetup, RefreshDatabase;

    private function me(): string
    {
        return (string) $this->user->id;
    }

    public function test_brood_fish_are_the_sum_of_their_moves(): void
    {
        $brood = $this->brood();
        $this->assertSame(['females' => 12, 'males' => 10], Broods::heads($brood));
        $w = fn (string $kind, int $f, int $m, array $more = []) => Broods::write($brood, $more + ['form_key' => $this->key(), 'kind' => $kind, 'females' => $f, 'males' => $m, 'day' => '2026-12-10'], $this->me());
        $w('more', 3, 0);
        $dead = $w('dead', 1, 2);
        $this->assertSame(['females' => 14, 'males' => 8], Broods::heads($brood));
        $this->assertSame('brood_short', $this->no(fn () => $w('dead', 0, 9)));
        $this->assertSame('heads', $this->no(fn () => $w('gone', 0, 0)));
        $this->assertSame('day_ahead', $this->no(fn () => $w('dead', 1, 0, ['day' => '2026-12-23'])));
        $this->assertSame('day_before', $this->no(fn () => $w('dead', 1, 0, ['day' => '2026-11-30'])));

        // Counted again: only the difference is written, and none when it fits.
        $count = $w('count', 13, 8);
        $this->assertSame([-1, 0], [$count->females, $count->males]);
        $this->assertNull($w('count', 13, 8));
        Broods::undo($dead, 'ভুল লেখা হয়েছিল', $this->me());
        $this->assertSame(['females' => 14, 'males' => 10], Broods::heads($brood));
        $this->assertSame('undone', $this->no(fn () => Broods::undo($dead, 'ভুল লেখা হয়েছিল', $this->me())));
        $this->assertSame('start', $this->no(fn () => Broods::undo($brood->moves()->where('kind', 'start')->sole(), 'ভুল লেখা হয়েছিল', $this->me())));
        $this->assertSame('still_here', $this->no(fn () => Broods::away($brood, true)));

        // The same form twice is one move.
        $key = $this->key();
        $w('dead', 1, 0, ['form_key' => $key]);
        $w('dead', 1, 0, ['form_key' => $key]);
        $this->assertSame(13, Broods::heads($brood)['females']);
    }

    public function test_brood_fish_sold_for_money_stand_on_their_pond_and_go_back_with_the_voucher(): void
    {
        $pond = $this->pond('ব্রুড ট্যাংক');
        $brood = $this->brood(['livestock_unit_id' => (string) $pond->id]);
        $move = Broods::write($brood, ['form_key' => $this->key(), 'kind' => 'sold', 'females' => 2, 'males' => 1, 'day' => '2026-12-15', 'amount_paisa' => 450000, 'party_name' => 'করিম হ্যাচারি', 'pay' => 'part', 'paid_paisa' => 200000, 'payment_account_id' => $this->account('1010')], $this->me());
        $this->assertSame(-450000, $this->balance('4985', (string) $pond->asset_id));
        $this->assertSame([200000, 250000], [$this->balance('1010'), $this->balance('1100')]);
        $this->assertSame(['females' => 10, 'males' => 9], Broods::heads($brood));

        // From the general page.
        Vouchers::reverse($move->voucher, 'ভুল লেখা হয়েছিল', $this->me());
        $this->assertSame(['females' => 12, 'males' => 10], Broods::heads($brood));
        $this->assertTrue($move->refresh()->isUndone());
        $this->assertSame(0, $this->balance('4985'));
    }

    public function test_a_round_is_an_operation_and_costs_stand_on_it(): void
    {
        $brood = $this->brood();
        $this->assertSame('brood_few', $this->no(fn () => $this->round(['hatch_brood_id' => (string) $brood->id, 'females' => 13])));
        $run = $this->round(['species' => null, 'hatch_brood_id' => (string) $brood->id, 'females' => 4, 'males' => 3]);
        $this->assertSame(['রুই', 'active', '2026-12-05'], [$run->species, $run->operation->status, $run->operation->starts_on->toDateString()]);
        $this->assertStringStartsWith('HY', $run->operation->code);
        $this->assertSame(['females' => 12, 'males' => 10], Broods::heads($brood), 'the brood fish stay');

        $item = $this->feed('পিজি হরমোন', '2', '1000');
        $own = HatchCosts::write($run, ['form_key' => $this->key(), 'kind' => 'hormone', 'source' => 'stock', 'day' => '2026-12-05', 'item_id' => (string) $item->id, 'qty' => '0.5', 'from_whom' => 'আলম ফিশ মেডিসিন'], $this->me());
        $this->assertSame([50000, 'পিজি হরমোন', 'hatch_use'], [$own->cost_paisa, $own->name, $own->voucher->voucher_type]);
        $this->assertSame(1.5, $this->stock($item));
        $this->assertSame(50000, $this->balance('5982', null, (string) $run->operation_id));

        $bought = HatchCosts::write($run, ['form_key' => $this->key(), 'kind' => 'oxygen', 'source' => 'bought', 'day' => '2026-12-06', 'cost_paisa' => 80000, 'pay' => 'due', 'party_name' => 'গ্যাস ঘর'], $this->me());
        $this->assertSame([80000, -80000], [$this->balance('5290', null, (string) $run->operation_id), $this->balance('2010')]);
        $this->assertNotNull($bought->party_id);
        $words = HatchCosts::write($run, ['form_key' => $this->key(), 'kind' => 'medicine', 'source' => 'words', 'name' => 'লবণ', 'day' => '2026-12-06'], $this->me());
        $this->assertNull($words->voucher_id);
        $this->assertSame(['cost' => 130000, 'income' => 0], HatchFigures::money([(string) $run->id => (string) $run->operation_id])[(string) $run->id]);

        $w = fn (array $d) => fn () => HatchCosts::write($run, $d + ['form_key' => $this->key(), 'kind' => 'medicine', 'day' => '2026-12-06'], $this->me());
        $this->assertSame('name', $this->no($w(['source' => 'words'])));
        $this->assertSame('cost', $this->no($w(['source' => 'bought'])));
        $this->assertSame('due_party', $this->no($w(['source' => 'bought', 'cost_paisa' => 100, 'pay' => 'due'])));
        $this->assertSame('account', $this->no($w(['source' => 'bought', 'cost_paisa' => 100])));
        $this->assertSame('item', $this->no($w(['source' => 'stock', 'item_id' => $this->key(), 'qty' => '1'])));

        // The voucher goes only with its line.
        try {
            Vouchers::reverse($own->voucher, 'ভুল লেখা হয়েছিল', $this->me());
            $this->fail('it went alone');
        } catch (VoucherException $e) {
            $this->assertSame(__('hatchery.errors.from_round'), $e->getMessage());
        }

        $this->assertSame('run_used', $this->no(fn () => Rounds::cancel($run, 'ভুল লেখা হয়েছিল')));
        foreach ([$own, $bought, $words] as $cost) {
            HatchCosts::undo($cost, 'ভুল লেখা হয়েছিল', $this->me());
        }
        $this->assertSame([2.0, 0, 0], [$this->stock($item), $this->balance('5982'), $this->balance('2010')]);
        $this->assertSame(0, Voucher::query()->whereIn('voucher_type', ['hatch_use', 'expense'])->where('status', 'posted')->count());
        Rounds::cancel($run, 'ভুল লেখা হয়েছিল');
        $this->assertSame('cancelled', $run->operation->refresh()->status);
        $this->assertSame('run_gone', $this->no($w(['source' => 'words', 'name' => 'লবণ'])));
        $this->assertSame('run_gone', $this->no(fn () => $this->spawn($run)));
    }

    public function test_the_feed_of_brood_fish_stands_on_their_pond(): void
    {
        $pond = $this->pond('ব্রুড পুকুর');
        $brood = $this->brood(['livestock_unit_id' => (string) $pond->id]);
        $item = $this->feed();
        HatchCosts::write($brood, ['form_key' => $this->key(), 'kind' => 'feed', 'source' => 'stock', 'day' => '2026-12-10', 'item_id' => (string) $item->id, 'qty' => '10'], $this->me());
        $this->assertSame(50000, $this->balance('5981', (string) $pond->asset_id));
        // Without a pond of the list it is a cost of the farm.
        HatchCosts::write($this->brood(['species' => 'কাতলা', 'place' => 'বাইরের চৌবাচ্চা']), ['form_key' => $this->key(), 'kind' => 'medicine', 'source' => 'bought', 'day' => '2026-12-10', 'cost_paisa' => 30000, 'payment_account_id' => $this->account('1010')], $this->me());
        $this->assertSame(30000, $this->balance('5982'));
        $months = HatchFigures::months($this->business, '2026-12-01', '2026-12-31');
        $this->assertSame([80000, 0], [$months['2026-12']['brood_cost'], $months['2026-12']['cost']]);
    }

    public function test_spawn_becomes_fry_and_nothing_goes_below_zero(): void
    {
        $run = $this->round();
        $spawn = $this->spawn($run);
        $fry = Lots::nurse($spawn, ['form_key' => $this->key(), 'qty' => 500, 'day' => '2026-12-09', 'place' => 'নার্সারি ১'], $this->me());
        $this->assertSame([1000, 0, true], [Lots::left($spawn), Lots::left($fry), Lots::here($this->business, 'fry')->sole()->getAttribute('nursing')]);
        $this->assertSame('short', $this->no(fn () => Lots::nurse($spawn, ['form_key' => $this->key(), 'qty' => 1001, 'day' => '2026-12-09'], $this->me())));
        $this->assertSame('spawn_only', $this->no(fn () => Lots::nurse($fry, ['form_key' => $this->key(), 'qty' => 1, 'day' => '2026-12-09'], $this->me())));
        $this->assertSame('fry_only', $this->no(fn () => Lots::counted($spawn, ['form_key' => $this->key(), 'pieces' => 1, 'day' => '2026-12-09'], $this->me())));

        Lots::counted($fry, ['form_key' => $this->key(), 'pieces' => 8000, 'day' => '2026-12-18', 'size' => 'ধানি', 'per_kg' => 2000], $this->me());
        $more = Lots::counted($fry, ['form_key' => $this->key(), 'pieces' => 1500, 'day' => '2026-12-19'], $this->me());
        $this->assertSame([9500, 'ধানি', 2000], [Lots::left($fry), $fry->refresh()->size, $fry->per_kg]);
        $dead = Lots::write($fry, ['form_key' => $this->key(), 'kind' => 'dead', 'qty' => 9000, 'day' => '2026-12-20'], $this->me());
        $this->assertSame('short_back', $this->no(fn () => Lots::undoMove($more, 'ভুল লেখা হয়েছিল', $this->me())));
        $this->assertSame('used', $this->no(fn () => Lots::undoLot($fry, 'ভুল লেখা হয়েছিল', $this->me())));
        $this->assertSame('used', $this->no(fn () => Lots::undoLot($spawn, 'ভুল লেখা হয়েছিল', $this->me())));
        Lots::undoMove($dead, 'ভুল লেখা হয়েছিল', $this->me());
        $this->assertSame(-100, Lots::write($fry, ['form_key' => $this->key(), 'kind' => 'count', 'qty' => 9400, 'day' => '2026-12-20'], $this->me())->qty);
        $this->assertNull(Lots::write($fry, ['form_key' => $this->key(), 'kind' => 'count', 'qty' => 9400, 'day' => '2026-12-20'], $this->me()));
        Lots::undoMove($fry->moves()->where('kind', 'count')->sole(), 'ভুল লেখা হয়েছিল', $this->me());

        // The nursing is taken back from the spawn: the fry never were.
        Lots::undoMove($spawn->moves()->where('kind', 'nursed')->sole(), 'ভুল লেখা হয়েছিল', $this->me());
        $this->assertSame([1500, 0], [Lots::left($spawn), Lots::left($fry)]);
        $this->assertTrue($fry->refresh()->isUndone());
        Lots::undoLot($spawn->refresh(), 'ভুল লেখা হয়েছিল', $this->me());
        $this->assertSame(0, Lots::here($this->business)->count());
        $this->assertSame('gone', $this->no(fn () => Lots::write($spawn, ['form_key' => $this->key(), 'kind' => 'dead', 'qty' => 1, 'day' => '2026-12-20'], $this->me())));
    }

    public function test_a_round_with_nothing_ends_with_a_word_and_can_be_opened_again(): void
    {
        $run = $this->round();
        $this->assertSame('finish_note', $this->no(fn () => Rounds::finish($run, '2026-12-07', null, $this->me())));
        $this->assertSame('day_before', $this->no(fn () => Rounds::finish($run, '2026-12-04', 'ডিম ফোটেনি', $this->me())));
        Rounds::finish($run, '2026-12-07', 'ডিম ফোটেনি', $this->me());
        $this->assertSame([HatchRun::DONE, 'completed'], [$run->state, $run->operation->refresh()->status]);
        $this->assertSame('run_not_running', $this->no(fn () => Rounds::finish($run, '2026-12-07', 'x', $this->me())));
        Rounds::reopen($run);
        $this->assertSame('active', $run->operation->refresh()->status);
        $this->spawn($run);
        Rounds::finish($run, '2026-12-09', null, $this->me());
        // Spawn that is left can still be sold after the round.
        $this->assertSame(1, Lots::here($this->business, HatchLot::SPAWN)->count());
        $this->assertSame(1, HatchCosts::write($run, ['form_key' => $this->key(), 'kind' => 'feed', 'source' => 'words', 'name' => 'কুসুম', 'day' => '2026-12-10'], $this->me())->where('source', HatchCost::WORDS)->count());
    }

    /** Batch 48: the gas or the light of a round is often paid when the round is over. */
    public function test_a_bill_for_a_round_that_is_over(): void
    {
        $run = $this->round();
        Rounds::finish($run, '2026-12-07', 'রেণু হয়নি', $this->me());
        $cost = HatchCosts::write($run->fresh(), ['form_key' => $this->key(), 'kind' => 'oxygen', 'source' => 'bought', 'day' => '2026-12-09', 'cost_paisa' => 80000, 'pay' => 'due', 'party_name' => 'গ্যাস ঘর'], $this->me());
        $this->assertSame([80000, false], [(int) $cost->cost_paisa, $run->fresh()->state === 'running']);
        HatchCosts::undo($cost, 'ভুল করে লেখা হয়েছিল', $this->me());
        $this->assertFalse($cost->fresh()->voucher->isPosted());
    }
}
