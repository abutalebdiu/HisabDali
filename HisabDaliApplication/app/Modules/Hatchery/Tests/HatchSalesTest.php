<?php

namespace App\Modules\Hatchery\Tests;

use App\Models\Voucher;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Hatchery\Models\HatchSale;
use App\Modules\Hatchery\Support\FromHatchery;
use App\Modules\Hatchery\Support\HatchCosts;
use App\Modules\Hatchery\Support\HatchFigures;
use App\Modules\Hatchery\Support\HatchSales;
use App\Modules\Hatchery\Support\HatchWords;
use App\Modules\Hatchery\Support\Lots;
use App\Modules\LivestockBooks\Support\UnitMoney;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M85.05 Spawn and fry sold, and fry into own ponds. Added by hand (batch 47). */
class HatchSalesTest extends TestCase
{
    use HatchSetup, RefreshDatabase;

    private function me(): string
    {
        return (string) $this->user->id;
    }

    public function test_one_paper_over_two_rounds_is_one_voucher_with_each_round_on_its_lines(): void
    {
        [$a, $b] = [$this->round(), $this->round(['species' => 'কাতলা'])];
        [$spawn, $fry] = [$this->spawn($a), $this->fry($b)];
        // 250 g at ৳3, 3.5 thousand at ৳800 with 50 a thousand free, ৳100 of carriage.
        $sale = $this->sell([
            ['lot_id' => (string) $spawn->id, 'qty' => '250', 'unit' => 'gram', 'rate_paisa' => 300],
            ['lot_id' => (string) $fry->id, 'qty' => '3.5', 'unit' => 'thousand', 'rate_paisa' => 80000, 'free' => 175],
        ], ['party_name' => 'রহিম নার্সারি', 'pay' => 'part', 'paid_paisa' => 200000, 'carriage_paisa' => 10000]);

        $this->assertSame([355000, 1250, 6325], [$sale->total_paisa, Lots::left($spawn), Lots::left($fry)]);
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'livestock_sale')->count());
        $this->assertSame([-75000, -280000], [$this->balance('4985', null, (string) $a->operation_id), $this->balance('4985', null, (string) $b->operation_id)]);
        $this->assertSame([190000, 155000], [$this->balance('1010'), $this->balance('1100')]);
        // Carriage by worth, to the paisa.
        $this->assertSame([10000, 2113, 7887], [$this->balance('5200'), $this->balance('5200', null, (string) $a->operation_id), $this->balance('5200', null, (string) $b->operation_id)]);
        $this->assertSame('রেণু · রুই 250 গ্রাম; পোনা · কাতলা, ধানি 3.5 হাজার + 175টি ফাও', strtr(HatchWords::sale($sale->load('lines.lot'), 'bn'), array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9))));
        $this->assertSame(155000, HatchFigures::debtors($this->business)[0]['paisa']);
        $this->assertSame([], UnitMoney::of($this->business, null, '2026-12-31'), 'on the page of animals it is no money without a name');

        HatchSales::undo($sale, 'ভুল লেখা হয়েছিল', $this->me());
        $this->assertSame([1500, 10000, 0, 0, 0], [Lots::left($spawn), Lots::left($fry), $this->balance('4985'), $this->balance('5200'), $this->balance('1100')]);
        $this->assertSame('undone', $this->no(fn () => HatchSales::undo($sale, 'ভুল লেখা হয়েছিল', $this->me())));
    }

    public function test_a_sale_taken_back_on_the_page_of_the_voucher_gives_the_fish_back(): void
    {
        $spawn = $this->spawn();
        $sale = $this->sell([['lot_id' => (string) $spawn->id, 'qty' => '1.2', 'unit' => 'kg', 'rate_paisa' => 250000]]);
        $this->assertSame([300, 300000], [Lots::left($spawn), $this->balance('1010')]);
        Vouchers::reverse($sale->voucher, 'ভুল লেখা হয়েছিল', $this->me());
        $this->assertSame([1500, 0], [Lots::left($spawn), $this->balance('1010')]);
        $this->assertTrue($sale->refresh()->isUndone());
        $this->assertSame(1, DB::table('hatch_moves')->where('kind', 'sold')->whereNotNull('undone_at')->count());
    }

    public function test_refusals_and_the_same_form_twice(): void
    {
        [$spawn, $fry] = [$this->spawn(), $this->fry()];
        $line = fn (array $l = []) => [$l + ['lot_id' => (string) $spawn->id, 'qty' => '100', 'unit' => 'gram', 'rate_paisa' => 300]];
        $this->assertSame('short', $this->no(fn () => $this->sell($line(['qty' => '1501']))));
        // Two rows of one lot together are too much.
        $this->assertSame('short', $this->no(fn () => $this->sell([...$line(['qty' => '1000']), ...$line(['qty' => '600'])])));
        $this->assertSame('short', $this->no(fn () => $this->sell($line(['qty' => '1500', 'free' => 1]))));
        $this->assertSame('unit', $this->no(fn () => $this->sell($line(['unit' => 'thousand']))));
        $this->assertSame('whole', $this->no(fn () => $this->sell($line(['qty' => '0.5']))));
        $this->assertSame('whole', $this->no(fn () => $this->sell($line(['lot_id' => (string) $fry->id, 'unit' => 'hundred', 'qty' => '1.005']))));
        $this->assertSame('party', $this->no(fn () => $this->sell($line(), ['pay' => 'due'])));
        $this->assertSame('paid', $this->no(fn () => $this->sell($line(), ['pay' => 'part', 'paid_paisa' => 30001, 'party_name' => 'রহিম'])));
        $this->assertSame('account', $this->no(fn () => $this->sell($line(), ['payment_account_id' => null])));
        $this->assertSame('day_before', $this->no(fn () => $this->sell($line(), ['day' => '2026-12-07'])));
        $this->assertSame('lines', $this->no(fn () => $this->sell([])));
        [$other, $theirs] = $this->owner('fish');
        $this->assertSame('lot', $this->no(fn () => HatchSales::write($theirs, ['form_key' => $this->key(), 'day' => '2026-12-20', 'lines' => $line(), 'pay' => 'now'], (string) $other->id)));
        $this->assertSame([0, 1500, 0], [HatchSale::query()->withoutGlobalScopes()->count(), Lots::left($spawn), $this->balance('4985')], 'nothing half written');

        $key = $this->key();
        $first = $this->sell($line(), ['form_key' => $key]);
        $this->assertSame((string) $first->id, (string) $this->sell($line(), ['form_key' => $key])->id);
        $this->assertSame(1400, Lots::left($spawn));
        $this->assertSame('on_sale', $this->no(fn () => Lots::undoMove($spawn->moves()->where('kind', 'sold')->sole(), 'ভুল লেখা হয়েছিল', $this->me())));
    }

    public function test_fry_go_into_an_own_pond_without_money(): void
    {
        $fry = $this->fry();
        $spawn = $this->spawn();
        $cycle = $this->cycle();
        $options = FromHatchery::options($this->business);
        $this->assertSame([(string) $fry->id], array_keys($options), 'spawn is not offered');
        $this->assertSame([10000, 'রুই', 'ধানি'], [$options[(string) $fry->id]['left'], $options[(string) $fry->id]['species'], $options[(string) $fry->id]['size']]);

        $vouchers = Voucher::query()->count();
        $move = FromHatchery::take($this->business, (string) $fry->id, 4000, $cycle, '2026-12-20', $this->me(), 320000);
        $this->assertSame([6000, $vouchers], [Lots::left($fry), Voucher::query()->count()]);
        $of = FromHatchery::of($cycle);
        $this->assertSame([4000, 320000, (string) $fry->hatch_run_id], [$of[0]['pieces'], $of[0]['worth_paisa'], $of[0]['round_id']]);
        $this->assertCount(1, HatchFigures::cyclesOf($fry->run));
        $this->assertSame('in_cycle', $this->no(fn () => Lots::undoMove($move, 'ভুল লেখা হয়েছিল', $this->me())));
        $this->assertSame('short', $this->no(fn () => FromHatchery::take($this->business, (string) $fry->id, 6001, $cycle, '2026-12-20', $this->me())));
        $this->assertSame('fry_only', $this->no(fn () => FromHatchery::take($this->business, (string) $spawn->id, 1, $cycle, '2026-12-20', $this->me())));
        $this->assertSame('lot', $this->no(fn () => FromHatchery::take($this->business, $this->key(), 1, $cycle, '2026-12-20', $this->me())));

        FromHatchery::back($this->business, (string) $move->id, 'ভুল লেখা হয়েছিল', $this->me());
        FromHatchery::back($this->business, (string) $move->id, 'ভুল লেখা হয়েছিল', $this->me());
        $this->assertSame([10000, []], [Lots::left($fry), FromHatchery::of($cycle)]);
    }

    public function test_the_months_count_what_stands(): void
    {
        $run = $this->round();
        $spawn = $this->spawn($run);
        $fry = $this->fry($run, 5000);
        Lots::write($spawn, ['form_key' => $this->key(), 'kind' => 'dead', 'qty' => 100, 'day' => '2026-12-09'], $this->me());
        $this->sell([['lot_id' => (string) $spawn->id, 'qty' => '200', 'unit' => 'gram', 'rate_paisa' => 300], ['lot_id' => (string) $fry->id, 'qty' => '10', 'unit' => 'hundred', 'rate_paisa' => 9000, 'free' => 30]]);
        $gone = $this->sell([['lot_id' => (string) $fry->id, 'qty' => '10', 'unit' => 'piece', 'rate_paisa' => 100]]);
        HatchSales::undo($gone, 'ভুল লেখা হয়েছিল', $this->me());
        $m = HatchFigures::months($this->business, '2026-01-01', '2026-12-31');
        $this->assertSame(['2026-12'], array_keys($m));
        $this->assertSame([1, 1500, 200, 100, 5000, 1030, 30, 150000, 0], [$m['2026-12']['rounds'], $m['2026-12']['spawn_made'], $m['2026-12']['spawn_sold'], $m['2026-12']['spawn_dead'], $m['2026-12']['fry_made'], $m['2026-12']['fry_sold'], $m['2026-12']['fry_free'], $m['2026-12']['income'], $m['2026-12']['cost']]);
    }

    public function test_the_export_has_all_of_it_and_a_deleted_owner_leaves_no_words(): void
    {
        $run = $this->round(['by_whom' => 'সেলিম টেকনিশিয়ান', 'note' => 'গোপন কথা']);
        $fry = $this->fry($run);
        HatchCosts::write($run, ['form_key' => $this->key(), 'kind' => 'medicine', 'source' => 'words', 'name' => 'লবণ', 'from_whom' => 'আলম স্টোর', 'day' => '2026-12-06'], $this->me());
        $this->sell([['lot_id' => (string) $fry->id, 'qty' => '1', 'unit' => 'thousand', 'rate_paisa' => 80000]], ['note' => 'গোপন কথা']);
        $this->brood(['note' => 'গোপন কথা']);
        $sets = collect(ExportSets::business($this->business->refresh())['sets'])->keyBy('key');

        foreach (['hatch_broods' => 1, 'hatch_brood_moves' => 1, 'hatch_runs' => 1, 'hatch_costs' => 1, 'hatch_lots' => 1, 'hatch_moves' => 2, 'hatch_sales' => 1, 'hatch_sale_lines' => 1] as $table => $n) {
            $this->assertSame($n, ExportSets::count($sets[$table]), $table);
        }

        Lots::forget($this->me());
        $left = collect(['hatch_broods', 'hatch_runs', 'hatch_costs', 'hatch_sales'])->map(fn (string $t) => DB::table($t)->get()->toJson(JSON_UNESCAPED_UNICODE))->implode('');
        $this->assertStringNotContainsString('গোপন', $left);
        $this->assertStringNotContainsString('সেলিম', $left);
        $this->assertStringNotContainsString('আলম', $left);
        $this->assertStringContainsString('80000', $left, 'the figures stay in the books');
    }
}
