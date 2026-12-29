<?php

namespace App\Modules\FactoryBuyers\Tests;

use App\Models\Voucher;
use App\Modules\FactoryBuyers\Models\FactoryBuyerMake;
use App\Modules\FactoryBuyers\Models\FactoryBuyerOrder;
use App\Modules\FactoryBuyers\Support\BuyerBook;
use App\Modules\FactoryBuyers\Support\BuyerOrders;
use App\Modules\FactoryOrders\Models\FactoryOrder;
use App\Modules\FactoryOrders\Support\Orders;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M70.05 Orders of buyers from the first word to the last piece, and what is taken back. Added by hand (batch 42). */
class BuyerOrdersTest extends TestCase
{
    use BuyerSetup;
    use RefreshDatabase;

    public function test_an_order_is_an_ordinary_sales_order_with_its_advance(): void
    {
        $key = (string) Str::uuid();
        $order = $this->buys(['form_key' => $key, 'paid' => '5000', 'discount_value' => '10', 'place' => 'Shop 7, Lake Road', 'buyer_number' => 'PO-12', 'packing' => '25 to a carton']);
        $this->assertSame((string) $order->id, (string) $this->buys(['form_key' => $key])->id);
        $this->assertSame([1, 1], [FactoryBuyerOrder::query()->count(), Voucher::query()->where('voucher_type', 'collection')->count()]);
        // 100 x 150 + 50 x 40 = 17000 less 10%.
        $this->assertSame([Quotation::ORDERED, 1530000], [$order->quotation->status, (int) $order->quotation->total_paisa]);
        $of = $this->of($order);
        $this->assertSame(['new', 1530000, 500000, 1030000, 500000], [$of['state'], $of['total'], $of['paid'], $of['due'], $of['free']]);
        $this->assertSame([-500000, 0], [$this->owes($order), $this->net('4010')]);
        // The place is never readable in the table nor told in the log.
        $this->assertStringNotContainsString('Lake Road', DB::table('factory_buyer_orders')->value('place').json_encode(DB::table('audit_logs')->get()));
        $this->assertSame('Shop 7, Lake Road', $order->fresh()->place);

        foreach (['no_lines' => ['lines' => []], 'whole' => ['lines' => [$this->line('mug', '1.5', '40')]], 'paid_over' => ['paid' => '17001'], 'same_name' => ['party_mobile' => null]] as $reason => $bad) {
            $this->assertSame($reason, $this->refused(fn () => $this->buys($bad)));
        }
    }

    public function test_a_piece_in_the_store_is_promised_to_one_order_only_and_what_is_missing_is_given_to_production(): void
    {
        $second = $this->buys(['needed_on' => '2027-01-25']);
        $first = $this->buys(['needed_on' => '2027-01-18', 'party_name' => 'Rahim Traders', 'party_mobile' => '+8801712345679', 'lines' => [$this->line('bucket', '40', '150')]]);
        $this->assertSame([[40, 0, 40, 0, 0], [100, 0, 20, 0, 80], [50, 0, 0, 0, 50]], [$this->where($first, 'bucket'), $this->where($second, 'bucket'), $this->where($second, 'mug')]);

        $this->bom('bucket', '100', ['grain' => ['45', 'kg'], 'handle' => ['100', 'piece']]);
        $key = (string) Str::uuid();
        $this->assertSame(1, $this->produces($second, ['bucket' => '80'], $key));
        $this->produces($second, ['bucket' => '80'], $key);
        $make = FactoryBuyerMake::query()->sole();
        $this->assertSame([80000, 2, null, 'making'], [$make->production->milli(), $make->production->lines()->count(), $make->production->for_whom, $this->of($second)['state']]);
        $this->assertSame([100, 0, 20, 80, 0], $this->where($second, 'bucket'));
        // Several times is fine.
        $this->produces($second, ['mug' => '30']);
        $this->produces($second, ['mug' => '20']);
        $this->assertSame([[50, 0, 0, 50, 0], 3], [$this->where($second, 'mug'), FactoryBuyerMake::query()->count()]);

        // Made: it is in the store and no longer being made.
        $this->stock('grain', 100, 10000);
        $this->stock('handle', 100, 500);
        $this->make($make->production, 50);
        $this->assertSame([100, 0, 70, 30, 0], $this->where($second, 'bucket'));

        $rows = collect(BuyerBook::toMake($this->business))->keyBy('name');
        $this->assertSame([140, 0, 110, 30, 0, 2, '2027-01-18'], [...array_map(fn (string $k) => intdiv($rows['Bucket'][$k], 1000), ['ordered', 'given', 'store', 'making', 'short']), $rows['Bucket']['orders'], $rows['Bucket']['first']]);
        // Called off production is missing again; nobody else is told it is coming.
        Orders::cancel(FactoryOrder::query()->where('item_id', $this->goods['mug'])->where('qty', '30')->sole(), 'machine is broken');
        $this->assertSame([[50, 0, 0, 20, 30], 30000], [$this->where($second, 'mug'), collect(BuyerBook::toMake($this->business))->firstWhere('name', 'Mug')['short']]);
        $this->assertSame('none_make', $this->refused(fn () => $this->produces($second, ['mug' => '0'])));
    }

    public function test_what_is_made_for_nobody_or_for_an_order_that_is_off_is_there_for_the_next(): void
    {
        $one = $this->buys(['lines' => [$this->line('mug', '50', '40')]]);
        $two = $this->buys(['needed_on' => '2027-01-22', 'lines' => [$this->line('mug', '70', '40')]]);
        $this->order('mug', 10);
        $this->produces($one, ['mug' => '60']);
        // 60 for the first: 50 for itself; 10 more and the 10 for nobody go to the second.
        $this->assertSame([[50, 0, 0, 50, 0], [70, 0, 0, 20, 50]], [$this->where($one, 'mug'), $this->where($two, 'mug')]);
        BuyerOrders::callOff($this->business, $one, ['form_key' => (string) Str::uuid(), 'word' => 'shop is closed'], $this->by());
        $this->assertSame([[70, 0, 0, 70, 0], 'cancelled'], [$this->where($two, 'mug'), $this->of($one)['state']]);
        $this->assertSame('off', $this->refused(fn () => $this->produces($one, ['mug' => '1'])));
    }

    public function test_goods_go_out_in_parts_and_the_books_say_the_same(): void
    {
        $order = $this->buys(['paid' => '3000']);
        $this->stock('mug', 50, 500);
        $key = (string) Str::uuid();
        $one = $this->gives($order, ['bucket' => '40'], ['form_key' => $key, 'took_by' => 'Driver Salam', 'vehicle' => 'Van']);
        $this->assertSame((string) $one->id, (string) $this->gives($order, ['bucket' => '40'], ['form_key' => $key])->id);
        // 40 x 150 = 6000, 3000 of it from the advance.
        $of = $this->of($order);
        $this->assertSame(['part', 600000, 1700000, 300000, 1400000, 0], [$of['state'], $of['billed'], $of['total'], $of['paid'], $of['due'], $of['free']]);
        $this->assertSame([300000, 20000], [$this->owes($order), $this->held('bucket')[0]]);
        $this->assertStringNotContainsString('Salam', (string) DB::table('factory_buyer_moves')->value('took_by'));

        $this->assertSame('none', $this->refused(fn () => $this->gives($order, ['bucket' => '0'])));
        $this->gives($order, ['mug' => '50', 'bucket' => '20'], ['paid' => '1000']);
        $of = $this->of($order);
        $this->assertSame([1100000, 400000, 700000], [$of['billed'], $of['paid'], $this->owes($order)]);
        $sum = BuyerBook::summary($this->business, '2027-01-01', '2027-01-31', 'buyer');
        // What was billed is what stands on 1100 of these bills; by product it is the same sum.
        $debit = (int) DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->whereIn('e.voucher_id', DB::table('quotation_links')->where('quotation_id', $order->quotation_id)->where('kind', 'invoice')->select('voucher_id'))->where('a.code', '1100')->sum('l.debit');
        $this->assertSame([1100000, 1100000, 1100000], [$debit, $sum['sum']['billed'], BuyerBook::summary($this->business, '2027-01-01', '2027-01-31', 'product')['sum']['billed']]);
        $this->assertSame([['Karim Store', 1, 1700000, 1100000, 0, 400000, 1300000, 0]], array_map(array_values(...), $sum['rows']));
        $this->assertBooksHoldTheStock();
    }

    public function test_more_than_ordered_only_with_a_word_and_it_goes_off_again_with_the_delivery(): void
    {
        $order = $this->buys(['discount_value' => '10', 'lines' => [$this->line('bucket', '50', '150')]]);
        $this->assertSame('more', $this->refused(fn () => $this->gives($order, ['bucket' => '55'])));
        $move = $this->gives($order, ['bucket' => '55'], ['more_word' => 'he asked for five more']);
        // 55 x 150 less 10% = 7425.
        $of = $this->of($order);
        $this->assertSame(['done', 742500, 742500, 742500, [55, 55, 0, 0, 0]], [$of['state'], $of['billed'], $of['total'], $this->owes($order), $this->where($order, 'bucket')]);
        SalesService::reverseSale(Voucher::query()->findOrFail($move->voucher_id), 'wrong bill, made again', $this->by());
        $of = $this->of($order);
        $this->assertSame(['new', 0, 675000, 0, [50, 0, 50, 0, 0]], [$of['state'], $of['billed'], $of['total'], $this->owes($order), $this->where($order, 'bucket')]);
        $this->gives($order, ['bucket' => '50']);
        $this->assertSame('done', $this->of($order)['state']);
        // All given: more still goes, with a word.
        $this->assertSame('more', $this->refused(fn () => $this->gives($order, ['bucket' => '2'])));
        $this->gives($order, ['bucket' => '2'], ['more_word' => 'two were broken']);
        $this->assertSame([52, 702000], [$this->where($order, 'bucket')[1], $this->of($order)['billed']]);
    }

    public function test_money_that_comes_free_by_a_return_is_shown_used_or_given_back(): void
    {
        $order = $this->buys(['paid' => '6000', 'lines' => [$this->line('bucket', '50', '150')]]);
        $bill = Voucher::query()->findOrFail($this->gives($order, ['bucket' => '40'])->voucher_id);
        $this->assertSame([0, 0], [$this->of($order)['free'], $this->owes($order)]);
        SalesService::createReturn($this->business, $bill, ['voucher_date' => '2027-01-14', 'return_reason' => 'handles are broken', 'lines' => [(string) $bill->lines()->whereNotNull('item_id')->value('id') => ['qty' => '10']], 'cash_refund' => '0', 'refund_account_id' => null], $this->by());
        $of = $this->of($order);
        $this->assertSame([600000, 150000, 150000, 0, -150000], [$of['billed'], $of['back'], $of['free'], $of['due'], $this->owes($order)]);
        $this->assertSame(10000, BuyerBook::lines($this->business, $this->again($order))[$this->lineId($order, 'bucket')]['back']);
        // The rest of the order is paid out of it.
        $this->gives($order, ['bucket' => '8']);
        $of = $this->of($order);
        $this->assertSame([30000, 0, -30000], [$of['free'], $of['due'], $this->owes($order)]);
        BuyerOrders::callOff($this->business, $order, ['form_key' => (string) Str::uuid(), 'word' => 'no more needed', 'back' => '200'], $this->by());
        $this->assertSame(['ended', 10000, -10000], [($of = $this->of($order))['state'], $of['over'], $this->owes($order)]);
        $this->assertSame('back_over', $this->refused(fn () => BuyerOrders::settle($this->business, $order, ['form_key' => (string) Str::uuid(), 'back' => '101'], $this->by())));
        BuyerOrders::settle($this->business, $order, ['form_key' => (string) Str::uuid(), 'keep' => '100'], $this->by());
        $this->assertSame([0, 0, -10000], [$this->of($order)['over'], $this->owes($order), $this->net('4090')]);
        // A "given back" that is taken back leaves the money with the order; the money it came from is held meanwhile.
        $this->assertSame('bake_given_back', $this->refused(fn () => SalesService::reverseCollection(Voucher::query()->where('voucher_type', 'collection')->sole(), 'wrong entry', $this->by())));
        Vouchers::reverse(Voucher::query()->where('voucher_type', 'advance_back')->sole(), 'he did not come', $this->by());
        $this->assertSame(20000, $this->of($order)['over']);
        BuyerOrders::resume($this->business, $order);
        $this->assertSame('part', $this->of($order)['state']);
    }

    public function test_goods_that_come_back_after_all_was_paid_free_the_money_too(): void
    {
        $order = $this->buys(['paid' => '1000', 'lines' => [$this->line('bucket', '50', '150')]]);
        $bill = Voucher::query()->findOrFail($this->gives($order, ['bucket' => '50'])->voucher_id);
        // All is delivered: what he pays now is an ordinary collection for the bill.
        BuyerOrders::take($this->business, $order, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14', 'paid' => '6500'], $this->by());
        SalesService::createReturn($this->business, $bill, ['voucher_date' => '2027-01-14', 'return_reason' => 'handles are broken', 'lines' => [(string) $bill->lines()->whereNotNull('item_id')->value('id') => ['qty' => '10']], 'cash_refund' => '0', 'refund_account_id' => null], $this->by());
        $of = $this->of($order);
        $this->assertSame([600000, 750000, 0, 150000, -150000], [$of['total'], $of['paid'], $of['due'], $of['over'], $this->owes($order)]);
        $settle = fn (array $sums) => BuyerOrders::settle($this->business, $order, $sums + ['form_key' => (string) Str::uuid()], $this->by());
        $this->assertSame('back_over', $this->refused(fn () => $settle(['back' => '1501'])));
        $settle(['back' => '1300']);
        $settle(['keep' => '200']);
        $this->assertSame([0, 0, 0, -20000], [$this->of($order)['over'], $this->of($order)['due'], $this->owes($order), $this->net('4090')]);
        $this->assertSame('back_over', $this->refused(fn () => $settle(['back' => '1'])));
        // The money he paid cannot be taken off while a part of it went back; the paper of that taken back, it is his again.
        $paid = Voucher::query()->where('voucher_type', 'collection')->orderByDesc('total_paisa')->first();
        $this->assertSame('bake_given_back', $this->refused(fn () => SalesService::reverseCollection($paid, 'wrong entry', $this->by())));
        Vouchers::reverse(Voucher::query()->where('voucher_type', 'advance_back')->sole(), 'he did not come', $this->by());
        $this->assertSame([-130000, 130000], [$this->owes($order), $this->of($order)['over']]);
    }

    public function test_money_taken_after_the_last_delivery_stays_with_the_order_and_money_from_the_common_page_is_found(): void
    {
        $order = $this->buys(['lines' => [$this->line('bucket', '50', '150')]]);
        $bill = fn () => Voucher::query()->where('voucher_type', 'sale')->where('status', 'posted')->sole();
        $this->gives($order, ['bucket' => '50']);
        BuyerOrders::take($this->business, $order, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14', 'paid' => '5000'], $this->by());
        SalesService::reverseSale($bill(), 'wrong day on the bill', $this->by());
        $this->assertSame([500000, 250000], [$this->of($order)['free'], $this->of($order)['due']]);
        $this->gives($order, ['bucket' => '50']);
        $this->assertSame([0, 250000, 250000], [$this->of($order)['free'], $this->of($order)['due'], $this->owes($order)]);

        // The rest is written on the common page of collections, and all of it comes back.
        $rest = SalesService::createCollection($this->business, ['party_id' => (string) $order->quotation->party_id, 'voucher_date' => '2027-01-14', 'payments' => [['account_id' => (string) SalesBook::cashAccountId($this->business), 'amount' => '2500']], 'allocations' => [(string) $bill()->id => '2500']], $this->by());
        SalesService::createReturn($this->business, $bill(), ['voucher_date' => '2027-01-14', 'return_reason' => 'handles are broken', 'lines' => [(string) $bill()->lines()->whereNotNull('item_id')->value('id') => ['qty' => '50']], 'cash_refund' => '0', 'refund_account_id' => null], $this->by());
        $this->assertSame([750000, -750000], [$this->of($order)['over'], $this->owes($order)]);
        BuyerOrders::settle($this->business, $order, ['form_key' => (string) Str::uuid(), 'back' => '7500'], $this->by());
        $this->assertSame([0, 0, 0], [$this->of($order)['over'], $this->of($order)['due'], $this->owes($order)]);
        $this->assertSame('bake_given_back', $this->refused(fn () => SalesService::reverseCollection($rest, 'wrong entry', $this->by())));
    }

    public function test_the_day_is_changed_and_the_discount_counts_against_who_agreed_to_it(): void
    {
        $order = $this->buys(['discount_value' => '10', 'place' => 'Old place']);
        $clerk = (string) $this->signInStaff($this->business, 'data_entry')->id;
        $this->assertSame('discount_over_limit', $this->refused(fn () => $this->buys(['discount_value' => '10'], $clerk)));
        BuyerOrders::change($this->business, $order, ['needed_on' => '2027-01-22', 'buyer_number' => 'PO-9', 'place' => 'New place', 'packing' => null]);
        $this->assertSame(['2027-01-22', 'PO-9', 'New place'], [$order->fresh()->needed_on->toDateString(), $order->fresh()->buyer_number, $order->fresh()->place]);
        $bill = Voucher::query()->withoutGlobalScope('business')->findOrFail($this->gives($order, ['bucket' => '10'], by: $clerk)->voucher_id);
        $this->assertSame([135000, (string) $this->user->id], [(int) $bill->total_paisa, $bill->metaValue('discount_by')]);
    }
}
