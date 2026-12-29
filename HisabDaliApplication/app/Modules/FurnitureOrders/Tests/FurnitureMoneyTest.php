<?php

namespace App\Modules\FurnitureOrders\Tests;

use App\Models\Voucher;
use App\Modules\FurnitureGoods\Support\FurnitureBook;
use App\Modules\FurnitureMakes\Support\Uses;
use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\FurnitureOrders\Support\FurnitureMoney;
use App\Modules\FurnitureOrders\Support\FurnitureOrders;
use App\Modules\FurnitureOrders\Support\OrderBook;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\People;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M71.01 The money of an order: read from the vouchers, always what the books say. Added by hand (batch 42). */
class FurnitureMoneyTest extends TestCase
{
    use OrderSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOrders();
    }

    public function test_an_advance_is_no_income_until_the_bill(): void
    {
        $order = $this->order(['amount' => '20000']);
        $this->assertSame([-2000000, 0], [$this->owed(), $this->balance('4090')]);
        $this->assertSame([5000000, 2000000, 3000000, 0], $this->sums($order));
        $form = $this->form(['amount' => '5000']);
        $first = FurnitureMoney::take($order, $form, $this->by);
        $this->assertSame((string) $first->id, (string) FurnitureMoney::take($order, $form, $this->by)->id);
        $this->refused('over_left', fn () => FurnitureMoney::take($order, $this->form(['amount' => '25001']), $this->by));
        $this->refused('amount', fn () => FurnitureMoney::take($order, $this->form(['amount' => '0']), $this->by));
        $this->assertBooks();

        // Another order of the same customer does not take this money.
        $other = $this->order();
        FurnitureMoney::bill($other, $this->form(), $this->by);
        $this->assertSame([5000000, 0, 5000000, 0], $this->sums($other));

        $this->clock('2027-01-30 15:00');
        $form = $this->form(['amount' => '5000', 'delivered' => true]);
        FurnitureMoney::bill($order, $form, $this->by);
        FurnitureMoney::bill($order, $form, $this->by);
        $order = $order->fresh();
        $this->assertSame([FurnitureOrder::DELIVERED, 'completed', '2027-01-30'], [$order->state, $order->operation->status, $order->delivered_on->toDateString()]);
        $this->assertSame(2, Voucher::query()->where('voucher_type', 'sale')->count());
        $this->assertSame([5000000, 3000000, 2000000, 0], $this->sums($order));
        // A line for each piece, and the income carries the order.
        $this->assertSame(['খাট, লম্বা ৮৪, চওড়া ৭২ ইঞ্চি, সেগুন', 'চেয়ার, মেহগনি'], DB::table('voucher_lines')->where('voucher_id', $order->voucher_id)->where('line_kind', 'item')->orderBy('created_at')->orderBy('id')->pluck('description')->sort()->values()->all());
        $this->assertSame(5000000, (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.account_type', 'income')->where('ledger_lines.operation_id', $order->operation_id)->sum('credit'));
        $this->assertBooks();
        $this->assertSame(7000000, (int) OrderBook::owing($this->shop)->sum('due'));

        FurnitureMoney::take($order, $this->form(['amount' => '20000']), $this->by);
        $this->assertSame([5000000, 5000000, 0, 0], $this->sums($order));
        $this->assertBooks();
    }

    public function test_the_bill_first_and_the_delivery_later(): void
    {
        $order = $this->order();
        $this->clock('2027-01-20 10:00');
        $this->refused('bill_day', fn () => FurnitureMoney::bill($order, $this->form(['billed_on' => '2027-01-15']), $this->by));
        $this->refused('bill_day', fn () => FurnitureMoney::bill($order, $this->form(['billed_on' => '2027-01-21']), $this->by));
        FurnitureMoney::bill($order, $this->form(), $this->by);
        $this->assertSame([FurnitureOrder::ORDERED, true], [$order->fresh()->state, $order->fresh()->isBilled()]);
        FurnitureOrders::step($order, FurnitureOrder::MAKING);
        FurnitureOrders::step($order, FurnitureOrder::READY);
        FurnitureOrders::deliver($order);
        $this->assertSame([FurnitureOrder::DELIVERED, '2027-01-20'], [$order->fresh()->state, $order->fresh()->delivered_on->toDateString()]);
        FurnitureOrders::undoDelivery($order);
        $this->assertSame([FurnitureOrder::READY, 'active', null], [$order->fresh()->state, $order->fresh()->operation->status, $order->fresh()->delivered_on]);
        $this->assertSame(5000000, $this->owed());
        // Straight from "ordered", without a step in between.
        $quick = $this->order();
        FurnitureMoney::bill($quick, $this->form(['delivered' => true]), $this->by);
        $this->assertSame('completed', $quick->fresh()->operation->status);
        $this->assertBooks();
    }

    public function test_a_bill_taken_back_here_or_from_any_page(): void
    {
        $order = $this->order(['amount' => '10000']);
        FurnitureMoney::bill($order, $this->form(['delivered' => true]), $this->by);
        $this->assertSame(4000000, $this->owed());
        $this->refused('reason', fn () => FurnitureMoney::undoBill($order, 'x', $this->by));
        FurnitureMoney::undoBill($order, 'দাম ভুল ছিল', $this->by);
        $this->assertSame([FurnitureOrder::READY, null, null], [$order->fresh()->state, $order->fresh()->voucher_id, $order->fresh()->billed_on]);
        $this->assertSame([-1000000, 1000000], [$this->owed(), FurnitureMoney::figures($order->fresh())['free']]);
        $this->refused('not_billed', fn () => FurnitureMoney::undoBill($order->fresh(), 'আবার তুলি', $this->by));

        FurnitureMoney::bill($order, $this->form(['delivered' => true]), $this->by);
        Vouchers::reverse($order->fresh()->bill, 'ভুল করে বিল করা হয়েছে', $this->by);
        $this->assertSame(FurnitureOrder::READY, $order->fresh()->state);
        $this->assertSame([5000000, 1000000, 4000000, 0], $this->sums($order));
        $this->assertBooks();
    }

    public function test_calling_off_with_what_is_kept_and_given_back(): void
    {
        $order = $this->order(['amount' => '10000']);
        $paid = FurnitureMoney::own([(string) $order->id])->sole();
        $cash = $this->balance('1010');
        $this->refused('reason', fn () => FurnitureMoney::callOff($order, $this->form(['reason' => '']), $this->by));
        $this->refused('keep_over', fn () => FurnitureMoney::callOff($order, $this->form(['reason' => 'লাগবে না', 'keep_paisa' => 400000, 'back_paisa' => 600001]), $this->by));
        FurnitureMoney::callOff($order, $this->form(['reason' => 'লাগবে না', 'keep_paisa' => 300000, 'back_paisa' => 500000]), $this->by);
        FurnitureMoney::callOff($order, $this->form(['reason' => 'লাগবে না', 'keep_paisa' => 300000]), $this->by);
        $order = $order->fresh();
        $this->assertSame([FurnitureOrder::CANCELLED, 'cancelled'], [$order->state, $order->operation->status]);
        $this->assertSame([-300000, $cash - 500000, -200000], [$this->balance('4090'), $this->balance('1010'), $this->owed()]);
        $this->assertSame(200000, (int) OrderBook::owing($this->shop)->sum('over'));
        $this->refused('cancelled', fn () => FurnitureMoney::take($order, $this->form(['amount' => '1']), $this->by));
        $this->assertBooks();

        // The rest later; the same form twice pays once.
        $key = (string) Str::uuid();
        $this->refused('back_over', fn () => FurnitureMoney::settleOver($order, 200001, false, null, $this->by, $key));
        FurnitureMoney::settleOver($order, 150000, false, null, $this->by, $key);
        FurnitureMoney::settleOver($order, 150000, false, null, $this->by, $key);
        FurnitureMoney::settleOver($order, 50000, true, null, $this->by, (string) Str::uuid());
        $this->assertSame([0, -350000], [$this->owed(), $this->balance('4090')]);
        $this->refused('nothing_left', fn () => FurnitureMoney::settleOver($order, 1, true, null, $this->by, (string) Str::uuid()));
        $this->assertSame(350000, OrderBook::results($this->shop, [$order])[(string) $order->id]['price']);

        // Money that went back cannot be taken off a second time; papers taken back elsewhere free it.
        try {
            Vouchers::reverse($paid->fresh(), 'ভুল করে লেখা হয়েছিল', $this->by);
            $this->fail('Taken back twice.');
        } catch (VoucherException $e) {
            $this->assertStringNotContainsString('.errors.', $e->getMessage());
        }

        foreach (Voucher::query()->whereIn('voucher_type', ['advance_back', 'income'])->get() as $paper) {
            Vouchers::reverse($paper, 'ভুল করে লেখা হয়েছিল', $this->by);
        }

        $this->assertSame([-1000000, 1000000], [$this->owed(), FurnitureMoney::figures($order->fresh())['over']]);
        $this->assertBooks();
    }

    public function test_goods_taken_back_free_the_money(): void
    {
        $order = $this->order(['amount' => '50000']);
        FurnitureMoney::bill($order, $this->form(['delivered' => true]), $this->by);
        $line = DB::table('voucher_lines')->where('voucher_id', $order->fresh()->voucher_id)->where('description', 'like', 'চেয়ার%')->value('id');
        SalesService::createReturn($this->shop, $order->fresh()->bill, ['voucher_date' => '2027-01-16', 'return_reason' => 'এক পা ছোট', 'lines' => [(string) $line => ['qty' => '1']], 'refunds' => []], $this->by);
        $this->assertSame([4500000, 5000000, 0, 500000], $this->sums($order));
        $this->assertBooks();
        FurnitureMoney::settleOver($order->fresh(), 500000, false, null, $this->by, (string) Str::uuid());
        $this->assertSame([4500000, 4500000, 0, 0], $this->sums($order));
        $this->assertSame(0, $this->owed());
        $this->assertSame(4500000, OrderBook::results($this->shop, [$order->fresh()])[(string) $order->id]['price']);
        $this->assertBooks();
    }

    public function test_money_of_the_common_page_that_is_over_can_go_back_from_the_order(): void
    {
        $order = $this->order();
        FurnitureMoney::bill($order, $this->form(['delivered' => true]), $this->by);
        $bill = $order->fresh()->bill;
        $paid = SalesService::createCollection($this->shop, ['party_id' => (string) $this->hasan->getKey(), 'voucher_date' => '2027-01-16', 'payments' => [['account_id' => $this->cash, 'amount' => '50000']], 'allocations' => [(string) $bill->id => '50000']], $this->by);
        $line = DB::table('voucher_lines')->where('voucher_id', $bill->id)->where('description', 'like', 'চেয়ার%')->value('id');
        SalesService::createReturn($this->shop, $bill, ['voucher_date' => '2027-01-16', 'return_reason' => 'এক পা ছোট', 'lines' => [(string) $line => ['qty' => '1']], 'refunds' => []], $this->by);
        $this->assertSame([4500000, 5000000, 0, 500000], $this->sums($order));
        FurnitureMoney::settleOver($order->fresh(), 300000, false, null, $this->by, (string) Str::uuid());
        FurnitureMoney::settleOver($order->fresh(), 200000, true, null, $this->by, (string) Str::uuid());
        $this->assertSame([4500000, 4500000, 0, 0], $this->sums($order));
        $this->assertSame([0, -200000], [$this->owed(), $this->balance('4090')]);
        $this->assertBooks();

        try {
            Vouchers::reverse($paid->fresh(), 'ভুল করে লেখা হয়েছিল', $this->by);
            $this->fail('Taken back twice.');
        } catch (VoucherException $e) {
            $this->assertSame('furniture_given_back', $e->codeKey);
        }

        Vouchers::reverse(Voucher::query()->where('voucher_type', 'advance_back')->sole(), 'ভুল করে লেখা হয়েছিল', $this->by);
        // It was never money of this order: it stands for the customer.
        $this->assertSame([-300000, 0], [$this->owed(), FurnitureMoney::figures($order->fresh())['over']]);
    }

    public function test_free_money_pays_the_bill_again_when_another_payment_is_taken_back(): void
    {
        $order = $this->order(['amount' => '30000']);
        $this->clock('2027-01-16 11:05');
        $second = FurnitureMoney::take($order, $this->form(['amount' => '15000']), $this->by);
        FurnitureMoney::bill($order, $this->form(['delivered' => true]), $this->by);
        // The rest came on the common page of collections.
        $third = SalesService::createCollection($this->shop, ['party_id' => (string) $this->hasan->getKey(), 'voucher_date' => '2027-01-16', 'payments' => [['account_id' => $this->cash, 'amount' => '5000']], 'allocations' => [(string) $order->fresh()->voucher_id => '5000']], $this->by);
        $line = DB::table('voucher_lines')->where('voucher_id', $order->fresh()->voucher_id)->where('description', 'like', 'চেয়ার%')->value('id');
        SalesService::createReturn($this->shop, $order->fresh()->bill, ['voucher_date' => '2027-01-16', 'return_reason' => 'এক পা ছোট', 'lines' => [(string) $line => ['qty' => '1']], 'refunds' => []], $this->by);
        FurnitureMoney::settleOver($order->fresh(), 100, true, null, $this->by, (string) Str::uuid());
        $state = fn () => [SalesBook::openOn($order->fresh()->bill), FurnitureMoney::figures($order->fresh())['free'], $this->owed()];
        $this->assertSame([0, 499900, -499900], $state());
        Vouchers::reverse($third, 'ভুল করে লেখা হয়েছিল', $this->by);
        $this->assertSame([100, 0, 100], $state());
        Vouchers::reverse($second, 'ভুল করে লেখা হয়েছিল', $this->by);
        $this->assertSame([1500100, 0, 1500100], $state());
        $this->assertBooks();
    }

    public function test_cost_and_what_is_left_are_those_of_the_ledger(): void
    {
        $order = $this->order();
        $category = SalesBook::accountId((string) $this->shop->getKey(), '5120');
        CategoryVouchers::record($this->shop, 'expense', ['voucher_date' => '2027-01-16', 'payments' => [['account_id' => $this->cash, 'amount_paisa' => 70000]], 'operation_id' => (string) $order->operation_id, 'lines' => [['account_id' => $category, 'amount_paisa' => 70000, 'operation_id' => (string) $order->operation_id]]], $this->by);
        $of = fn () => OrderBook::results($this->shop, [$order->fresh()])[(string) $order->id];
        $r = $of();
        $this->assertSame([5000000, 70000, 70000, 4930000, false], [$r['price'], $r['others'], $r['cost'], $r['left'], $r['final']]);
        FurnitureMoney::bill($order, $this->form(['delivered' => true]), $this->by);
        $r = $of();
        $this->assertSame([5000000, 4930000, true], [$r['price'], $r['left'], $r['final']]);
        $net = (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->whereIn('accounts.account_type', ['income', 'expense'])->where('ledger_lines.operation_id', $order->operation_id)->sum(DB::raw('credit - debit'));
        $this->assertSame($net, $r['left']);
    }

    public function test_goods_used_and_wages_are_in_the_cost(): void
    {
        $this->seed(UnitConversionSeeder::class);
        $this->modules(['M79']);
        $item = Item::query()->findOrFail(FurnitureBook::add($this->shop, ['kind' => 'hardware', 'name' => 'কবজা', 'unit' => 'piece'], $this->by)->item_id);
        StockAccounts::ensureBooks($this->shop);
        $source = ['type' => 'test', 'id' => (string) Str::uuid()];
        StockService::move($this->shop, [['item' => $item, 'store' => Stores::ensureDefault($this->shop), 'type' => 'opening', 'qty_base' => 10000, 'total_paisa' => 100000]], $source, '2027-01-01');
        Posting::post(business: $this->shop, date: '2027-01-01', lines: [StockAccounts::stockAccount($this->shop, $item) => ['debit' => 100000], '3030' => ['credit' => 100000]], source: $source, memo: 'test', userId: $this->by);

        $order = $this->order();
        $op = (string) $order->operation_id;
        Uses::write($this->shop, $op, [['item_id' => (string) $item->id, 'qty' => '4']], ['form_key' => (string) Str::uuid(), 'day' => '2027-01-16'], $this->by);
        $maker = People::add($this->shop, ['name' => 'কারিগর সুমন']);
        Entries::write($this->shop, 'furniture', ['party_id' => (string) $maker->id, 'day' => '2027-01-16', 'kind' => 'job', 'operation_id' => $op, 'step' => 'পালিশ', 'amount_paisa' => 250000], $this->by);
        $r = OrderBook::results($this->shop, [$order])[(string) $order->id];
        $this->assertSame([40000, 0, 250000, 0, 290000, 4710000, false], [$r['goods'], $r['wages'], $r['open'], $r['others'], $r['cost'], $r['left'], $r['final']]);
        $this->assertSame(Uses::of($this->shop, [$op])[$op], $r['goods']);

        foreach (['bn', 'en'] as $locale) {
            $this->owner->forceFill(['locale' => $locale])->save();
            app()->setLocale($locale);
            $this->clean($this->get(route('panel.furniture_orders.show', $order)))->assertSee('কারিগর সুমন')->assertSee('কবজা')->assertSee(__('furniture_orders.result.not_final'));
        }

        // Without the keys for money no sum of goods, wages or prices is on the page.
        $this->only(['commerce.furniture.order.view', 'commerce.furniture.order.manage', 'commerce.furniture.make.view']);
        $this->assertStringNotContainsString('৳', (string) $this->clean($this->get(route('panel.furniture_orders.show', $order)))->getContent());
    }

    public function test_an_order_without_a_price_and_the_vat_before_the_bill(): void
    {
        $gift = $this->order(['pieces' => [['what' => 'টুল', 'qty' => 1, 'price_paisa' => 0]]]);
        FurnitureMoney::bill($gift, $this->form(['delivered' => true]), $this->by);
        $this->assertSame([FurnitureOrder::DELIVERED, null], [$gift->fresh()->state, $gift->fresh()->voucher_id]);
        FurnitureMoney::undoBill($gift, 'ভুল চাপ', $this->by);
        $this->assertSame(FurnitureOrder::READY, $gift->fresh()->state);

        $rate = VatRate::query()->forceCreate(['business_id' => $this->shop->getKey(), 'name' => '১৫%', 'percent' => 15, 'kind' => 'standard', 'active' => true]);
        $this->shop->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered', 'default_rate_id' => (string) $rate->getKey(), 'prices_include_vat' => false]] + (array) $this->shop->fresh()->settings])->save();
        $order = $this->order(['discount_type' => 'amount', 'discount_value' => '333.33']);
        $told = FurnitureMoney::figures($order);
        $this->assertGreaterThan(0, $told['vat']);
        $this->assertSame($told['total'], FurnitureMoney::asked($order)['total']);
        FurnitureMoney::take($order, $this->form(['amount' => Money::toTaka($told['due'])]), $this->by);
        FurnitureMoney::bill($order, $this->form(), $this->by);
        $after = FurnitureMoney::figures($order->fresh());
        $this->assertSame([$told['total'], $told['vat'], 0, 0], [$after['total'], $after['vat'], $after['due'], $this->owed()]);
    }
}
