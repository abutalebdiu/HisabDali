<?php

namespace App\Modules\BakeSupplies\Tests;

use App\Modules\BakeDays\Support\DayClose;
use App\Modules\BakeDays\Support\DayFigures;
use App\Modules\BakeSupplies\Support\Outlets;
use App\Modules\BakeSupplies\Support\Supplies;
use App\Modules\BakeSupplies\Support\SupplyBook;
use App\Modules\BakeSupplies\Support\Takings;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vat\Models\VatRate;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M67.02 and M67.04 The round with VAT, odd prices, papers taken back in every order, and who waits for whom: found by the review of money and stock. Added by hand (batch 40). */
class SupplyEdgesTest extends TestCase
{
    use RefreshDatabase;
    use SupplySetup;

    /** All that is asked for is what the books say, and all that is in the stores too. */
    private function assertRound(): void
    {
        $a = $this->account();
        $this->assertSame([0, $this->stallOwes()], [$a['other'], $a['after']]);
        $this->assertSame($a['after'], $a['before'] + $a['given'] - $a['back'] - $a['paid']);
        $this->assertBooksHoldTheStock();
    }

    public function test_odd_prices_and_vat_come_back_to_the_paisa(): void
    {
        $rate = VatRate::query()->forceCreate(['business_id' => $this->business->getKey(), 'name' => '7.5%', 'percent' => 7.5, 'kind' => 'standard', 'active' => true]);

        foreach ([false, true] as $inside) {
            $this->business->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered', 'default_rate_id' => (string) $rate->getKey(), 'prices_include_vat' => $inside]] + (array) $this->business->fresh()->settings])->save();
            Outlets::setGoods($this->business, $this->stall, '2027-01-14', [$this->goods['rasgulla'] => ['usual' => true, 'price' => 1833]], $this->by());
            $was = $this->stallOwes();
            $this->give($this->stall, ['rasgulla' => ['37'], 'sandesh' => ['3.337']]);
            // In three parts, over two sales.
            $this->give($this->stall, ['rasgulla' => ['5', '11'], 'sandesh' => [null, '1.111']]);
            $this->give($this->stall, ['rasgulla' => [null, '13', true], 'sandesh' => [null, '1.113']]);
            $this->assertRound();
            $this->give($this->stall, ['rasgulla' => [null, '18'], 'sandesh' => [null, '1.113']]);
            $this->assertSame($was, $this->stallOwes());
            $this->assertRound();
            $this->assertSame('back_over', $this->refused(fn () => $this->give($this->stall, ['rasgulla' => [null, '1']])));
        }
    }

    public function test_stops_are_taken_back_in_the_wrong_order(): void
    {
        $one = $this->give($this->stall, ['rasgulla' => ['60']]);
        $two = $this->give($this->stall, ['rasgulla' => ['20', '30', true]]);
        // The first stop holds goods that came back since: that one goes first.
        $this->assertNotNull($this->refused(fn () => Supplies::undo($this->business, $one, 'Wrong shop', $this->by())));
        $this->assertFalse($one->fresh()->isUndone());
        $this->assertRound();
        Supplies::undo($this->business, $two, 'Wrong shop', $this->by());
        $this->assertSame(60 * 1800, $this->stallOwes());
        $this->assertRound();
        // Once more what came back, now against the first again, never more than it.
        $this->assertSame('back_over', $this->refused(fn () => $this->give($this->stall, ['rasgulla' => [null, '61']])));
        $this->give($this->stall, ['rasgulla' => [null, '60']]);
        $this->assertSame(0, $this->stallOwes());
        $this->assertRound();
    }

    public function test_goods_sold_to_the_shop_out_of_another_store_come_home_to_the_main_one(): void
    {
        $this->give($this->branch, ['rasgulla' => ['50']]);
        SalesService::createSale($this->business, ['voucher_date' => '2027-01-14', 'party_id' => (string) $this->stall->party_id, 'items' => [['item_id' => $this->goods['rasgulla'], 'unit_id' => (string) DB::table('items')->where('id', $this->goods['rasgulla'])->value('base_unit_id'), 'qty' => '20', 'rate' => '18', 'stock_location_id' => (string) $this->branch->stock_location_id]], 'payments' => []], $this->by());
        $main = (string) $this->store()->getKey();
        $this->assertSame([150000, 30000], [$this->at($main, 'rasgulla'), $this->at($this->branch, 'rasgulla')]);
        // The van brings them to the main store, and what is spoiled is thrown away there.
        $this->give($this->stall, ['rasgulla' => [null, '20', true]]);
        $this->assertSame([150000, 30000, 0], [$this->at($main, 'rasgulla'), $this->at($this->branch, 'rasgulla'), $this->stallOwes()]);
        $this->assertBooksHoldTheStock();
    }

    public function test_the_day_of_a_good_adds_up_with_the_round_and_an_own_outlet(): void
    {
        $this->give($this->stall, ['rasgulla' => ['40']]);
        $this->give($this->stall, ['rasgulla' => [null, '10', true]]);
        $this->give($this->branch, ['rasgulla' => ['30']]);
        $this->give($this->branch, ['rasgulla' => [null, '5', true]]);
        $id = $this->goods['rasgulla'];
        $f = DayFigures::of($this->business, [$id], '2027-01-14', '2027-01-14', (string) $this->store()->getKey())[$id];
        $this->assertSame([200000, 30000, 30000, 5000, 15000, 130000], [$f['start'], $f['sold'], $f['out'], $f['in'], $f['waste'], $f['end']]);
        $this->assertSame($this->at((string) $this->store()->getKey(), 'rasgulla'), $f['end']);
        $waste = $this->net('5230');
        $this->assertGreaterThan(0, $waste);
        DayClose::write($this->business, (string) Str::uuid(), '2027-01-14', null, [$id => ['left' => 128000, 'seen' => 130000, 'way' => 'waste', 'reason' => 'stale']], $this->by());
        $this->assertGreaterThan($waste, $this->net('5230'));
        $this->assertBooksHoldTheStock();
        $by = SupplyBook::summary($this->business, '2027-01-14', '2027-01-14', 'good');
        $this->assertSame([70000, 15000, 15000], [$by[0]['given'], $by[0]['back'], $by[0]['waste']]);
    }

    public function test_a_shop_that_paid_ahead_for_an_event_still_pays_for_its_round(): void
    {
        $this->give($this->stall, ['rasgulla' => ['10']]);
        $order = $this->order(['party_id' => (string) $this->stall->party_id, 'party_name' => null, 'party_mobile' => null, 'paid' => '5000']);
        $this->assertSame(18000 - 500000, $this->stallOwes());
        $this->get(route('panel.bake_supplies.money'))->assertOk()->assertSee('paid['.$this->stall->id.']', false);
        $take = fn (string $taka) => Takings::save($this->business, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14', 'account_id' => null, 'paid' => [(string) $this->stall->id => $taka]], $this->by());
        $this->assertSame('paid_over', $this->refused(fn () => $take('181')));
        $take('180');
        $this->assertSame([-500000, 0], [$this->stallOwes(), SupplyBook::dues($this->business, [$this->stall])[(string) $this->stall->id]['ask']]);
        // The advance is still that of the order.
        $this->assertSame([500000, 300000], [$this->of($order)['free'], $this->of($order)['due']]);
    }

    /** Whoever sells at the counter in the same moment holds the row of the business and waits for the stock: nobody may take them the other way round. */
    public function test_the_business_is_locked_before_the_stock_and_the_shops_before_the_business(): void
    {
        $this->stock('flour', 10, 500);
        $this->recipe('rasgulla', '100', ['flour' => ['1', 'kg']]);
        $this->give($this->stall, ['rasgulla' => ['10']]);
        $id = $this->goods['rasgulla'];
        $before = function (string $first, string $then, Closure $do) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $do();
            $locks = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn ($q) => preg_match('/ for (no key )?update/', $q) === 1));
            DB::disableQueryLog();
            $at = fn (string $table) => array_key_first(array_filter($locks, fn ($q) => str_contains($q, 'from "'.$table.'"'))) ?? $this->fail($table.' is not locked');
            $this->assertLessThan($at($then), $at($first), $first.' before '.$then);
        };
        $before('businesses', 'item_costs', fn () => $this->bake('rasgulla', 100));
        $before('businesses', 'item_costs', fn () => DayClose::write($this->business, (string) Str::uuid(), '2027-01-14', null, [$id => ['left' => 289000, 'seen' => 290000, 'way' => 'count', 'reason' => null]], $this->by()));
        $before('bake_outlets', 'businesses', fn () => $this->give($this->stall, ['rasgulla' => ['1']]));
        $before('bake_outlets', 'businesses', fn () => Takings::save($this->business, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14', 'account_id' => null, 'paid' => [(string) $this->stall->id => '18']], $this->by()));
    }
}
