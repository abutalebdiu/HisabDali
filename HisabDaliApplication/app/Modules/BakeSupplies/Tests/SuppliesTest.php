<?php

namespace App\Modules\BakeSupplies\Tests;

use App\Models\Voucher;
use App\Modules\BakeSupplies\Models\BakeSupply;
use App\Modules\BakeSupplies\Models\BakeSupplyPaper;
use App\Modules\BakeSupplies\Support\Outlets;
use App\Modules\BakeSupplies\Support\Supplies;
use App\Modules\BakeSupplies\Support\SupplyBook;
use App\Modules\BakeSupplies\Support\Takings;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Adjustments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M67.04 Goods out in the morning, back the next day, and the money by the week. Added by hand (batch 40). */
class SuppliesTest extends TestCase
{
    use RefreshDatabase;
    use SupplySetup;

    public function test_what_is_given_is_a_sale_on_credit_and_what_comes_back_goes_against_the_newest_sales(): void
    {
        $this->clockAt('2027-01-10 08:00');
        $this->give($this->stall, ['rasgulla' => ['60']]);
        $this->assertSame([108000, 140000], [$this->stallOwes(), $this->held('rasgulla')[0]]);
        // A new price counts from its day on.
        Outlets::setGoods($this->business, $this->stall, '2027-01-11', [$this->goods['rasgulla'] => ['usual' => true, 'price' => 1700]], $this->by());
        $this->clockAt('2027-01-11 08:00');
        $this->give($this->stall, ['rasgulla' => ['20', '5']]);
        // Day three: 25 come back: 20 of the 17-taka sale, then 5 of the 18-taka one; never those of today.
        $this->clockAt('2027-01-12 08:00');
        $supply = $this->give($this->stall, ['rasgulla' => ['30', '25'], 'sandesh' => ['1']]);
        $this->assertSame([108000 + 34000 - 9000 + 51000 + 60000 - 34000 - 9000, 1, 2], [$this->stallOwes(), Voucher::query()->where('voucher_type', 'sale_return')->whereDate('voucher_date', '2027-01-11')->count(), $supply->papers()->where('kind', 'return')->count()]);
        $this->assertSame([200000 - 60000 - 20000 + 5000 + 25000 - 30000, 49000], [$this->held('rasgulla')[0], $this->held('sandesh')[0]]);
        $this->assertBooksHoldTheStock();
        // Of that good 50 + 30 are still with him.
        $this->assertSame('back_over', $this->refused(fn () => $this->give($this->stall, ['rasgulla' => ['5', '81']])));
        $this->assertSame(3, BakeSupply::query()->count());
        $of = SupplyBook::of($this->business, collect([$supply]))[(string) $supply->id];
        $this->assertSame([['given' => 30000, 'back' => 25000, 'waste' => 0, 'sum' => 51000 - 43000], ['given' => 1000, 'back' => 0, 'waste' => 0, 'sum' => 60000]], [$of[$this->goods['rasgulla']], $of[$this->goods['sandesh']]]);
    }

    public function test_spoiled_goods_that_come_back_go_to_waste_at_once(): void
    {
        $this->clockAt('2027-01-13 08:00');
        $this->give($this->stall, ['rasgulla' => ['50']]);
        $this->clockAt('2027-01-14 08:00');
        $supply = $this->give($this->stall, ['rasgulla' => ['0', '10', true]]);
        // 8 taka is what one costs in the books.
        $this->assertSame([150000, 8000, 72000], [$this->held('rasgulla')[0], $this->net('5230'), $this->stallOwes()]);
        $this->assertSame(['back' => 10000, 'waste' => 10000], array_intersect_key(SupplyBook::of($this->business, collect([$supply]))[(string) $supply->id][$this->goods['rasgulla']], ['back' => 1, 'waste' => 1]));
        $this->assertBooksHoldTheStock();
        Supplies::undo($this->business, $supply, 'wrong shop', $this->by());
        $this->assertSame([150000, 0, 90000], [$this->held('rasgulla')[0], $this->net('5230'), $this->stallOwes()]);
        $this->assertBooksHoldTheStock();
    }

    public function test_a_form_sent_twice_is_one_stop_and_all_or_nothing(): void
    {
        $key = (string) Str::uuid();
        $one = $this->give($this->stall, ['rasgulla' => ['10']], ['form_key' => $key]);
        $this->assertSame((string) $one->id, (string) $this->give($this->stall, ['rasgulla' => ['10']], ['form_key' => $key])->id);
        $this->assertSame([1, 18000], [Voucher::query()->where('voucher_type', 'sale')->count(), $this->stallOwes()]);
        // More than there is: refused as a whole, the return too.
        $this->clockAt('2027-01-15 08:00');
        $this->assertNotNull($this->refused(fn () => $this->give($this->stall, ['rasgulla' => ['1000', '5']])));
        $this->assertSame([1, 0, 18000], [BakeSupply::query()->count(), Voucher::query()->where('voucher_type', 'sale_return')->count(), $this->stallOwes()]);
        $this->assertSame('nothing', $this->refused(fn () => $this->give($this->stall, ['rasgulla' => ['0']])));
        DB::table('items')->where('id', $this->goods['sandesh'])->update(['sell_price' => null]);
        $this->assertSame('no_price', $this->refused(fn () => $this->give($this->stall, ['sandesh' => ['1']])));
        Outlets::setOpen($this->business, $this->stall, false);
        $this->assertSame('closed', $this->refused(fn () => $this->give($this->stall, ['rasgulla' => ['1']])));
    }

    public function test_an_own_outlet_gets_and_gives_back_by_transfer_and_owes_nothing(): void
    {
        $this->clockAt('2027-01-13 08:00');
        $first = $this->give($this->branch, ['rasgulla' => ['80'], 'sandesh' => ['5']]);
        $this->assertSame([80000, 120000, 5000], [$this->at($this->branch, 'rasgulla'), $this->at((string) $this->store()->id, 'rasgulla'), $this->at($this->branch, 'sandesh')]);
        $this->assertSame([0, 0, 200000], [Voucher::query()->count(), $this->net('1100'), $this->held('rasgulla')[0]]);
        // Sold there: an ordinary sale out of the store of the outlet.
        SalesService::createSale($this->business, ['voucher_date' => '2027-01-13', 'party_id' => null, 'items' => [['item_id' => $this->goods['rasgulla'], 'qty' => '60', 'unit_id' => DB::table('units')->where('key', 'piece')->value('id'), 'rate' => '20', 'stock_location_id' => (string) $this->branch->stock_location_id]], 'payments' => [['account_id' => SalesBook::cashAccountId($this->business), 'amount' => '1200']]], $this->by());
        $this->clockAt('2027-01-14 08:00');
        $this->assertNotNull($this->refused(fn () => $this->give($this->branch, ['rasgulla' => ['0', '21']])));
        $second = $this->give($this->branch, ['rasgulla' => ['30', '20', true]]);
        $this->assertSame([30000, 90000, 16000], [$this->at($this->branch, 'rasgulla'), $this->at((string) $this->store()->id, 'rasgulla'), $this->net('5230')]);
        $this->assertBooksHoldTheStock();
        $row = SupplyBook::summary($this->business, '2027-01-01', '2027-01-31', 'good', [(string) $this->branch->id])[0];
        $this->assertSame(['Rasgulla', 110000, 20000, 20000, 0, 18.2], [$row['name'], $row['given'], $row['back'], $row['waste'], $row['net'], $row['share']]);
        Supplies::undo($this->business, $second, 'written twice', $this->by());
        $this->assertSame([20000, 120000, 0], [$this->at($this->branch, 'rasgulla'), $this->at((string) $this->store()->id, 'rasgulla'), $this->net('5230')]);
        // The first cannot go: most of it is sold there.
        $this->assertNotNull($this->refused(fn () => Supplies::undo($this->business, $first, 'written twice', $this->by())));
        $this->assertFalse($first->fresh()->isUndone());
    }

    public function test_taken_back_as_a_whole_and_right_when_a_paper_goes_elsewhere(): void
    {
        $this->clockAt('2027-01-13 08:00');
        $one = $this->give($this->stall, ['rasgulla' => ['50']]);
        $this->clockAt('2027-01-14 08:00');
        $two = $this->give($this->stall, ['rasgulla' => ['40', '10']]);
        // Goods of the first came back later: the second goes first.
        $this->assertSame('has_returns', $this->refused(fn () => Supplies::undo($this->business, $one, 'wrong shop', $this->by())));

        // The sale of the second is taken back on the common page.
        $sale = $two->papers()->where('kind', BakeSupplyPaper::SALE)->first()->voucher;
        SalesService::reverseSale($sale, 'wrong bill, made again', $this->by());
        $of = SupplyBook::of($this->business, collect([$two]))[(string) $two->id][$this->goods['rasgulla']];
        $this->assertSame([0, 10000, 72000], [$of['given'], $of['back'], $this->stallOwes()]);
        $this->assertSame(90000 - 18000, $this->account()['after']);
        Supplies::undo($this->business, $two, 'wrong shop', $this->by());
        $this->assertSame([[], 90000, 150000], [SupplyBook::of($this->business, collect([$two]))[(string) $two->id], $this->stallOwes(), $this->held('rasgulla')[0]]);
        $this->assertSame('undone', $this->refused(fn () => Supplies::undo($this->business, $two, 'wrong shop', $this->by())));

        // A return written on the common page counts here too.
        $line = SalesBook::lines($sale = $one->papers()->first()->voucher, 'item')->first();
        SalesService::createReturn($this->business, $sale, ['voucher_date' => '2027-01-14', 'return_reason' => 'not sold', 'lines' => [(string) $line->id => ['qty' => '5']], 'refunds' => []], $this->by());
        $this->assertSame([90000, 9000, 0], [($a = $this->account())['given'], $a['back'], $a['other']]);
        $this->assertSame([5000], array_column(SupplyBook::summary($this->business, '2027-01-14', '2027-01-14', 'good'), 'back'));
    }

    public function test_the_account_of_a_shop_is_what_the_books_say(): void
    {
        $this->clockAt('2027-01-05 08:00');
        Outlets::setGoods($this->business, $this->stall, '2027-01-01', [$this->goods['rasgulla'] => ['usual' => true, 'price' => 1800]], $this->by());
        $this->give($this->stall, ['rasgulla' => ['50']]); // 900
        $this->clockAt('2027-01-12 08:00');
        $this->give($this->stall, ['rasgulla' => ['30', '10']]); // 540 - 180
        $this->order(['party_name' => null, 'party_id' => (string) $this->stall->party_id, 'paid' => '100']);
        $take = fn (string $sum) => ['form_key' => (string) Str::uuid(), 'day' => '2027-01-12', 'paid' => [(string) $this->stall->id => $sum]];
        $this->assertSame('paid_over', $this->refused(fn () => Takings::save($this->business, $take('1161'), $this->by())));
        $data = $take('400');
        $this->assertSame([1, 0], [Takings::save($this->business, $data, $this->by()), Takings::save($this->business, $data, $this->by())]);
        $this->assertSame(['before' => 90000, 'given' => 54000, 'back' => 18000, 'paid' => 50000, 'other' => 0, 'after' => 76000], $this->account('2027-01-06', '2027-01-12'));
        $this->assertSame($this->stallOwes(), $this->account()['after']);
        // 7 days to pay: the first one is over them on the 14th, less what came back and was paid.
        $this->clockAt('2027-01-14 08:00');
        $dues = SupplyBook::dues($this->business, Outlets::round($this->business));
        $this->assertSame([76000, 2, 0], [$dues[(string) $this->stall->id]['owed'], $dues[(string) $this->stall->id]['over'], $dues[(string) $this->branch->id]['owed']]);
        $this->assertGreaterThan(0, $dues[(string) $this->stall->id]['late']);
        // By outlet and by good come to the same.
        $sum = fn (string $by) => array_sum(array_column(SupplyBook::summary($this->business, '2027-01-01', '2027-01-31', $by), 'net'));
        $this->assertSame([126000, 126000], [$sum('outlet'), $sum('good')]);
    }

    public function test_outlets_are_customers_and_stores_never_workers(): void
    {
        $this->assertSame(['customer'], $this->stall->party->roleKeys());
        $this->assertSame([7, 'Station Branch', 'own_store', false], [$this->stall->party->credit_days, $this->branch->store->name, $this->branch->store->kind, $this->branch->store->is_default]);
        $add = fn (array $data) => Outlets::add($this->business, $data, $this->by());
        $this->assertSame('taken', $this->refused(fn () => $add(['kind' => 'shop', 'party_id' => (string) $this->stall->party_id])));
        $this->assertSame('store', $this->refused(fn () => $add(['kind' => 'own', 'stock_location_id' => (string) $this->store()->id])));
        $this->assertSame('store_name', $this->refused(fn () => $add(['kind' => 'own', 'store_name' => 'station branch'])));
        $this->assertSame('store', $this->refused(fn () => $add(['kind' => 'own'])));
        $this->assertSame('party', $this->refused(fn () => $add(['kind' => 'shop'])));
        $this->give($this->stall, ['rasgulla' => ['1']]);
        $this->assertSame('in_use', $this->refused(fn () => Outlets::remove($this->business, $this->stall)));
        Outlets::remove($this->business, $this->branch);
        $this->assertSame([1, 2], [Outlets::query($this->business)->count(), StockLocation::query()->count()]);
        $this->assertSame(['customer'], DB::table('party_roles')->distinct()->pluck('role_key')->all());
    }

    public function test_a_transfer_taken_back_on_the_page_of_the_stock(): void
    {
        $supply = $this->give($this->branch, ['rasgulla' => ['10']]);
        Adjustments::reverse(StockEntry::query()->findOrFail($supply->papers()->sole()->stock_entry_id), 'wrong store', userId: $this->by());
        $this->assertSame([[], false], [SupplyBook::of($this->business, collect([$supply]))[(string) $supply->id], $supply->papers()->sole()->stands()]);
        $this->assertSame([], SupplyBook::last($this->business, [(string) $this->branch->id], '2027-01-20'));
        // A day later the shop page still knows the last real stop.
        $this->give($this->stall, ['rasgulla' => ['7']]);
        $this->assertSame('2027-01-14', SupplyBook::last($this->business, [(string) $this->stall->id], '2027-01-20')[(string) $this->stall->id]->day->toDateString());
    }
}
