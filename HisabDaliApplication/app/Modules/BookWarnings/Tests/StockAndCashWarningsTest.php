<?php

namespace App\Modules\BookWarnings\Tests;

use App\Models\Account;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\BookWarnings\Models\BookWarning;
use App\Modules\BookWarnings\Support\WarningText;
use App\Modules\Cashbook\Support\CashCounts;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M36.06 Stock that does not match, goods sold under their cost, and cash. Added by hand (batch 24). */
class StockAndCashWarningsTest extends TestCase
{
    use RefreshDatabase;
    use WarningTestSetup;

    private Item $item;

    private StockLocation $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->open('retail', '2026-06-01 10:00');
        $this->seed([UnitConversionSeeder::class, ProductCategorySeeder::class]);
        BusinessBooks::setUp($this->business);
        $this->home = Stores::ensureDefault($this->business);
        $this->item = $this->goods('মসুর ডাল', 1000, 80);
        $this->clock('2026-12-20 12:00');
    }

    private function goods(string $name, int $qty, int $rate): Item
    {
        $item = new Item;
        $item->forceFill(['business_id' => $this->business->getKey(), 'item_type' => 'goods', 'name' => $name, 'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => $this->kg(), 'buy_price' => $rate, 'sell_price' => $rate + 30, 'track_stock' => true, 'status' => Item::ACTIVE])->save();
        $qty > 0 && OpeningStock::create($this->business, [['item_id' => $item->id, 'store_id' => $this->home->id, 'qty' => (string) $qty, 'unit_id' => $this->kg(), 'rate' => (string) $rate]], now('Asia/Dhaka')->toDateString(), userId: (string) $this->user->getKey());

        return $item;
    }

    private function kg(): string
    {
        return (string) Unit::where('key', 'kg')->value('id');
    }

    private function paper(string $kind, string $qty, ?string $day = null)
    {
        $day ??= now('Asia/Dhaka')->toDateString();

        return Adjustments::create($this->business, $kind, ['item_id' => $this->item->id, 'store_id' => $this->home->id, 'qty' => $qty, 'unit_id' => $this->kg(), 'reason' => 'পোকায় নষ্ট হয়েছে', 'date' => $day], userId: (string) $this->user->getKey());
    }

    private function sell(string $qty, string $rate, ?Item $item = null, string $channel = Posting::ONLINE)
    {
        $sum = number_format((float) $qty * (float) $rate, 2, '.', '');

        return SalesService::createSale($this->business, ['voucher_date' => now('Asia/Dhaka')->toDateString(), 'party_id' => null, 'items' => [['item_id' => ($item ?? $this->item)->id, 'stock_location_id' => $this->home->id, 'qty' => $qty, 'unit_id' => $this->kg(), 'rate' => $rate, 'discount_type' => 'amount', 'discount_value' => '']],
            'bill_discount_type' => 'amount', 'bill_discount_value' => '', 'payments' => [['account_id' => $this->account('1010'), 'amount' => $sum]]], (string) $this->user->getKey(), 'web', $channel)[0];
    }

    public function test_books_that_match_say_nothing(): void
    {
        $this->only('stock');
        $this->sell('10', '110');
        $this->paper('damage', '2');
        $this->assertSame(0, $this->look());
    }

    public function test_a_count_that_differs_a_lot_and_its_reversal(): void
    {
        $this->only('stock');
        $this->paper('count', '995'); // half a percent
        $entry = $this->paper('count', '700');
        $this->assertSame(1, $this->look());
        $this->assertSame([(string) $entry->getKey(), 2360000], [$this->warning('stock_count')->stock_entry_id, $this->warning('stock_count')->amount_paisa]);
        $this->assertStringContainsString('২০-১২-২০২৬ তারিখে গুনে পাওয়া গেছে ৭০০ ', $this->says('stock_count'));
        $this->assertStringContainsString('প্রায় ৳২৩,৬০০.০০ কম', $this->says('stock_count'));
        // What a count takes away is a loss too, but this one is told as a count already.
        $this->assertSame(['stock_count'], $this->kinds());

        Adjustments::reverse($entry, 'আরেক গুদামে মাল পাওয়া গেছে', userId: (string) $this->user->getKey());
        $this->assertSame([], $this->kinds());
    }

    public function test_more_spoiled_than_a_usual_month(): void
    {
        $this->only('stock');
        foreach (['2026-07-10', '2026-08-10', '2026-09-10', '2026-10-10', '2026-11-10'] as $day) {
            $this->clock($day.' 10:00');
            $this->paper('damage', '6');
        }
        $this->clock('2026-12-20 12:00');
        $this->paper('damage', '12');
        $this->assertSame(0, $this->look()); // ৳960 is under the least

        $this->paper('damage', '10', '2026-12-15');
        $this->assertSame(1, $this->look());
        $w = $this->warning('stock_loss');
        // Five times ৳480 in the five months the item was there before.
        $this->assertSame([176000, 48000, 5], [$w->amount_paisa, $w->fact('usual'), $w->fact('months')]);
        $this->assertStringContainsString('মাসে গড়ে ৳৪৮০.০০-এর মতো হতো', $this->says('stock_loss'));

        // A month later it is over by itself.
        $this->clock('2027-01-25 12:00');
        $this->look();
        $this->assertSame([], $this->kinds());
    }

    public function test_goods_sold_under_their_cost_are_summed_for_the_item(): void
    {
        $this->only('stock');
        $this->sell('10', '79'); // one percent: rounding of a bargain
        $this->sell('5', '60');
        $last = $this->sell('20', '70');
        $this->assertSame(1, $this->look());
        $w = $this->warning('under_cost');
        $this->assertSame([30000, 2, 200000, 170000], [$w->amount_paisa, $w->fact('times'), $w->fact('cost'), $w->fact('net')]);
        $this->assertStringContainsString('২ বার কেনা দামের কমে বিক্রি লেখা হয়েছে', $this->says('under_cost'));
        $this->assertSame((string) $last->getKey(), $w->voucher_id);
    }

    public function test_stock_below_zero_goes_when_the_purchase_is_written_and_many_are_one(): void
    {
        $this->only('stock');
        $rice = $this->goods('চাল', 5, 50);
        $this->sell('8', '90', $rice, Posting::SYNC);
        $this->assertSame(1, $this->look());
        $this->assertStringContainsString('চাল খাতায় আছে −৩ ', $this->says('stock_below'));
        $this->assertStringContainsString('শূন্যের নিচে', $this->says('stock_below'));

        OpeningStock::create($this->business, [['item_id' => $rice->id, 'store_id' => $this->home->id, 'qty' => '10', 'unit_id' => $this->kg(), 'rate' => '50']], '2026-12-20', userId: (string) $this->user->getKey());
        $this->look();
        $this->assertNotContains('stock_below', $this->kinds());

        config(['hisabdali.book_warnings.stock_many' => 1]);
        DB::table('stock_balances')->update(['qty_base' => -2]);
        $this->look();
        $w = $this->warning('stock_below');
        $this->assertSame([null, 2], [$w->item_id, $w->fact('count')]);
        $this->assertSame('২টি পণ্যের মজুদ খাতায় শূন্যের নিচে। মাল আসা বা কেনা লেখা বাদ পড়ছে কি না মিলিয়ে দেখুন।', $this->says('stock_below'));
        $this->assertSame(route('panel.stock.index', ['short' => 1]), WarningText::links($w)[0]['url']);
    }

    public function test_the_value_of_the_stock_against_the_ledger(): void
    {
        $this->only('stock');
        Posting::post($this->business, '2026-12-20', ['1200' => ['debit' => 500000], '3010' => ['credit' => 500000]], ['type' => 'manual_journal', 'id' => (string) Str::uuid()], memo: 'হাতে লেখা');
        $this->assertSame(1, $this->look());
        $this->assertSame([500000, 8000000, 8500000], [$this->warning('stock_value')->amount_paisa, $this->warning('stock_value')->fact('stock'), $this->warning('stock_value')->fact('ledger')]);
        $this->assertStringContainsString('ফারাক ৳৫,০০০.০০', $this->says('stock_value'));
    }

    public function test_cash_that_was_counted_short_and_cash_below_zero(): void
    {
        $this->only('cash');
        $cash = Account::withoutGlobalScope('business')->findOrFail($this->account('1010'));
        $this->sell('10', '110');
        $book = CashCounts::book($cash);
        $count = CashCounts::save($this->business, $cash, $book - 30000, $book, [], true, 'গুনে কম পাওয়া গেছে', (string) $this->user->getKey());
        CashCounts::save($this->business, $cash, $book - 30000 + 500, $book - 30000, [], false, null, (string) $this->user->getKey()); // ৳5
        $this->assertSame(1, $this->look());
        $this->assertSame([30000, (string) $count->getKey()], [$this->warning('cash_count')->amount_paisa, $this->warning('cash_count')->cash_count_id]);
        $this->assertStringContainsString('৳৩০০.০০ কম', $this->says('cash_count'));
        CashCounts::reverse($count, 'আবার গুনে ঠিক পাওয়া গেছে', (string) $this->user->getKey());
        $this->assertSame([], $this->kinds());

        $this->spend('5110', 5000);
        $this->assertSame(1, $this->look());
        $this->assertStringContainsString('নগদ টাকা খাতায় এখন −৳৩,৯০০.০০', $this->says('cash_below'));
        $this->spend('5110', 100);
        $this->look();
        $this->assertSame(400000, $this->warning('cash_below')->amount_paisa);
        $this->assertSame(1, BookWarning::withoutGlobalScope('business')->where('kind', 'cash_below')->count());
    }
}
