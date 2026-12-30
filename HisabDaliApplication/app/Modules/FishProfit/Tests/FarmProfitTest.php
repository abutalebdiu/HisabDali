<?php

namespace App\Modules\FishProfit\Tests;

use App\Models\Voucher;
use App\Modules\FishCycles\Support\Cycles;
use App\Modules\FishPonds\Support\LeaseCost;
use App\Modules\FishProfit\Support\Counted;
use App\Modules\FishProfit\Support\FarmProfit;
use App\Modules\FishSales\Support\Slips;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\LivestockBooks\Support\UnitMoney;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M85.06 Cost, feed for a kilo and profit by cycle, with numbers worked out by hand. Added by hand (batch 48). */
class FarmProfitTest extends TestCase
{
    use ProfitSetup;
    use RefreshDatabase;

    public function test_a_finished_cycle_with_a_late_slip_and_costs_before_and_after(): void
    {
        $r = $this->cycleOf($this->farm()['one']);
        // Fry 3,000 + carriage 200; feed 5,000; medicine 100; lime 50; net 100 + labour 200 + commission 576 + ice 50.
        $this->assertSame(['fry' => 320000, 'feed' => 500000, 'medicine' => 10000, 'lime' => 5000, 'other' => 0, 'sell' => 92600], $r['parts']);
        $this->assertSame(['commission' => 57600, 'kept' => 5000, 'costs' => 30000], $r['off']);
        // Lease of 60 days at 10; lime 500 before and electricity 700 after.
        $this->assertSame([60000, 60, 0, 120000], [$r['extras']['lease']['paisa'], $r['extras']['lease']['days'], $r['extras']['lease']['empty_days'], $r['extras']['linked']['paisa']]);
        $this->assertSame(['2026-08-25', '2026-11-10'], array_column($r['extras']['linked']['lines'], 'day'));
        // 9,276 + 600 + 1,200 = 11,076; sold 96 × 200 = 19,200.
        $this->assertSame([1107600, 1920000, 812400, false, 60], [$r['cost'], $r['income'], $r['profit'], $r['running'], $r['days']]);
        // 110 kilos caught, 10 stocked: 150 kilos of feed for 100.
        $this->assertSame([110.0, 4.0, 10.0, 0.0, 100.0, 150.0, 1.5, false], [$r['kg']['caught'], $r['kg']['lost'], $r['kg']['own'], $r['kg']['water'], $r['kg']['growth'], $r['kg']['fed'], $r['fcr'], $r['guessed']]);
        // 11,076 / 110 = 100.69; 19,200 / 96 = 200; 8,124 / 110 = 73.85; / 33 decimals = 246.18; / 60 days = 135.40.
        $this->assertSame([10069, 20000, 7385, 24618, 13540], [$r['per_kg'], $r['price'], $r['left_kg'], $r['left_decimal'], $r['left_day']]);
        $this->assertSame([['name' => 'রুই', 'kg' => 110.0, 'share' => 100.0, 'paisa' => 1920000]], $r['kinds']);
    }

    public function test_fish_from_the_nursery_bring_their_part_of_the_cost(): void
    {
        $f = $this->farm();
        [$two, $nursery] = [$this->cycleOf($f['two']), $this->cycleOf($f['nursery'])];
        // Until 20 November the nursery cost 3,000; 1,000 of the 4,000 fish went: 750. Nobody weighed the rest, so by number.
        $this->assertSame([75000, 'heads', 1000, 4000, 300000], array_map(fn (string $k) => $two['moves']['in'][0][$k], ['paisa', 'by', 'part', 'whole', 'cost']));
        $this->assertSame([75000, 285000, 0], [$nursery['moved_out'], $nursery['cost'], $nursery['moved_in']]);
        // 750 + feed 1,500 + 33 days of lease 330; the pond was empty for 20 days before.
        $this->assertSame([258000, 33000, 33, 20000, 20], [$two['cost'], $two['extras']['lease']['paisa'], $two['extras']['lease']['days'], $two['extras']['lease']['empty_paisa'], $two['extras']['lease']['empty_days']]);
        // 1,000 fish of 50 grams, 20 kilos when they came: 30 kilos of feed for 30.
        $this->assertSame([50.0, 30.0, 1.0, true, 5160, null, null], [$two['kg']['water'], $two['kg']['growth'], $two['fcr'], $two['guessed'], $two['per_kg'], $two['left_kg'], $two['price']]);
        $this->assertSame(['kg' => 50.0, 'sale' => 500000, 'left' => 242000, 'even' => 5160], FarmProfit::ifSold($two, 10000));
        // Nobody weighed a fish of the nursery.
        $this->assertSame([null, 'water', null, 'water', null], [$nursery['fcr'], $nursery['need'], $nursery['per_kg'], $nursery['per_kg_need'], FarmProfit::ifSold($nursery, 10000)]);
        $this->assertSame(5000, $nursery['stocked']['fry_unknown']);
    }

    public function test_nothing_is_counted_twice_and_nothing_is_left_out(): void
    {
        $f = $this->farm();
        $farm = FarmProfit::of($this->business);
        // Cycles 9,276 + 1,500 + 3,600; said to be for a cycle 1,200; the lease paid 3,650 on the pond; 300 on no pond.
        $this->assertSame(['cycles' => ['cost' => 1437600, 'income' => 1920000], 'linked' => ['cost' => 120000, 'income' => 0], 'ponds' => ['cost' => 365000, 'income' => 0], 'hatchery' => ['cost' => 0, 'income' => 0], 'apart' => ['cost' => 30000, 'income' => 0]], $farm->books);
        $books = ProfitService::totals((string) $this->business->id, '2026-01-01', '2026-12-22');
        $this->assertSame([$books['expense'], $books['income']], [array_sum(array_column($farm->books, 'cost')), array_sum(array_column($farm->books, 'income'))]);

        // Each cycle by its own papers is what the books of animals say too.
        foreach (UnitMoney::of($this->business, null, '2026-12-22') as $key => $m) {
            str_starts_with($key, 'b-') && $this->assertSame([$m['cost'], $m['income']], [$farm->cycles[substr($key, 2)]['papers'], $farm->cycles[substr($key, 2)]['income']]);
        }

        // What one cycle gives the other gets; the lease of cycles and of empty days is the lease of all days.
        $this->assertSame(0, array_sum(array_column($farm->cycles, 'moved_in')) - array_sum(array_column($farm->cycles, 'moved_out')));
        $this->assertSame([['pond' => 'উত্তর পুকুর', 'paisa' => 20000, 'days' => 20]], $farm->empty);
        $this->assertSame(LeaseCost::perDay($f['one']->unit, '2026-09-01', '2026-12-22')['paisa'], 60000 + 33000 + 20000);
    }

    public function test_a_sale_taken_back_and_a_corrected_cost(): void
    {
        $f = $this->farm();
        Slips::undo($f['sale']->slips()->firstOrFail(), 'ভুল লেখা হয়েছে', $this->me());
        $r = $this->cycleOf($f['one']);
        // The kilos are at the arot again, without money: only net and labour stay with selling.
        $this->assertSame([0, 30000, 100.0, null, 1.5], [$r['income'], $r['parts']['sell'], $r['kg']['sent'], $r['price'], $r['fcr']]);

        // The cost of the net put right on the common page stays a cost of selling.
        $cost = DB::table('fish_sale_costs')->sole();
        $old = Voucher::query()->findOrFail($cost->voucher_id);
        Vouchers::correct($old, 'দাম ভুল ছিল', ...[...CategoryVouchers::build('expense', ['voucher_date' => '2026-10-29', 'operation_id' => $f['one']->operation_id, 'lines' => [['account_id' => $this->account('5290'), 'amount_paisa' => 45000]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 45000]]]), $this->me()]);
        $this->assertSame([45000, 0], [$this->cycleOf($f['one'])['parts']['sell'], $this->cycleOf($f['one'])['parts']['other']]);
        $farm = FarmProfit::of($this->business);
        $this->assertSame(ProfitService::totals((string) $this->business->id, '2026-01-01', '2026-12-22')['expense'], array_sum(array_column($farm->books, 'cost')));
    }

    public function test_weights_share_a_move_and_costs_go_on_with_the_fish(): void
    {
        $a = $this->began($this->water('ক', 10), '2026-11-01', [['name' => 'রুই', 'heads' => 1000, 'kg' => 10, 'amount_paisa' => 100000]]);
        $this->wrote($a, 'weight', '2026-11-15', ['qty' => 0.02, 'sample' => 30]);
        // 200 fish of 10 kilos; the other 800 weigh 16: 10 of 26 parts of ৳1,000 = 384.62.
        $b = $this->moved($a, $this->water('খ', 10), '2026-11-20', 200, 10);
        $this->fed($b, '2026-11-25', 5, 20000);
        // All of them go on, not weighed: 384.62 + 200.
        $c = $this->moved($b, $this->water('গ', 10), '2026-12-01', 200);
        $r = [$this->cycleOf($a), $this->cycleOf($b), $this->cycleOf($c)];
        $this->assertSame(['kg', 10000, 26000, 38462], array_map(fn (string $k) => $r[0]['moves']['out'][0][$k], ['by', 'part', 'whole', 'paisa']));
        $this->assertSame([61538, 0, 58462], array_column($r, 'cost'));
        // Nobody knows what the 200 fish weighed on 1 December.
        $this->assertSame(['no_feed', 'move_kg', 'no_feed'], array_column($r, 'need'));
        $this->assertSame('no_fish', $r[1]['per_kg_need']);
        // A bill dated later stays with the first pond.
        $this->pondCost($a->unit, '2026-12-10', 'power', 5000);
        $this->assertSame([66538, 58462], [$this->cycleOf($a)['cost'], $this->cycleOf($c)['cost']]);
    }

    public function test_what_is_not_known_is_said_and_not_filled_in(): void
    {
        // Nothing but fish that were there already, without a weight.
        $a = $this->began($this->water('ক', null), '2026-12-01', [['name' => 'রুই', 'heads' => 100]], ['origin' => 'had', 'before_paisa' => 400000]);
        $r = $this->cycleOf($a);
        $this->assertSame([400000, 'no_feed', null, 'water', null], [$r['cost'], $r['need'], $r['per_kg'], $r['per_kg_need'], $r['size']]);
        $this->fed($a, '2026-12-02', 10);
        $this->assertSame('water', $this->cycleOf($a)['need']);
        $this->wrote($a, 'weight', '2026-12-20', ['qty' => 0.5, 'sample' => 10]);
        $this->assertSame('had_kg', $this->cycleOf($a)['need']);
        // Weighed on the first day it is known: 100 × 0.6 = 60 kilos then, 50 now. They lost weight.
        $this->wrote($a, 'weight', '2026-12-01', ['qty' => 0.6, 'sample' => 10]);
        $r = $this->cycleOf($a);
        $this->assertSame(['no_growth', -10.0, null, 8000], [$r['need'], $r['kg']['growth'], $r['fcr'], $r['per_kg']]);

        // Feed with a price only.
        $b = $this->began($this->water('খ', 10), '2026-12-01', [['name' => 'কাতলা', 'kg' => 2, 'per_kg' => 100, 'amount_paisa' => 50000]]);
        CategoryVouchers::record($this->business, 'expense', ['voucher_date' => '2026-12-10', 'operation_id' => $b->operation_id, 'lines' => [['account_id' => (string) SystemAccounts::ensure($this->business, '5981')->getKey(), 'amount_paisa' => 30000]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 30000]]], $this->me());
        $this->assertSame(['feed_money', 30000], [$this->cycleOf($b)['need'], $this->cycleOf($b)['parts']['feed']]);
        // Bags nobody knows the kilos of.
        $this->fed($b, '2026-12-11', 5);
        $this->wrote($b, 'feed', '2026-12-12', ['name' => 'বস্তা', 'qty' => 1, 'unit' => 'bag', 'source' => 'none']);
        $this->assertSame('feed_unit', $this->cycleOf($b)['need']);
    }

    public function test_the_ticks_of_a_cycle(): void
    {
        $pond = $this->water('ক', 10);
        $batch = $this->began($pond, '2026-12-01', [['name' => 'রুই', 'heads' => 400, 'kg' => 4]], ['origin' => 'had', 'before_paisa' => 40000]);
        Cycles::stock($batch, ['form_key' => $this->k(), 'done_on' => '2026-12-03', 'origin' => 'own', 'rows' => [['name' => 'রুই', 'heads' => 600, 'kg' => 6, 'own_value_paisa' => 90000]]], $this->me());
        $r = $this->cycleOf($batch);
        // The worth of own fry is shown, and counted only when he wants it.
        $this->assertSame([40000, 90000, false, true], [$r['cost'], $r['extras']['own']['paisa'], $r['extras']['own']['on'], $r['extras']['before']['on']]);
        Counted::save($batch, ['lease' => true, 'linked' => true, 'before' => false, 'own' => true], $this->me());
        $this->assertSame(90000, $this->cycleOf($batch)['cost']);
        // Fish that go on take what is counted along: half of it.
        $next = $this->moved($batch, $this->water('খ', 10), '2026-12-10', 500, 5);
        $this->assertSame([45000, 45000], [$this->cycleOf($batch)['cost'], $this->cycleOf($next)['cost']]);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'agri.livestock.unit.profit_counted')->count());
    }
}
