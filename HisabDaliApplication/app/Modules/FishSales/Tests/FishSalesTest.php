<?php

namespace App\Modules\FishSales\Tests;

use App\Models\Voucher;
use App\Modules\FishArots\Models\FishArot;
use App\Modules\FishSales\Models\FishSale;
use App\Modules\FishSales\Models\FishSaleSlip;
use App\Modules\FishSales\Support\Caught;
use App\Modules\FishSales\Support\FishSaleReport;
use App\Modules\FishSales\Support\FishSales;
use App\Modules\FishSales\Support\HarvestCosts;
use App\Modules\FishSales\Support\Parts;
use App\Modules\FishSales\Support\Slips;
use App\Modules\Livestock\Support\Batches;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M85.04 Harvests, slips and their money. Added by hand (batch 47). */
class FishSalesTest extends TestCase
{
    use FishSaleSetup;
    use RefreshDatabase;

    public function test_shares_are_exact_and_never_above_the_price(): void
    {
        $this->assertSame([34, 33, 33], array_values(Parts::split(100, [1, 1, 1])));
        $this->assertSame([[0, 0], [7, 0]], [Parts::split(0, [5, 5]), Parts::split(7, [3, 0])]);

        foreach ([[1, 1, 999], [3, 5, 7], [0, 1, 1]] as $amounts) {
            $all = array_sum($amounts);
            $out = Parts::out(['commission' => intdiv($all, 3), 'ice' => intdiv($all, 3), 'paid' => $all - 2 * intdiv($all, 3)], $amounts);
            $this->assertSame($amounts, array_map(array_sum(...), $out));
            $this->assertGreaterThanOrEqual(0, min(array_merge(...array_map(array_values(...), $out))));
        }
    }

    public function test_fish_sent_to_an_arot_leave_the_pond_now_and_the_slip_brings_the_money(): void
    {
        $a = $this->cycle();
        $b = $this->cycle($this->pond('ছোট পুকুর'));
        $sale = $this->harvest('arot', [$this->fish($a, 'রুই', '60', ['pieces' => 50, 'grade' => 'বড়']), $this->fish($b, 'কাতলা', '40', ['pieces' => 20])], ['crates' => 5, 'costs' => ['labour' => 100001, 'carriage' => 5000], 'cost_account_id' => $this->account('1010')]);

        $this->assertSame([FishSale::SENT, 1, 350, 380, 0], [$sale->state, $sale->serial, Heads::of($a)->alive, Heads::of($b)->alive, LivestockTrade::query()->count()]);
        $this->assertSame([0, 0, -105001], [$this->balance('4985'), $this->balance('1100'), $this->balance('1010')]);
        // Costs by kilos: 60 to 40.
        $this->assertSame([60001, 40000, 5000], [$this->balance('5140', null, $a->operation_id), $this->balance('5140', null, $b->operation_id), $this->balance('5200')]);
        $this->assertNull(FishArot::query()->sole()->commission_pct);

        $slip = $this->slip($sale, [['kg' => '58', 'rate_paisa' => 25000, 'rate_by' => 'kg'], ['kg' => '39.5', 'rate_paisa' => 1200000, 'rate_by' => 'maund']], ['commission_pct' => '3.5', 'kept' => ['ice' => 10000, 'toll' => 5001], 'pay' => 'part', 'paid_paisa' => 1000000]);
        // 58 × 250 = 14,500; 39.5 × 300 = 11,850. 3.5% of 26,350 = 922.25.
        $this->assertSame([2635000, 92225, 15001, 1527774], [$slip->total_paisa, $slip->commission_paisa, $slip->kept_paisa, $slip->duePaisa()]);
        $this->assertSame([-1450000, -1185000], [$this->balance('4985', null, $a->operation_id), $this->balance('4985', null, $b->operation_id)]);
        $this->assertSame([92225, 5000 + 15001, 1527774, 1000000 - 105001], [$this->balance('5290'), $this->balance('5200'), $this->balance('1100'), $this->balance('1010')]);
        $this->assertSame([FishSale::SOLD, 350, 2], [$sale->fresh()->state, Heads::of($a)->alive, LivestockTrade::query()->count()]);
        $this->assertSame([2.0, 0.5], array_values(Slips::left($sale->fresh())));

        $caught = Caught::of($this->business, [(string) $a->id, (string) $b->id, (string) Str::uuid()]);
        $this->assertSame([60.0, 50, 1450000, 2.0, false], [$caught[$a->id]['kilos'], $caught[$a->id]['pieces'], $caught[$a->id]['paisa'], $caught[$a->id]['lost_kg'], $caught[$a->id]['estimated']]);
        $this->assertSame([92225, 15001, 105001], [$caught[$a->id]['commission'] + $caught[$b->id]['commission'], $caught[$a->id]['kept'] + $caught[$b->id]['kept'], $caught[$a->id]['costs'] + $caught[$b->id]['costs']]);
        $this->assertSame(['রুই'], array_column($caught[$a->id]['kinds'], 'name'));

        // The slip was wrong: the fish stay sent. Then all of it.
        Slips::undo($slip, 'দর ভুল লেখা হয়েছে', (string) $this->user->id);
        $this->assertSame([FishSale::SENT, 0, 0, 350], [$sale->fresh()->state, $this->balance('4985'), $this->balance('1100'), Heads::of($a)->alive]);
        FishSales::undo($sale->fresh(), 'মাছ আসলে যায়নি', (string) $this->user->id);
        $this->assertSame([400, 400, 0, 0, 0], [Heads::of($a)->alive, Heads::of($b)->alive, $this->balance('5140'), $this->balance('5200'), $this->balance('1010')]);
        $this->assertSame('undone', $this->no(fn () => FishSales::undo($sale->fresh(), 'আবার বাতিল', (string) $this->user->id)));
        $this->assertSame(0.0, Caught::of($this->business, [(string) $a->id])[$a->id]['kilos']);
    }

    public function test_several_slips_for_one_harvest_and_what_a_slip_may_not_say(): void
    {
        $a = $this->cycle();
        $sale = $this->harvest('arot', [$this->fish($a, 'রুই', '60', ['pieces' => 50]), $this->fish($a, 'কাতলা', '40', ['pieces' => 20])]);
        $row = ['kg' => '30', 'rate_paisa' => 20000, 'rate_by' => 'kg'];

        $this->assertSame('before_sent', $this->no(fn () => $this->slip($sale, [$row], ['sold_on' => '2026-12-19'])));
        $this->assertSame('nothing', $this->no(fn () => $this->slip($sale, [['kg' => '0']])));
        $this->assertSame('amount', $this->no(fn () => $this->slip($sale, [['kg' => '10']])));
        $this->assertSame('both', $this->no(fn () => $this->slip($sale, [$row], ['total_paisa' => 500000])));
        $this->assertSame('kept', $this->no(fn () => $this->slip($sale, [$row], ['commission_paisa' => 500000, 'kept' => ['ice' => 100001]])));
        $this->assertSame('paid', $this->no(fn () => $this->slip($sale, [$row], ['commission_paisa' => 100000, 'pay' => 'part', 'paid_paisa' => 500001])));
        $this->assertSame('account', $this->no(fn () => $this->slip($sale, [$row], ['pay' => 'now', 'payment_account_id' => null])));
        $this->assertSame('kg_more', $this->no(fn () => $this->slip($sale, [['kg' => '101'] + $row])));

        $key = (string) Str::uuid();
        $first = $this->slip($sale, [$row], ['last' => false, 'form_key' => $key]);
        $this->assertTrue($first->is($this->slip($sale, [$row], ['last' => false, 'form_key' => $key])));
        $this->assertSame([FishSale::SENT, 30.0, 40.0], [$sale->fresh()->state, ...array_values(Slips::left($sale->fresh()))]);
        $this->assertSame(['kg_more', 70.0], [$this->no(fn () => $this->slip($sale, [['kg' => '71'] + $row])), Caught::of($this->business, [(string) $a->id])[$a->id]['sent_kg']]);

        // Only one sum on the paper: shared by kilos, exact.
        $second = $this->slip($sale, [['kg' => '29'], ['kg' => '40']], ['total_paisa' => 1000000, 'pay' => 'now']);
        $this->assertSame([420290, 579710], $second->rows()->orderBy('amount_paisa')->pluck('amount_paisa')->all());
        $this->assertSame([FishSale::SOLD, 600000, 1000000, 'closed'], [$sale->fresh()->state, $this->balance('1100'), $this->balance('1010'), $this->no(fn () => $this->slip($sale, [$row]))]);

        // One sale of a slip is taken back on the page of vouchers: the harvest waits for a slip again.
        Vouchers::reverse($second->trades()->first()->trade->voucher, 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
        $this->assertSame([FishSale::SENT, 1, 0, 330], [$sale->fresh()->state, FishSaleSlip::query()->standing()->count(), $this->balance('1010'), Heads::of($a)->alive]);
        FishSales::undo($sale->fresh(), 'পুরোটাই ভুল ছিল', (string) $this->user->id);
        $this->assertSame([400, 0, 0], [Heads::of($a)->alive, $this->balance('1100'), LivestockTrade::query()->standing()->count()]);
    }

    public function test_one_sale_taken_back_elsewhere_takes_the_whole_paper_with_it(): void
    {
        $a = $this->cycle();
        $b = $this->cycle($this->pond('ছোট পুকুর'));
        $rows = [$this->fish($a, 'রুই', '10', ['pieces' => 10, 'rate_paisa' => 30000]), $this->fish($b, 'রুই', '5', ['pieces' => 5, 'amount_paisa' => 100000])];
        $sale = $this->harvest('wholesale', $rows, ['party_name' => 'মতিন পাইকার', 'pay' => 'part', 'paid_paisa' => 100000, 'costs' => ['net' => 3000], 'cost_account_id' => $this->account('1010')]);
        $this->assertSame([-400000, 300000, 97000, 390, 395], [$this->balance('4985'), $this->balance('1100'), $this->balance('1010'), Heads::of($a)->alive, Heads::of($b)->alive]);

        $trade = LivestockTrade::query()->where('livestock_batch_id', $b->id)->sole();
        Trades::undo($trade, 'ভুল পুকুর লেখা হয়েছে', (string) $this->user->id);
        $this->assertTrue($sale->fresh()->isUndone());
        $this->assertSame([0, 0, 0, 0, 400, 400], [$this->balance('4985'), $this->balance('1100'), $this->balance('1010'), $this->balance('5290'), Heads::of($a)->alive, Heads::of($b)->alive]);
        $this->assertSame(0, Voucher::query()->where('status', 'posted')->count());
    }

    public function test_sold_by_hand_eaten_and_given(): void
    {
        $a = $this->cycle();
        $this->assertSame('party', $this->no(fn () => $this->harvest('wholesale', [$this->fish($a, 'রুই', '10', ['rate_paisa' => 100])], ['pay' => 'due'])));
        $this->assertSame('amount', $this->no(fn () => $this->harvest('retail', [$this->fish($a, 'রুই', '10')])));
        $this->assertSame('rows', $this->no(fn () => $this->harvest('retail', [])));
        $this->assertSame('arot', $this->no(fn () => $this->harvest('arot', [$this->fish($a, 'রুই', '10')], ['party_name' => ''])));
        $this->assertSame('cost_account', $this->no(fn () => $this->harvest('given', [$this->fish($a, 'রুই', '10')], ['costs' => ['net' => 100]])));
        $this->assertSame(0, FishSale::query()->count());

        $retail = $this->harvest('retail', [$this->fish($a, 'রুই', '2.5', ['pieces' => 3, 'rate_paisa' => 28000])], ['pay' => 'due', 'party_name' => 'কেউ না']);
        $this->assertSame([70000, 0, null, 70000], [$this->balance('1010'), $this->balance('1100'), $retail->party_id, $retail->slips()->sole()->paid_paisa]);
        $this->harvest('home', [$this->fish($a, 'কাতলা', '2', ['pieces' => 2, 'amount_paisa' => 50000])]);
        $this->harvest('home', [$this->fish($a, 'কাতলা', '1', ['pieces' => 1])]);
        $this->harvest('given', [$this->fish($a, 'কাতলা', '3', ['pieces' => 3, 'amount_paisa' => 99])]);
        $heads = Heads::of($a);
        $this->assertSame([391, 3, 3, 3, 50000, -120000], [$heads->alive, $heads->sold, $heads->home, $heads->given, $this->balance('3020'), $this->balance('4985')]);
        $caught = Caught::of($this->business, [(string) $a->id])[$a->id];
        $this->assertSame([8.5, 9, 70000], [$caught['kilos'], $caught['pieces'], $caught['paisa']]);
        $this->assertSame([1, 2, 3, 4], FishSale::query()->orderBy('serial')->pluck('serial')->all());
    }

    public function test_pieces_nobody_counted_come_from_the_sample_weight(): void
    {
        $a = $this->cycle();
        $sale = $this->harvest('arot', [$this->fish($a, 'রুই', '30')]);
        $this->assertSame([null, false, 400, 30.0], [$sale->rows()->sole()->pieces, $sale->rows()->sole()->pieces_estimated, Heads::of($a)->alive, Heads::of($a)->alive === 400 ? 30.0 : 0.0]);

        $kind = (string) $a->kinds()->where('name', 'রুই')->value('id');
        $this->record($a, 'weight', ['qty' => '0.5', 'sample' => 10, 'kind_id' => $kind, 'done_on' => '2026-12-19']);
        $row = $this->harvest('arot', [$this->fish($a, 'রুই', '30')])->rows()->sole();
        $this->assertSame([60, true, 340], [$row->pieces, $row->pieces_estimated, Heads::of($a)->alive]);
        $this->assertTrue(Caught::of($this->business, [(string) $a->id])[$a->id]['estimated']);

        // More came out than was thought: the estimate stops at what is there, a number typed by hand asks.
        $this->assertSame('pieces', $this->no(fn () => $this->harvest('arot', [$this->fish($a, 'রুই', '30', ['pieces' => 241])])));
        $row = $this->harvest('arot', [$this->fish($a, 'রুই', '130', ['pieces' => 260])], ['more_ok' => true])->rows()->sole();
        $this->assertSame([260, 100], [$row->pieces, Heads::of($a)->alive]);
        $this->assertSame([60, 100], [$this->harvest('arot', [$this->fish($a, 'রুই', '30')])->rows()->sole()->pieces, Heads::of($a)->alive]);

        // A mixed lot and a fish nobody stocked.
        $row = $this->harvest('home', [$this->fish($a, null, '4', ['pieces' => 9, 'other_name' => 'শোল'])])->rows()->sole();
        $this->assertSame(['শোল', null, 100], [$row->kind_name, $row->livestock_batch_kind_id, Heads::of($a)->alive]);
        $row = $this->harvest('home', [$this->fish($a, null, '4', ['pieces' => 9])])->rows()->sole();
        $this->assertSame([null, 91], [$row->kind_name, Heads::of($a)->alive]);
    }

    public function test_days_after_a_medicine_ask_once_for_a_reason(): void
    {
        $a = $this->cycle();
        $this->record($a, 'treatment', ['name' => 'পরীক্ষার ঔষধ', 'wait' => ['fish' => 5], 'done_on' => '2026-12-18']);
        $rows = [$this->fish($a, 'রুই', '10', ['pieces' => 10])];
        $this->assertSame('wait', $this->no(fn () => $this->harvest('arot', $rows)));
        $this->assertSame('wait_reason', $this->no(fn () => $this->harvest('arot', $rows, ['wait_ok' => true, 'wait_reason' => 'x'])));
        $sale = $this->harvest('arot', $rows, ['wait_ok' => true, 'wait_reason' => 'পানি নষ্ট হয়ে যাচ্ছিল']);
        $this->assertSame(['2026-12-23', 'পানি নষ্ট হয়ে যাচ্ছিল'], [$sale->wait_until->toDateString(), $sale->wait_reason]);
        // The slip does not ask again.
        $this->assertSame(100000, $this->slip($sale, [['kg' => '10', 'rate_paisa' => 10000]])->total_paisa);
    }

    public function test_a_slip_may_come_after_the_cycle_is_over(): void
    {
        $a = $this->cycle();
        $sale = $this->harvest('arot', [$this->fish($a, 'রুই', '100', ['pieces' => 300]), $this->fish($a, 'কাতলা', '50', ['pieces' => 100])]);
        Batches::finish($a->fresh(['operation', 'unit.asset']), '2026-12-20', null, (string) $this->user->id);
        $slip = $this->slip($sale, [['kg' => '100', 'rate_paisa' => 20000], ['kg' => '50', 'rate_paisa' => 30000]]);
        $this->assertSame(-3500000, $this->balance('4985', null, $a->operation_id));

        // The money can go back; the fish only when the cycle is open again.
        try {
            FishSales::undo($sale->fresh(), 'ভুল লেখা হয়েছে', (string) $this->user->id);
            $this->fail('A cycle that is over takes no fish back.');
        } catch (LivestockException $e) {
            $this->assertSame('batch_closed', $e->reason);
        }

        $this->assertSame([false, false, -3500000], [$sale->fresh()->isUndone(), $slip->fresh()->isUndone(), $this->balance('4985')]);
        Slips::undo($slip->fresh(), 'দর ভুল লেখা হয়েছে', (string) $this->user->id);
        $this->assertSame(0, $this->balance('4985'));
    }

    /** Batch 48: the net and the labour of the last harvest are often paid when the cycle is over. */
    public function test_costs_of_a_harvest_may_be_written_after_the_cycle_is_over(): void
    {
        $a = $this->cycle();
        $sale = $this->harvest('arot', [$this->fish($a, 'রুই', '10', ['pieces' => 10])]);
        \App\Modules\Livestock\Support\Batches::finish($a, '2026-12-20', 'সব ধরা হয়েছে', (string) $this->user->id);
        HarvestCosts::write($this->business, $sale, ['form_key' => (string) Str::uuid(), 'day' => '2026-12-21', 'parts' => ['net' => 5000], 'account_id' => $this->account('1010')], (string) $this->user->id);
        $this->assertSame([5000, false], [Caught::of($this->business, [(string) $a->id])[$a->id]['costs'], $a->refresh()->runsNow()]);
        HarvestCosts::release($sale, 'ভুল করে লেখা হয়েছিল', (string) $this->user->id);
        $this->assertSame(0, $this->balance('1010'));
    }

    public function test_a_form_sent_twice_ponds_of_others_and_costs_put_right(): void
    {
        $a = $this->cycle();
        $key = (string) Str::uuid();
        $data = ['form_key' => $key, 'costs' => ['net' => 5000], 'cost_account_id' => $this->account('1010')];
        $one = $this->harvest('arot', [$this->fish($a, 'রুই', '10', ['pieces' => 10])], $data);
        $this->assertTrue($one->is($this->harvest('arot', [$this->fish($a, 'রুই', '10', ['pieces' => 10])], $data)));
        $this->assertSame([390, 5000], [Heads::of($a)->alive, $this->balance('5290')]);
        $cost = ['form_key' => (string) Str::uuid(), 'day' => '2026-12-21', 'parts' => ['carriage' => 70000], 'account_id' => $this->account('1010')];
        HarvestCosts::write($this->business, $one, $cost, (string) $this->user->id);
        HarvestCosts::write($this->business, $one, $cost, (string) $this->user->id);
        $this->assertSame([70000, 2], [$this->balance('5200'), count(HarvestCosts::standing([(string) $one->id]))]);
        $this->assertSame('batch', $this->no(fn () => $this->harvest('arot', [['batch_id' => (string) Str::uuid(), 'kg' => '1']])));
        $this->assertSame('kind', $this->no(fn () => $this->harvest('arot', [['batch_id' => (string) $a->id, 'kind_id' => (string) Str::uuid(), 'kg' => '1']])));

        // One cost taken back on the page of expenses counts no more, and the harvest can still go back.
        Vouchers::reverse(HarvestCosts::standing([(string) $one->id])[0]['voucher'], 'ভুল করে লেখা হয়েছে', (string) $this->user->id);
        $this->assertSame(70000, Caught::of($this->business, [(string) $a->id])[$a->id]['costs']);
        FishSales::undo($one->fresh(), 'মাছ আসলে যায়নি', (string) $this->user->id);
        $this->assertSame([0, 400], [$this->balance('1010'), Heads::of($a)->alive]);
    }

    public function test_the_report_adds_up_whichever_way_it_is_looked_at(): void
    {
        $a = $this->cycle();
        $b = $this->cycle($this->pond('ছোট পুকুর'));
        $sale = $this->harvest('arot', [$this->fish($a, 'রুই', '60', ['pieces' => 50]), $this->fish($b, 'কাতলা', '40', ['pieces' => 20])]);
        $this->slip($sale, [['kg' => '58', 'rate_paisa' => 25000], ['kg' => '40', 'rate_paisa' => 30000]], ['commission_paisa' => 100001, 'kept' => ['other' => 7], 'pay' => 'part', 'paid_paisa' => 500000]);
        $this->harvest('retail', [$this->fish($a, 'রুই', '2', ['pieces' => 2, 'rate_paisa' => 30000])]);
        $this->harvest('home', [$this->fish($a, 'রুই', '1', ['pieces' => 1])]);
        $this->harvest('arot', [$this->fish($a, 'রুই', '7', ['pieces' => 7])]);

        foreach (FishSaleReport::BY as $by) {
            $r = FishSaleReport::make($this->business, '2026-12-01', '2026-12-31', $by, true);
            $this->assertSame([100.0, 2710000, 100001, 7, 2609992, 560000, 27100], array_values(array_intersect_key($r['sum'], array_flip(['kg', 'total', 'commission', 'kept', 'net', 'paid']))) + [6 => $r['sum']['rate']]);
            $this->assertSame([7.0, 2.0, 1.0], [$r['waiting_kg'], $r['lost_kg'], $r['own_kg']]);
        }

        $this->assertSame(['রুই' => 1510000, 'কাতলা' => 1200000], array_column(FishSaleReport::make($this->business, '2026-12-01', '2026-12-31', 'kind')['rows'], 'total', 'name'));
        $this->assertSame(['হারুন আড়তদার' => 2049992, 'খুচরা, নাম নেই' => 0], array_column(FishSaleReport::make($this->business, '2026-12-01', '2026-12-31', 'buyer', true)['rows'], 'owed', 'name'));
        $this->assertSame(['বড় পুকুর', 'ছোট পুকুর'], array_column(FishSaleReport::make($this->business, '2026-12-01', '2026-12-31', 'pond')['rows'], 'name'));
    }
}
