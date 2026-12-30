<?php

namespace App\Modules\FishCycles\Tests;

use App\Models\Voucher;
use App\Modules\FishArots\Support\Arots;
use App\Modules\FishCycles\Models\FishStocking;
use App\Modules\FishCycles\Support\Cycles;
use App\Modules\FishCycles\Support\Moves;
use App\Modules\FishDaily\Support\BeforeFish;
use App\Modules\FishDaily\Support\Care;
use App\Modules\FishDaily\Support\DaySheet;
use App\Modules\FishDaily\Support\FishBook;
use App\Modules\FishDaily\Support\PondCosts;
use App\Modules\FishPonds\Models\FishLease;
use App\Modules\FishPonds\Support\LeaseCost;
use App\Modules\FishPonds\Support\Leases;
use App\Modules\FishSales\Models\FishSale;
use App\Modules\FishSales\Support\Caught;
use App\Modules\FishSales\Support\FishSales;
use App\Modules\FishSales\Support\Slips;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\Loans\Support\Loans;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SetOffs\Support\SetOffs;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M85 Money and numbers of a fish farm from the lease to the arot, with sums worked out by hand; all of it taken back leaves nothing. Added by hand (batch 47, review). */
class FishNumbersTest extends TestCase
{
    use FishSetup;
    use RefreshDatabase;

    private function me(): string
    {
        return (string) $this->user->id;
    }

    private function k(): string
    {
        return (string) Str::uuid();
    }

    /** What stands in the books, by heading, person, operation and asset. @return array<string, int> */
    private function books(): array
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->groupBy('a.code', 'l.party_id', 'l.operation_id', 'l.asset_id')
            ->selectRaw("concat_ws('|', a.code, l.party_id, l.operation_id, l.asset_id) as k, (sum(l.debit) - sum(l.credit))::bigint as n")->havingRaw('sum(l.debit) <> sum(l.credit)')->orderBy('k')->pluck('n', 'k')->map(fn ($n) => (int) $n)->all();
    }

    /** @param array<string, mixed> $data */
    private function lease(array $ponds, array $data = []): FishLease
    {
        return Leases::create($this->business, $data + ['form_key' => $this->k(), 'ponds' => array_map(fn ($p) => (string) $p->id, $ponds), 'party_name' => 'রমজান আলী', 'from_on' => '2026-01-01', 'to_on' => '2027-12-31', 'freq' => 'yearly', 'timing' => 'advance', 'amount_paisa' => 10000001, 'remind_days' => 30], $this->me());
    }

    /** @param array<string, mixed> $data */
    private function pay(FishLease $lease, int $paisa, array $data = []): Voucher
    {
        return Leases::pay($lease, $data + ['form_key' => $this->k(), 'day' => '2026-12-05', 'due' => '2026-01-01', 'amount_paisa' => $paisa, 'pay' => 'now', 'payment_account_id' => $this->account('1010')], $this->me());
    }

    /** @param list<array<string, mixed>> $rows @param array<string, mixed> $data */
    private function harvest(string $kind, array $rows, array $data = []): FishSale
    {
        return FishSales::write($this->business, $data + ['form_key' => $this->k(), 'kind' => $kind, 'done_on' => '2026-12-20', 'rows' => $rows, 'pay' => 'now', 'payment_account_id' => $this->account('1010')], $this->me());
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function row(LivestockBatch $b, string $kind, string $kg, array $more = []): array
    {
        return ['batch_id' => (string) $b->id, 'kind_id' => $this->kind($b, $kind), 'kg' => $kg] + $more;
    }

    public function test_the_lease_of_three_ponds(): void
    {
        $ponds = [$this->water('ক', 33), $this->water('খ', 66), $this->water('গ', 1)];
        $lease = $this->lease($ponds);
        $this->assertSame(10000001, (int) $lease->ponds->sum('amount_paisa'));
        $this->assertSame([100000, 3300001, 6600000], $lease->ponds->pluck('amount_paisa')->sort()->values()->all());
        $this->pay($lease, 3333333);
        $this->pay($lease, 3333333, ['pay' => 'due']);
        $this->pay($lease, 3333335);
        $this->assertSame('over', $this->fishRefusal(fn () => $this->pay($lease, 1)));
        $this->assertSame([10000001, -6666668, -3333333], [$this->balance('5170'), $this->balance('1010'), $this->balance('2010')]);

        // The money of the next year, paid early, and the ponds go back before that year begins: it is still seen.
        $this->pay($lease, 4000000, ['due' => '2027-01-01']);
        Leases::giveBack($lease, '2026-12-21', false, $this->me());
        $this->assertSame(14000001, array_sum(array_column(Leases::years($lease->refresh()), 'written')));

        foreach (Leases::vouchers($lease) as $v) {
            Leases::takeBack($lease, (string) $v->id, 'ভুল লেখা হয়েছে', $this->me());
        }

        $this->assertSame([], $this->books());
    }

    /** Three crore taka and more: paisa times paisa. */
    public function test_the_lease_of_a_very_big_gher_is_shared_too(): void
    {
        $lease = $this->lease([$this->water('ক', 3300), $this->water('খ', 6600)], ['amount_paisa' => 100_000_000_01]);
        $this->pay($lease, 100_000_000_01, ['pay' => 'due']);
        $this->assertSame(100_000_000_01, $this->balance('5170'));
        $this->assertSame($lease->ponds->pluck('amount_paisa')->sort()->values()->all(), $lease->ponds->map(fn ($p) => $this->balance('5170', (string) $p->unit->asset_id))->sort()->values()->all());
    }

    /** Stocked without a price: he is asked for it until it is written, once. */
    public function test_a_price_written_later_is_asked_for_only_once(): void
    {
        $batch = $this->stocked(null, ['rows' => [['name' => 'রুই', 'heads' => 100]]]);
        $asked = fn () => str_contains((string) $this->get(route('panel.fish_cycles.show', $batch))->assertOk()->getContent(), __('fish_cycles.show.no_price'));
        $this->assertTrue($asked());
        $form = ['form_key' => $this->k(), 'kind' => 'buy', 'done_on' => '2026-12-02', 'counted' => true, 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'lines' => [['kind_id' => $this->kind($batch, 'রুই'), 'heads' => 100, 'amount_paisa' => 30000]], 'what' => 'heads'];
        $trade = Trades::write($this->business, $batch, $form, $this->me());
        $this->assertSame([false, 100], [$asked(), Heads::of($batch)->alive]);
        Trades::undo($trade, 'ভুল লেখা হয়েছে', $this->me());
        $this->assertTrue($asked());
    }

    /** A sale on the common page of animals is caught fish too: the page of the cycle and its account to come know of it. */
    public function test_fish_sold_on_the_common_page_are_caught_too(): void
    {
        $a = $this->stocked();
        $id = (string) $a->id;
        $this->harvest('retail', [$this->row($a, 'রুই', '5', ['pieces' => 10, 'rate_paisa' => 20000])]);
        $sale = ['form_key' => $this->k(), 'kind' => 'sale', 'what' => 'heads', 'done_on' => '2026-12-20', 'party_name' => 'করিম', 'pay' => 'due', 'payment_account_id' => $this->account('1010'), 'commission_paisa' => 5000, 'transport_paisa' => 2500, 'lines' => [['kind_id' => $this->kind($a, 'রুই'), 'heads' => 40, 'qty' => '20.5', 'amount_paisa' => 400000]]];
        $trade = Trades::write($this->business, $a, $sale, $this->me());
        $c = Caught::of($this->business, [$id])[$id];
        $this->assertSame([25.5, 50, 500000, 5000, 2500], [$c['kilos'], $c['pieces'], $c['paisa'], $c['commission'], $c['costs']]);
        $this->assertSame([25.5, 50, 500000], array_values(array_intersect_key($c['kinds'][$this->kind($a, 'রুই')], ['kilos' => 1, 'pieces' => 1, 'paisa' => 1])));
        $this->assertSame($c['paisa'], -$this->balance('4985', operation: (string) $a->operation_id));
        Trades::undo($trade, 'ভুল লেখা হয়েছে', $this->me());
        $this->assertSame([5.0, 10, 100000, 0, 0], array_values(array_intersect_key(Caught::of($this->business, [$id])[$id], ['kilos' => 1, 'pieces' => 1, 'paisa' => 1, 'commission' => 1, 'costs' => 1])));
    }

    public function test_a_renewed_lease_goes_on_day_by_day(): void
    {
        $pond = $this->water('ক', 33);
        $lease = $this->lease([$pond], ['amount_paisa' => 3650000]);
        $new = Leases::renew($lease, ['form_key' => $this->k(), 'from_on' => '2026-12-11', 'to_on' => '2027-12-10', 'freq' => 'monthly', 'timing' => 'in_arrears', 'amount_paisa' => 310000, 'remind_days' => 5], $this->me());
        // 344 days at 100 taka, then 21 days of a month of 31 days at 100 taka.
        $this->assertSame(['paisa' => 3650000, 'days' => 365], LeaseCost::perDay($pond, '2026-01-01', '2026-12-31'));
        $this->assertSame(['paisa' => 310000, 'days' => 31], LeaseCost::perDay($pond, '2026-12-11', '2027-01-10'));
        $this->assertSame('2027-01-10', Leases::days($new)[0]);
    }

    public function test_stocking_moves_and_back(): void
    {
        $a = $this->water('নার্সারি', 10);
        $batch = $this->stocked($a, ['rows' => [['name' => 'রুই', 'heads' => 1000, 'dead' => 40], ['name' => 'কাতলা', 'kg' => 2.5, 'per_kg' => 80], ['name' => 'মৃগেল', 'heads' => 3]], 'amount_paisa' => 1000001, 'transport_paisa' => 5000, 'pay' => 'part', 'paid_paisa' => 400000, 'party_name' => 'হ্যাচারি']);
        $s = FishStocking::query()->sole();
        $this->assertSame(1000001, (int) $s->rows->sum('amount_paisa'));
        // 1,203 pieces: 1000001 x 1000/1203, x 200/1203, x 3/1203.
        $this->assertSame([831257, 166251, 2493], $s->rows->pluck('amount_paisa')->all());
        $this->assertSame([960, 200, 3], array_values(Cycles::alive($batch)));
        $this->assertSame([1000001 + 5000], [array_sum(array_filter($this->books(), fn ($k) => str_contains($k, (string) $batch->operation_id), ARRAY_FILTER_USE_KEY))]);
        $before = [$this->books(), Cycles::alive($batch)];

        $b = $this->water('চাষ', 40);
        $move = Moves::write($batch, ['form_key' => $this->k(), 'to_unit_id' => (string) $b->id, 'done_on' => '2026-12-10', 'rows' => [['kind_id' => $this->kind($batch, 'রুই'), 'heads' => 960, 'kg' => 30]]], $this->me());
        $to = Cycles::in($b);
        $this->assertSame([[960], [0, 200, 3]], [array_values(Cycles::alive($to)), array_values(Cycles::alive($batch))]);
        $this->assertNotNull($this->refused(fn () => Moves::write($batch, ['form_key' => $this->k(), 'to_unit_id' => (string) $b->id, 'done_on' => '2026-12-10', 'rows' => [['kind_id' => $this->kind($batch, 'রুই'), 'heads' => 1]]], $this->me())));
        // The stocking cannot go while its fish are in the other pond.
        $this->assertNotNull($this->refused(fn () => Cycles::unstock($s, 'ভুল লেখা হয়েছে', $this->me())));
        // Fry added there, then more of them died than were added: the move stays.
        Cycles::stock($to, ['form_key' => $this->k(), 'done_on' => '2026-12-11', 'origin' => 'free', 'rows' => [['name' => 'রুই', 'heads' => 100]]], $this->me());
        $this->assertSame([1060], array_values(Cycles::alive($to)));
        $dead = Records::write($to->unit, $to, 'death', ['form_key' => $this->k(), 'done_on' => '2026-12-12', 'heads' => 101], $this->me());
        $this->assertNotNull($this->refused(fn () => Moves::undo($move, 'ভুল লেখা হয়েছে', $this->me())));
        Records::cancel($dead, 'ভুল লেখা হয়েছে', $this->me());
        Moves::undo($move, 'ভুল লেখা হয়েছে', $this->me());
        $this->assertSame([100], array_values(Cycles::alive($to)));
        $this->assertSame($before, [$this->books(), Cycles::alive($batch)]);
        Cycles::unstock($s, 'ভুল লেখা হয়েছে', $this->me());
        $this->assertSame([], $this->books());
        $this->assertSame(0, Heads::of($batch)->alive);
    }

    /** What was said to be for a cycle that was opened by mistake is free for the next one. */
    public function test_lime_joined_to_a_cycle_opened_by_mistake_is_not_lost(): void
    {
        $pond = $this->water('ক', 33);
        Care::write($this->business, ['form_key' => $this->k(), 'done_on' => '2026-11-28', 'what' => 'lime', 'ponds' => [(string) $pond->id], 'name' => 'চুন', 'qty' => '30', 'unit' => 'kg', 'source' => 'bought', 'cost_paisa' => 60000, 'pay' => 'now', 'payment_account_id' => $this->account('1010')], $this->me());
        PondCosts::write($this->business, ['form_key' => $this->k(), 'done_on' => '2026-11-29', 'kind' => 'repair', 'cost_paisa' => 150000, 'ponds' => [(string) $pond->id], 'pay' => 'now', 'payment_account_id' => $this->account('1010')], $this->me());
        $wrong = $this->stocked($pond);
        $this->assertSame(2, BeforeFish::join($wrong, $this->me()));
        Cycles::cancel($wrong, 'ভুলে খোলা হয়েছে', $this->me());
        $right = $this->stocked($pond);
        $this->assertSame(2, BeforeFish::join($right, $this->me()));
        $this->assertSame(['feed' => 0, 'care' => 60000, 'other' => 150000], FishBook::of($this->business, '2026-12-01', '2026-12-22', $right)['sum']['money']);
    }

    /** The whole way of two cycles, then back. */
    public function test_two_cycles_to_the_arot_and_everything_back(): void
    {
        $day = '2026-12-10';
        $item = $this->feed('মাছের খাবার', '1000', '33.33');
        $start = [$this->books(), $this->stock($item)];
        $a = $this->stocked($this->water('ক', 33));
        $b = $this->stocked($this->water('খ', 47), ['pay' => 'due', 'party_name' => 'হ্যাচারি']);
        $ids = [(string) $a->id, (string) $b->id];
        $units = [(string) $a->livestock_unit_id, (string) $b->livestock_unit_id];
        $stocked = [5000_00, 5000_00];

        // Feed: together out of the store, then bags bought and put right.
        \App\Modules\FishDaily\Support\Ponds::write(\App\Modules\FishDaily\Support\Ponds::pick($this->business, $units), 'feed', ['form_key' => $this->k(), 'done_on' => $day, 'source' => 'stock', 'item_id' => (string) $item->id, 'stock_location_id' => $this->store(), 'qty' => '10.001', 'kg' => 10.001], 'size', $this->me());
        $row = ['feed' => '2', 'unit' => 'bag', 'from' => 'bought', 'cost_paisa' => 250001, 'pay' => 'now', 'payment_account_id' => $this->account('1010')];
        DaySheet::save($this->business, '2026-12-21', $this->store(), 25.0, [$ids[0] => $row], true, $this->me());
        $was = (string) LivestockRecord::query()->standing()->where('kind', 'feed')->where('done_on', '2026-12-21')->sole()->id;
        DaySheet::save($this->business, '2026-12-21', $this->store(), 25.0, [$ids[0] => ['feed' => '1.5', 'cost_paisa' => 190000, 'was' => ['feed' => $was]] + $row], true, $this->me());
        $kilos = FishBook::kilos($this->business, $ids);
        $this->assertSame([41.626, 5.875], [$kilos[$ids[0]], $kilos[$ids[1]]]);
        $this->assertSame(989.999, round($this->stock($item), 3));
        $this->assertSame(190000 + 33333, $this->balance('5981'));

        // A guard for both by size.
        $guard = PondCosts::write($this->business, ['form_key' => $this->k(), 'done_on' => $day, 'kind' => 'guard', 'cost_paisa' => 100001, 'ponds' => $units, 'how' => 'size', 'pay' => 'now', 'payment_account_id' => $this->account('1010')], $this->me());

        $loan = Loans::create($this->business, ['loan_kind' => 'dadan_taken', 'party_id' => (string) $this->party('হারুন')->id, 'started_on' => '2026-12-05', 'amount_paisa' => 2000000, 'account_id' => $this->account('1010')], $this->me());
        $party = (string) $loan->party_id;
        $sale = $this->harvest('arot', [$this->row($a, 'রুই', '100', ['pieces' => 200]), $this->row($a, 'কাতলা', '33.5', ['pieces' => 60]), $this->row($b, 'রুই', '66.5', ['pieces' => 130])], ['party_id' => $party, 'costs' => ['net' => 30001, 'ice' => 10000], 'cost_account_id' => $this->account('1010')]);
        $r = $sale->rows->pluck('id')->map(strval(...))->all();
        $this->assertSame([[800, 340], [870, 400]], [array_values(Cycles::alive($a)), array_values(Cycles::alive($b))]);
        $slip = ['sold_on' => '2026-12-21', 'pay' => 'part', 'payment_account_id' => $this->account('1010')];
        $one = Slips::write($sale, $slip + ['form_key' => $this->k(), 'last' => false, 'rows' => [$r[0] => ['kg' => '60', 'rate_paisa' => 21033], $r[2] => ['kg' => '40', 'rate_paisa' => 880000, 'rate_by' => 'maund']], 'commission_pct' => '3.5', 'kept' => ['ice' => 1001, 'labour' => 2002], 'paid_paisa' => 500001], $this->me());
        // 60 x 210.33 = 12,619.80 and one maund at 8,800.00; 3.5% of 21,419.80 = 749.69.
        $this->assertSame([2141980, 74969, 3003], [$one->total_paisa, $one->commission_paisa, $one->kept_paisa]);
        $two = Slips::write($sale, $slip + ['form_key' => $this->k(), 'last' => true, 'rows' => [$r[0] => ['kg' => '38.5', 'rate_paisa' => 20000], $r[1] => ['kg' => '33', 'rate_paisa' => 25000], $r[2] => ['kg' => '26', 'rate_paisa' => 22000]], 'commission_paisa' => 10001, 'paid_paisa' => 0], $this->me());
        $owed = 2141980 - 74969 - 3003 - 500001 + (770000 + 825000 + 572000 - 10001);
        $this->assertSame([$owed, $owed], [$this->balance('1100'), Arots::owed($this->business)]);

        SetOffs::write($this->business, $party, ['form_key' => $this->k(), 'done_on' => '2026-12-22', 'loans' => [(string) $loan->operation_id => 700000]], $this->me());
        $rows = Arots::statement($this->business, $party);
        $this->assertSame($this->balance('1100') + $this->balance('2110'), end($rows)['left']);
        $this->assertSame($owed, array_sum(array_column(array_filter($rows, fn ($x) => $x['sale_id'] !== null), 'owes_us')));

        $c = Caught::of($this->business, $ids);
        $this->assertSame([133.5, 260, 2.0, 66.5, 130, 0.5], [$c[$ids[0]]['kilos'], $c[$ids[0]]['pieces'], $c[$ids[0]]['lost_kg'], $c[$ids[1]]['kilos'], $c[$ids[1]]['pieces'], $c[$ids[1]]['lost_kg']]);
        $this->assertSame([1261980 + 770000 + 825000, 880000 + 572000], [$c[$ids[0]]['paisa'], $c[$ids[1]]['paisa']]);
        $this->assertSame([84970, 3003, 40001], [$c[$ids[0]]['commission'] + $c[$ids[1]]['commission'], $c[$ids[0]]['kept'] + $c[$ids[1]]['kept'], $c[$ids[0]]['costs'] + $c[$ids[1]]['costs']]);

        // By cycle the books say the same as the pages.
        foreach ([$a, $b] as $i => $cycle) {
            $net = fn (string $type) => (int) DB::table('ledger_lines as l')->join('accounts as x', 'x.id', '=', 'l.account_id')->where('l.operation_id', $cycle->operation_id)->where('x.account_type', $type)->selectRaw('coalesce(sum(l.debit - l.credit), 0)::bigint as n')->value('n');
            $book = FishBook::of($this->business, '2026-12-01', '2026-12-22', $cycle)['sum']['money'];
            $this->assertSame(-$c[$ids[$i]]['paisa'], $net('income'));
            $this->assertSame($stocked[$i] + array_sum($book) + $c[$ids[$i]]['commission'] + $c[$ids[$i]]['kept'] + $c[$ids[$i]]['costs'], $net('expense'));
        }

        // On a cycle that is over the slip goes back, the fish do not.
        Cycles::finish($b, '2026-12-22', ['left_reason' => 'পুকুর শুকিয়ে শেষ'], $this->me());
        $first = Voucher::query()->where('voucher_type', 'livestock_sale')->where('status', 'posted')->where('operation_id', $b->operation_id)->orderBy('created_at')->firstOrFail();
        $standing = $this->books();
        Vouchers::reverse($first, 'ভুল লেখা হয়েছে', $this->me());
        $this->assertSame(1, $sale->slips()->standing()->count());
        $this->assertSame(FishSale::SENT, $sale->refresh()->state);
        $this->assertNotSame($standing, $this->books());
        $this->assertNotNull($this->refused(fn () => FishSales::undo($sale, 'ভুল লেখা হয়েছে', $this->me())));
        $this->assertSame(1, $sale->slips()->standing()->count());
        \App\Modules\Livestock\Support\Batches::reopen($b->refresh(), 'আরও মাছ আছে', $this->me());

        foreach (Voucher::query()->where('voucher_type', SetOffs::TYPE)->where('status', 'posted')->get() as $v) {
            Vouchers::reverse($v, 'ভুল লেখা হয়েছে', $this->me());
        }

        FishSales::undo($sale->refresh(), 'ভুল লেখা হয়েছে', $this->me());
        $this->assertSame([], array_filter($this->books(), fn ($k) => str_starts_with($k, '1100') || str_starts_with($k, '49') || str_starts_with($k, '5200'), ARRAY_FILTER_USE_KEY));
        $this->assertSame([[1000, 400], [1000, 400]], [array_values(Cycles::alive($a)), array_values(Cycles::alive($b))]);
        PondCosts::undo($guard, 'ভুল লেখা হয়েছে', $this->me());
        LivestockRecord::query()->standing()->where('kind', 'feed')->get()->unique('form_key')->each(fn ($x) => Records::cancel($x, 'ভুল লেখা হয়েছে', $this->me()));
        FishStocking::query()->standing()->get()->each(fn ($s) => Cycles::unstock($s, 'ভুল লেখা হয়েছে', $this->me()));
        Vouchers::reverse(Voucher::query()->where('status', 'posted')->where('voucher_type', '<>', 'adjust_in')->where('operation_id', $loan->operation_id)->firstOrFail(), 'ভুল লেখা হয়েছে', $this->me());
        $this->assertSame($start, [$this->books(), $this->stock($item)]);
    }

    /** By hand: retail paid whole, a wholesale buyer who owes, a mixed lot, eaten at home; a sale on a cycle that is over stays whole when somebody tries to take it back. */
    public function test_sold_by_hand_and_the_end_of_a_mixed_pond(): void
    {
        $a = $this->stocked($this->water('ক', 33), ['rows' => [['name' => 'রুই', 'heads' => 100], ['name' => 'কাতলা', 'heads' => 50]], 'amount_paisa' => 90000]);
        $b = $this->stocked($this->water('খ', 33));
        $before = $this->books();
        $retail = $this->harvest('retail', [$this->row($a, 'রুই', '2.755', ['pieces' => 3, 'rate_paisa' => 33333])]);
        $this->assertSame(91832, (int) $retail->slips->sole()->total_paisa);
        $whole = $this->harvest('wholesale', [$this->row($a, 'কাতলা', '80', ['pieces' => 20]), $this->row($b, 'রুই', '40', ['pieces' => 100])], ['party_name' => 'জলিল', 'total_paisa' => 2000001, 'pay' => 'part', 'paid_paisa' => 1234567, 'costs' => ['labour' => 10001], 'cost_account_id' => $this->account('1010')]);
        $this->harvest('retail', [['batch_id' => (string) $a->id, 'kind_id' => null, 'kg' => '10', 'pieces' => 40, 'amount_paisa' => 150000]]);
        $this->harvest('home', [$this->row($a, 'রুই', '1', ['pieces' => 1])]);
        $this->assertSame(2000001 - 1234567, $this->balance('1100'));
        $c = Caught::of($this->business, [(string) $a->id, (string) $b->id]);
        $this->assertSame([91832 + 1333334 + 150000, 666667, 10001, 93.755], [$c[(string) $a->id]['paisa'], $c[(string) $b->id]['paisa'], $c[(string) $a->id]['costs'] + $c[(string) $b->id]['costs'], $c[(string) $a->id]['kilos']]);
        $this->assertSame(150 - 3 - 20 - 40 - 1, Heads::of($a)->alive);
        Cycles::finish($a, '2026-12-22', ['dead' => 6, 'left_reason' => 'পুকুর শুকিয়ে শেষ মাছ ধরা'], $this->me());
        $this->assertSame(0, Heads::of($a)->alive);

        $standing = $this->books();
        $voucher = Voucher::query()->where('voucher_type', 'livestock_sale')->where('status', 'posted')->where('operation_id', $b->operation_id)->sole();
        try {
            Vouchers::reverse($voucher, 'ভুল লেখা হয়েছে', $this->me());
            $this->fail('A cycle that is over keeps its numbers.');
        } catch (\App\Modules\Vouchers\Support\VoucherException $e) {
            $this->assertStringNotContainsString('livestock.', $e->getMessage());
        }
        $this->assertSame([$standing, false], [$this->books(), $whole->refresh()->isUndone()]);
        \App\Modules\Livestock\Support\Batches::reopen($a->refresh(), 'আরও মাছ আছে', $this->me());
        LivestockRecord::query()->standing()->where('livestock_batch_id', $a->id)->where('kind', 'death')->get()->each(fn ($x) => Records::cancel($x, 'ভুল লেখা হয়েছে', $this->me()));
        Vouchers::reverse($voucher->refresh(), 'ভুল লেখা হয়েছে', $this->me());
        $this->assertTrue($whole->refresh()->isUndone());
        FishSale::query()->standing()->get()->each(fn ($x) => FishSales::undo($x, 'ভুল লেখা হয়েছে', $this->me()));
        $this->assertSame([$before, [100, 50]], [$this->books(), array_values(array_filter(Cycles::alive($a)))]);
    }

    /** The first page and the list of arotdars say the same: what one paid ahead does not hide what another owes. */
    public function test_what_arotdars_owe_is_one_sum(): void
    {
        $a = $this->stocked();
        $sum = fn (string $name) => $this->harvest('arot', [$this->row($a, 'রুই', '10', ['pieces' => 10])], ['party_name' => $name]);
        $first = $sum('হারুন');
        Slips::write($first, ['form_key' => $this->k(), 'sold_on' => '2026-12-21', 'rows' => [(string) $first->rows[0]->id => ['kg' => '10', 'rate_paisa' => 20000]], 'pay' => 'due', 'last' => true], $this->me());
        // The other one paid 500 taka, then his slip was taken back.
        $other = $sum('জামাল');
        $slip = Slips::write($other, ['form_key' => $this->k(), 'sold_on' => '2026-12-21', 'rows' => [(string) $other->rows[0]->id => ['kg' => '10', 'rate_paisa' => 5000]], 'pay' => 'due', 'last' => true], $this->me());
        SalesService::createCollection($this->business, ['voucher_date' => '2026-12-21', 'party_id' => (string) $other->party_id, 'payments' => [['account_id' => $this->account('1010'), 'amount' => '500']]], $this->me());
        Slips::undo($slip, 'ভুল লেখা হয়েছে', $this->me());
        $this->assertSame([150000, 200000], [$this->balance('1100'), Arots::owed($this->business)]);
        $page = (string) $this->get(route('panel.home'))->assertOk()->getContent();
        $this->assertSame([true, false], [str_contains($page, '২,০০০.০০'), str_contains($page, '১,৫০০.০০')]);
    }
}
