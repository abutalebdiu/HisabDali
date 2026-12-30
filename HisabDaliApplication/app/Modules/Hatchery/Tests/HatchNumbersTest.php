<?php

namespace App\Modules\Hatchery\Tests;

use App\Models\Voucher;
use App\Modules\FishCycles\Models\FishStocking;
use App\Modules\FishCycles\Support\Cycles;
use App\Modules\FishCycles\Support\Moves;
use App\Modules\FishPonds\Support\Ponds;
use App\Modules\Hatchery\Models\HatchCost;
use App\Modules\Hatchery\Support\Broods;
use App\Modules\Hatchery\Support\FromHatchery;
use App\Modules\Hatchery\Support\HatchCosts;
use App\Modules\Hatchery\Support\HatchFigures;
use App\Modules\Hatchery\Support\HatchSales;
use App\Modules\Hatchery\Support\Lots;
use App\Modules\Hatchery\Support\Rounds;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M85.05 The numbers of a hatchery with sums worked out by hand; all of it taken back leaves nothing. Added by hand (batch 47, review). */
class HatchNumbersTest extends TestCase
{
    use HatchSetup;
    use RefreshDatabase;

    private const WHY = 'ভুল লেখা হয়েছে';

    private function me(): string
    {
        return (string) $this->user->id;
    }

    /** @return array<string, int> what stands in the books */
    private function books(): array
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->groupBy('a.code', 'l.party_id', 'l.operation_id', 'l.asset_id')
            ->selectRaw("concat_ws('|', a.code, l.party_id, l.operation_id, l.asset_id) as k, (sum(l.debit) - sum(l.credit))::bigint as n")->havingRaw('sum(l.debit) <> sum(l.credit)')->orderBy('k')->pluck('n', 'k')->map(fn ($n) => (int) $n)->all();
    }

    /** @param array<string, mixed> $data */
    private function cost($of, array $data): HatchCost
    {
        return HatchCosts::write($of, $data + ['form_key' => $this->key(), 'kind' => 'oxygen', 'source' => 'bought', 'day' => '2026-12-09', 'pay' => 'now', 'payment_account_id' => $this->account('1010')], $this->me());
    }

    public function test_two_rounds_from_the_brood_fish_to_the_buyer_and_everything_back(): void
    {
        $hormone = $this->feed('হরমোন', '10', '333.33');
        $start = [$this->books(), $this->stock($hormone)];
        $tank = Ponds::create($this->business, ['form_key' => $this->key(), 'name' => 'ব্রুড ট্যাংক', 'size' => 5, 'size_unit' => 'decimal', 'use' => 'brood'], $this->me());
        $brood = $this->brood(['livestock_unit_id' => (string) $tank->id]);
        $one = $this->round(['hatch_brood_id' => (string) $brood->id, 'females' => 5, 'males' => 4]);
        $two = $this->round(['species' => 'কাতলা']);
        $this->cost($one, ['kind' => 'hormone', 'source' => 'stock', 'item_id' => (string) $hormone->id, 'store_id' => $this->store(), 'qty' => '1.5']);
        $this->cost($one, ['cost_paisa' => 70001]);
        $this->cost($two, ['kind' => 'labour', 'cost_paisa' => 30000, 'pay' => 'due', 'party_name' => 'মনির']);
        $this->cost($brood, ['kind' => 'feed', 'cost_paisa' => 12000]);

        $spawn = $this->spawn($one, 1500);
        $fry = Lots::nurse($spawn, ['form_key' => $this->key(), 'qty' => 1000, 'day' => '2026-12-09', 'pieces' => 50000, 'counted_on' => '2026-12-15', 'size' => 'ধানি', 'per_kg' => 2000], $this->me());
        $katla = $this->fry($two, 8000);
        $this->assertSame([500, 50000, 8000], [Lots::left($spawn), Lots::left($fry), Lots::left($katla)]);

        // 200 g at 3,000.33 a kilo; 12.5 thousand at 801 and 625 free; 3 hundred at 95.55; carriage by worth.
        $sale = $this->sell([['lot_id' => (string) $spawn->id, 'qty' => '200', 'unit' => 'gram', 'rate_paisa' => 301], ['lot_id' => (string) $fry->id, 'qty' => '12.5', 'unit' => 'thousand', 'rate_paisa' => 80100, 'free' => 625], ['lot_id' => (string) $katla->id, 'qty' => '3', 'unit' => 'hundred', 'rate_paisa' => 9555]],
            ['party_name' => 'করিম', 'pay' => 'part', 'paid_paisa' => 400001, 'carriage_paisa' => 10001]);
        $total = 60200 + 1001250 + 28665;
        $this->assertSame([$total, $total - 400001], [$sale->total_paisa, $this->balance('1100')]);
        $this->assertSame([300, 36875, 7700], [Lots::left($spawn), Lots::left($fry), Lots::left($katla)]);
        $money = HatchFigures::money(['a' => (string) $one->operation_id, 'b' => (string) $two->operation_id]);
        $this->assertSame([60200 + 1001250, 28665], [$money['a']['income'], $money['b']['income']]);
        $this->assertSame([50000 + 70001 + 30000 + 10001], [$money['a']['cost'] + $money['b']['cost']]);
        $costs = HatchCost::query()->whereNull('undone_at')->where('hatch_run_id', $one->id)->sum('cost_paisa');
        $this->assertSame(50000 + 70001, (int) $costs);

        // Into the own pond, on to another, and back.
        $pond = Ponds::create($this->business, ['form_key' => $this->key(), 'name' => 'নার্সারি', 'size' => 10, 'size_unit' => 'decimal'], $this->me());
        $cycle = Cycles::start($this->business, ['form_key' => $this->key(), 'unit_id' => (string) $pond->id, 'starts_on' => '2026-12-18', 'origin' => 'own', 'rows' => [['hatch_lot_id' => (string) $fry->id, 'heads' => 36875, 'dead' => 100, 'own_value_paisa' => 2000000], ['hatch_lot_id' => (string) $katla->id, 'heads' => 700]]], $this->me());
        $this->assertSame([0, 7000], [Lots::left($fry), Lots::left($katla)]);
        $of = collect(FromHatchery::of($cycle));
        $this->assertEqualsCanonicalizing([[36875, 2000000, (string) $one->id], [700, null, (string) $two->id]], $of->map(fn ($r) => [$r['pieces'], $r['worth_paisa'], $r['round_id']])->all());
        $this->assertSame('short', $this->no(fn () => Lots::write($fry, ['form_key' => $this->key(), 'kind' => 'dead', 'qty' => 1, 'day' => '2026-12-20'], $this->me())));
        $far = Ponds::create($this->business, ['form_key' => $this->key(), 'name' => 'চাষ', 'size' => 50, 'size_unit' => 'decimal'], $this->me());
        $kind = (string) $cycle->kinds()->where('name', 'রুই')->value('id');
        $move = Moves::write($cycle, ['form_key' => $this->key(), 'to_unit_id' => (string) $far->id, 'done_on' => '2026-12-20', 'rows' => [['kind_id' => $kind, 'heads' => 30000]]], $this->me());
        $this->assertNotNull($this->refused(fn () => Cycles::unstock(FishStocking::query()->sole(), self::WHY, $this->me())));
        $this->assertSame(0, Lots::left($fry));
        Moves::undo($move, self::WHY, $this->me());
        // The count of the nursery cannot go while its fry are sold.
        $this->assertNotNull($this->no(fn () => Lots::undoLot($fry, self::WHY, $this->me())));
        Cycles::cancel($cycle, self::WHY, $this->me());
        $this->assertSame([36875, 7700], [Lots::left($fry), Lots::left($katla)]);

        // Brood fish sold, more than there are refused.
        $this->assertSame('brood_short', $this->no(fn () => Broods::write($brood, ['form_key' => $this->key(), 'kind' => 'sold', 'females' => 13, 'males' => 0, 'day' => '2026-12-20', 'amount_paisa' => 100], $this->me())));
        Broods::write($brood, ['form_key' => $this->key(), 'kind' => 'sold', 'females' => 2, 'males' => 1, 'day' => '2026-12-20', 'amount_paisa' => 450001, 'pay' => 'now', 'payment_account_id' => $this->account('1010')], $this->me());
        $this->assertSame(['females' => 10, 'males' => 9], Broods::heads($brood));

        // A round that is over: its fry are still sold, and all goes back.
        Rounds::finish($one, '2026-12-16', null, $this->me());
        $late = $this->sell([['lot_id' => (string) $fry->id, 'qty' => '36875', 'unit' => 'piece', 'rate_paisa' => 75]]);
        $this->assertSame(36875 * 75, $late->total_paisa);
        $month = HatchFigures::months($this->business, '2026-12-01', '2026-12-31')['2026-12'];
        $this->assertSame([2, 1500, 1000, 200, 58000, 12500 + 300 + 36875 + 625, 625, 0], [$month['rounds'], $month['spawn_made'], $month['spawn_nursed'], $month['spawn_sold'], $month['fry_made'], $month['fry_sold'], $month['fry_free'], $month['fry_pond']]);
        $this->assertSame([160002, 12000, $total + $late->total_paisa, 450001], [$month['cost'], $month['brood_cost'], $month['income'], $month['brood_income']]);
        Vouchers::reverse($late->voucher, self::WHY, $this->me());
        $this->assertSame(36875, Lots::left($fry));
        Rounds::reopen($one);
        HatchSales::undo($sale, self::WHY, $this->me());
        Vouchers::reverse(Voucher::query()->where('voucher_type', 'livestock_sale')->where('status', 'posted')->sole(), self::WHY, $this->me());
        $this->assertSame(['females' => 12, 'males' => 10], Broods::heads($brood));
        HatchCost::query()->whereNull('undone_at')->get()->each(fn (HatchCost $c) => HatchCosts::undo($c, self::WHY, $this->me()));
        $this->assertSame('run_used', $this->no(fn () => Rounds::cancel($one, self::WHY)));
        foreach ([$fry, $spawn, $katla] as $lot) {
            Lots::undoLot($lot->refresh(), self::WHY, $this->me());
        }
        Rounds::cancel($one->refresh(), self::WHY);
        Rounds::cancel($two->refresh(), self::WHY);
        $this->assertSame($start, [$this->books(), $this->stock($hormone)]);
        $this->assertSame([], HatchFigures::made([(string) $one->id, (string) $two->id]));
    }

    /** Fry that came straight from a round and were counted once more: only the wrong count goes back. */
    public function test_one_wrong_count_of_fry_does_not_take_the_lot_with_it(): void
    {
        $fry = $this->fry(null, 5000);
        $more = Lots::counted($fry, ['form_key' => $this->key(), 'day' => '2026-12-11', 'pieces' => 700], $this->me());
        $this->assertSame(5700, Lots::left($fry));
        // The page has a button for the later count, and one for the whole lot.
        $page = (string) $this->get(route('panel.hatchery.lots.show', $fry))->assertOk()->getContent();
        $this->assertSame(1, substr_count($page, route('panel.hatchery.lots.undo_move', $more)));
        $this->assertStringNotContainsString(route('panel.hatchery.lots.undo_move', $fry->moves()->where('id', '<>', $more->id)->sole()), $page);
        Lots::undoMove($more, self::WHY, $this->me());
        $this->assertSame([5000, false], [Lots::left($fry), $fry->refresh()->isUndone()]);
        // The first one is the lot itself.
        Lots::undoMove($fry->moves()->standing()->sole(), self::WHY, $this->me());
        $this->assertTrue($fry->refresh()->isUndone());
    }
}
