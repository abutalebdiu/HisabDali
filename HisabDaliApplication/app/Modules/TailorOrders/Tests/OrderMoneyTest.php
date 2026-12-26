<?php

namespace App\Modules\TailorOrders\Tests;

use App\Models\Operation;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\StockService;
use App\Modules\TailorMeasures\Support\TailorException;
use App\Modules\TailorOrders\Models\TailorBill;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Modules\TailorOrders\Support\OrderMoney;
use App\Modules\TailorOrders\Support\OrderReport;
use App\Modules\TailorOrders\Support\Orders;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M62.02, M62.03 Orders and their money: the running number, cloth out of the stock, advances that are no income, bills of a part, undoing on any page, calling off. Added by hand (batch 37). */
class OrderMoneyTest extends TestCase
{
    use RefreshDatabase;
    use TailorSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTailor();
    }

    private function refused(string $key, \Closure $do): void
    {
        try {
            $do();
        } catch (TailorException $e) {
            $this->assertSame($key, $e->reason());
            $this->assertStringNotContainsString('errors.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$key);
    }

    private function left(): int
    {
        return StockService::onHand((string) $this->cloth->getKey());
    }

    private function wantsCloth(int $qty = 3): array
    {
        return ['cloth' => 'shop', 'cloth_item_id' => (string) $this->cloth->getKey(), 'cloth_qty' => (string) $qty];
    }

    public function test_an_order_gets_its_number_tags_and_day_and_a_form_counts_once(): void
    {
        $key = (string) Str::uuid();
        $order = $this->order(more: ['form_key' => $key]);
        $this->assertSame($order->getKey(), $this->order(more: ['form_key' => $key])->getKey());
        $this->assertSame([1, 'planned', '2027-01-02', 115000], [$order->serial, $order->state, $order->due_on->toDateString(), $order->total_paisa]);
        $this->assertSame(['1-1', '1-2', '1-3'], $order->pieces()->pluck('tag')->all());
        $this->assertStringStartsWith('TO-', $order->code());
        $this->assertSame(Operation::TAILOR_ORDER, $order->operation->operation_type);
        $this->assertSame(2, $this->order([$this->sew($this->pyjama)])->serial);
        $this->assertSame([1150, 0, 1150], $this->sums($order));
        $this->assertSame(0, $this->income());
    }

    public function test_an_advance_is_no_income_and_the_bills_take_it(): void
    {
        $order = $this->order(more: ['amount' => '500', 'discount_type' => 'amount', 'discount_value' => '100', 'urgent' => true, 'urgent_paisa' => 5000]);
        // 1150 + 50 - 100
        $this->assertSame([1100, 500, 600], $this->sums($order));
        $this->assertSame([-50000, 0], [$this->balance('1100', (string) $this->malek->getKey()), $this->income()]);

        $this->steps($order, 3, [1, 3]);
        $this->assertSame('active', $order->state);
        $this->refused('not_ready', fn () => $this->give($order));
        $first = $this->give($order, [1]);
        // 450 of 1200 with the urgent 50 = 500; share of the discount 500/1200 of 100 = 41.66
        $this->assertSame([45000, 5000, 4167], [$first->sewing_paisa, $first->urgent_paisa, $first->discount_paisa]);
        $this->assertSame([1100, 500, 600], $this->sums($order));
        $this->assertSame(45833, $this->income());
        $this->assertSame('active', $order->refresh()->state);

        $this->steps($order, 3, [2]);
        $this->assertSame('ready', $order->state);
        $this->refused('over_left', fn () => $this->give($order, [2, 3], ['amount' => '600.01']));
        $second = $this->give($order, [2, 3], ['amount' => '600']);
        $this->assertSame(10000, $first->discount_paisa + $second->discount_paisa);
        $this->assertSame([1100, 1100, 0], $this->sums($order));
        $this->assertSame([110000, 0, 110000], [$this->income(), $this->balance('1100', (string) $this->malek->getKey()), $this->balance('1010')]);
        $this->assertSame('delivered', $order->refresh()->state);
        $this->assertSame('delivered', $order->operation->refresh()->status);

        $period = ReportPeriod::fromRequest(Request::create('/x', 'GET', ['from' => '2026-12-01', 'to' => '2026-12-31']));
        foreach (['day', 'garment'] as $by) {
            $this->assertSame($this->income(), OrderReport::report($this->shop, $period, $by)['sums']['income'], $by);
        }
        $this->assertSame(110000, OrderReport::report($this->shop, $period, 'day')['sums']['money']);
        $this->assertSame(0, OrderReport::owed($this->shop)['sum']);
    }

    public function test_cloth_of_the_shop_leaves_the_stock_with_the_order_and_is_paid_first(): void
    {
        $order = $this->order([$this->sew($this->panjabi, 1, $this->wantsCloth())], ['amount' => '500']);
        $this->assertSame(37000, $this->left());
        $this->assertSame([900, 500, 400], $this->sums($order));
        $money = OrderMoney::figures($order);
        $this->assertSame([45000, 5000], [$money['cloth'], $money['free']], 'cloth is paid, the rest waits for the sewing');
        $this->assertSame(45000, $this->income(), 'the cloth is sold, the sewing not yet');
        OrderMoney::take($order, ['form_key' => $key = (string) Str::uuid(), 'amount' => '100'], $this->by);
        OrderMoney::take($order, ['form_key' => $key, 'amount' => '100'], $this->by);
        $this->assertSame([900, 600, 300], $this->sums($order));
        $this->steps($order);
        $this->give($order);
        $this->assertSame([900, 600, 300], $this->sums($order));
        $this->assertSame(30000, $this->balance('1100', (string) $this->malek->getKey()));
        $this->assertSame(30000, OrderReport::owed($this->shop)['sum']);

        // Money on the common page of collections counts too.
        SalesService::createCollection($this->shop, ['party_id' => (string) $this->malek->getKey(), 'voucher_date' => '2026-12-26', 'payments' => [['account_id' => $this->cash, 'amount' => '300']]], $this->by);
        $this->assertSame([900, 900, 0], $this->sums($order));
    }

    public function test_a_delivery_taken_back_on_any_page_brings_the_clothes_back(): void
    {
        $order = $this->steps($this->order(more: ['amount' => '200']));
        $bill = $this->give($order, null, ['amount' => '300']);
        $this->assertSame([1150, 500, 650], $this->sums($order));
        SalesService::reverseSale($bill->voucher, 'ভুল হয়েছে', $this->by);
        $this->assertSame([TailorBill::REVERSED, 'ready'], [$bill->refresh()->state, $order->refresh()->state]);
        $this->assertSame([3, 0], [$order->pieces()->where('step', 'done')->count(), $order->pieces()->whereNotNull('bill_id')->count()]);
        $this->assertSame([1150, 500, 650], $this->sums($order));
        $this->assertSame([0, 50000], [$this->income(), OrderMoney::figures($order)['free']]);

        $again = $this->give($order);
        $this->assertSame([1150, 500, 650], $this->sums($order));
        OrderMoney::undo($again, 'ভুল কাপড়', $this->by);
        $this->refused('reversed', fn () => OrderMoney::undo($again->refresh(), 'ভুল কাপড়', $this->by));
        $this->assertSame('ready', $order->refresh()->state);
        $this->assertSame(0, $this->income());
    }

    public function test_called_off_before_cutting_cloth_and_money_go_back(): void
    {
        $order = $this->order([$this->sew($this->panjabi, 1, $this->wantsCloth())], ['amount' => '700']);
        $form = ['form_key' => (string) Str::uuid(), 'reason' => 'গ্রাহক চাননি', 'cloth_back' => true];
        $this->refused('back_over', fn () => Orders::cancel($order, ['back_paisa' => 70100] + $form, $this->by));
        $this->assertSame('planned', $order->refresh()->state, 'nothing is half done');
        Orders::cancel($order, ['back_paisa' => 50000] + $form, $this->by);
        $this->assertSame(['cancelled', 'cancelled'], [$order->state, $order->operation->refresh()->status]);
        $this->assertSame([40000, 0, 20000], [$this->left(), $this->income(), OrderMoney::figures($order)['over']]);
        $this->assertSame([-20000, 20000], [$this->balance('1100', (string) $this->malek->getKey()), $this->balance('1010')]);

        // The money that came in cannot be taken off a second time.
        $paid = OrderMoney::own([(string) $order->getKey()])->first();
        try {
            SalesService::reverseCollection($paid, 'ভুল', $this->by);
            $this->fail('given back twice');
        } catch (VoucherException) {
            $this->assertSame(Voucher::POSTED, $paid->refresh()->status);
        }

        OrderMoney::keep($order, 20000, $this->by);
        $this->assertSame([20000, 0, 0], [$this->income(), OrderMoney::figures($order)['over'], $this->balance('1100', (string) $this->malek->getKey())]);
        $this->refused('nothing_left', fn () => OrderMoney::giveBack($order, 100, null, $this->by));

        // Taken back on the common page: it stands for the customer again.
        $kept = Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'income')->sole();
        Vouchers::reverse($kept, 'ভুল হয়েছে', $this->by);
        $this->assertSame(20000, OrderMoney::figures($order)['over']);
    }

    public function test_called_off_after_cutting_he_says_what_is_owed(): void
    {
        $order = $this->order([$this->sew($this->panjabi, 1, $this->wantsCloth(1))], ['amount' => '400']);
        $this->steps($order, 1);
        $form = ['form_key' => (string) Str::uuid(), 'reason' => 'আর লাগবে না'];
        $this->refused('cut', fn () => Orders::cancel($order, ['cloth_back' => true] + $form, $this->by));
        Orders::cancel($order, ['charge_paisa' => 20000, 'back_paisa' => 5000] + $form, $this->by);
        // Cloth 150, work 200, paid 400, 50 back.
        $this->assertSame([35000, 0], [$this->income(), $this->balance('1100', (string) $this->malek->getKey())]);
        $this->assertSame([350, 350, 0], $this->sums($order));
        $this->assertSame(39000, $this->left());

        $given = $this->steps($this->order());
        $this->give($given, [1]);
        $this->refused('given', fn () => Orders::cancel($given, $form, $this->by));
    }

    public function test_prices_discounts_and_wrong_days_are_refused(): void
    {
        $this->refused('no_price', fn () => $this->order([$this->sew($this->shirt)], ['own_price' => false]));
        $this->refused('price_right', fn () => $this->order([$this->sew($this->panjabi, 1, ['price_paisa' => 100])], ['own_price' => false]));
        $this->assertSame(100, $this->order([$this->sew($this->shirt, 1, ['price_paisa' => 100])])->total_paisa);
        $this->refused('discount_over', fn () => $this->order(more: ['discount_value' => '1151']));
        $this->refused('empty', fn () => $this->order([]));
        $this->refused('due_past', fn () => $this->order(more: ['due_on' => '2026-12-25']));
        $this->refused('trial_late', fn () => $this->order(more: ['due_on' => '2026-12-30', 'trial_on' => '2026-12-31']));
        $this->refused('over_left', fn () => $this->order(more: ['amount' => '1151']));
        $this->refused('cloth_qty', fn () => $this->order([$this->sew($this->panjabi, 1, $this->wantsCloth(0))]));
        $this->assertSame(1, TailorOrder::query()->withoutGlobalScope('business')->count());

        // A discount above the limit of a helper.
        $helper = $this->only(['commerce.tailoring.order.create']);
        $this->expectException(SalesException::class);
        Orders::create($this->shop, ['party_id' => (string) $this->malek->getKey(), 'lines' => [$this->sew($this->panjabi)], 'form_key' => (string) Str::uuid(), 'discount_type' => 'percent', 'discount_value' => '90'], (string) $helper->getKey());
    }

    public function test_an_order_is_changed_as_long_as_it_can_be(): void
    {
        $order = $this->order();
        [$panjabi, $pyjama] = [$order->lines[0], $order->lines[1]];
        Orders::change($order, ['own_price' => true, 'due_on' => '2027-01-05', 'trial_on' => '2027-01-03', 'lines' => [(string) $panjabi->getKey() => ['pieces' => 3, 'price_paisa' => 40000], (string) $pyjama->getKey() => ['pieces' => 0]]], $this->by);
        $this->assertSame([120000, '2027-01-05', 3], [$order->refresh()->total_paisa, $order->due_on->toDateString(), $order->pieces()->count()]);
        $this->assertSame(['1-1', '1-2', '1-4'], $order->pieces()->pluck('tag')->all(), 'a number is never used again');
        $this->refused('empty', fn () => Orders::change($order, ['lines' => [(string) $panjabi->getKey() => ['pieces' => 0]]], $this->by));
        $this->refused('price_right', fn () => Orders::change($order, ['lines' => [(string) $panjabi->getKey() => ['price_paisa' => 1]]], $this->by));
        $this->steps($order, 1);
        $this->refused('piece_cut', fn () => Orders::change($order, ['lines' => [(string) $panjabi->getKey() => ['pieces' => 1]]], $this->by));
        $this->steps($order, 3, [1]);
        $this->give($order, [1]);
        $this->refused('billed', fn () => Orders::change($order, ['own_price' => true, 'lines' => [(string) $panjabi->getKey() => ['price_paisa' => 1]]], $this->by));
        $this->refused('billed', fn () => Orders::change($order, ['discount_value' => '10'], $this->by));
    }

    public function test_owed_at_the_delivery_minds_the_credit_limit(): void
    {
        $this->malek->forceFill(['credit_limit_paisa' => 10000])->save();
        $order = $this->steps($this->order([$this->sew($this->panjabi)]));

        try {
            $this->give($order);
            $this->fail('over the limit');
        } catch (SalesException $e) {
            $this->assertSame('override_reason', $e->field);
        }

        $this->assertSame(['ready', 0], [$order->refresh()->state, $order->bills()->count()]);
        $this->give($order, null, ['amount' => '400']);
        $this->assertSame([450, 400, 50], $this->sums($order));
        $more = $this->steps($this->order([$this->sew($this->panjabi)]));
        $this->give($more, null, ['override_reason' => 'পুরনো গ্রাহক, শুক্রবার দেবেন']);
        $this->assertSame('delivered', $more->refresh()->state);
    }

    public function test_the_proposed_day_minds_closed_and_full_days(): void
    {
        \App\Modules\TailorMeasures\Support\TailorSettings::save($this->shop, ['closed_days' => [6], 'day_orders' => 1]);
        // 2 January is a Saturday.
        $this->assertSame('2027-01-03', $this->order()->due_on->toDateString());
        $this->assertSame('2027-01-04', $this->order()->due_on->toDateString());
    }

    public function test_a_discount_split_over_deliveries_comes_to_the_paisa_in_any_order(): void
    {
        $order = $this->order([$this->sew($this->panjabi, 3, ['price_paisa' => 33333]), $this->sew($this->pyjama, 2, ['price_paisa' => 10001])], ['urgent' => true, 'urgent_paisa' => 5007, 'discount_type' => 'amount', 'discount_value' => '100.01']);
        $total = (int) $order->total_paisa;
        $this->assertSame(3 * 33333 + 2 * 10001 + 5007 - 10001, $total);
        $order = $this->steps($order);
        $first = $this->give($order, [4]);
        $this->give($order->refresh(), [1, 5]);
        $this->assertSame($total, OrderMoney::figures($order->refresh())['total']);
        // The first one is taken back and goes with another.
        OrderMoney::undo($first, 'Wrong person', $this->by);
        $this->assertSame($total, OrderMoney::figures($order->refresh())['total']);
        $this->give($order->refresh(), [2]);
        $this->give($order->refresh(), [3, 4]);
        $this->assertSame([$total, $total, $total], [OrderMoney::figures($order->refresh())['total'], $this->income(), $this->balance('1100', (string) $this->malek->getKey())]);
        OrderMoney::take($order, ['form_key' => (string) Str::uuid(), 'amount' => Money::toTaka($total)], $this->by);
        $this->assertSame(0, $this->balance('1100', (string) $this->malek->getKey()));
    }

    public function test_money_that_went_back_a_moment_ago_is_not_taken_off_again(): void
    {
        $order = $this->order(null, ['amount' => '500']);
        // Read before somebody else gives the money back.
        $paid = OrderMoney::own([(string) $order->getKey()])->firstOrFail();
        Orders::cancel($order, ['form_key' => (string) Str::uuid(), 'reason' => 'Changed his mind', 'back_paisa' => 50000], $this->by);
        $this->expectException(VoucherException::class);
        Vouchers::reverse($paid, 'Wrong entry', $this->by);
    }
}
