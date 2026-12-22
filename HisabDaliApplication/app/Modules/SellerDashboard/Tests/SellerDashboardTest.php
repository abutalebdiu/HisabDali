<?php

namespace App\Modules\SellerDashboard\Tests;

use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Commission\Tests\CommissionTestSetup;
use App\Modules\OrderReturns\Support\OrderReturns;
use App\Modules\SellerDashboard\Support\SellerFigures;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** M15.07 The seller's dashboard: what to do, orders and sales by day, earnings, who may see what. Added by hand (batch 15). */
class SellerDashboardTest extends TestCase
{
    use CommissionTestSetup;
    use RefreshDatabase;

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now('Asia/Dhaka')->toDateString(), 'Asia/Dhaka');
    }

    /** @return array<string, int> */
    private function total(): array
    {
        return SellerFigures::total($this->business, $this->today(), $this->today());
    }

    public function test_an_empty_dashboard_opens(): void
    {
        $this->asSeller();
        $this->get(route('panel.seller_dashboard.index'))->assertOk()->assertSee(__('seller_dashboard.todo_none'))->assertSee(__('seller_dashboard.chart_none'))->assertSee(__('seller_dashboard.earning'));
        foreach (['today', 'this_year', 'last_month', 'custom', 'x'] as $period) {
            foreach (['day', 'week', 'month', 'x'] as $by) {
                $this->get(route('panel.seller_dashboard.index', ['period' => $period, 'by' => $by, 'from' => '০১/১২/২০২৬', 'to' => 'নেই']))->assertOk();
            }
        }
        $this->get(route('panel.seller_dashboard.index').'?by[]=x&period[]=y')->assertStatus(200);
    }

    public function test_the_figures_of_a_day_with_a_sale_commission_and_a_return(): void
    {
        $this->rule('10');
        $order = $this->delivered(5);
        $total = $this->total();
        $this->assertSame([1, 1, 55000, 5000, 0, 5500, 54500, 55000], [$total['orders'], $total['sold'], $total['goods'], $total['delivery'], $total['returned'], $total['commission'], $total['stays'], $total['average']]);

        $return = OrderReturns::ask($order, [(string) $order->lines()->value('id') => 1000], 'damaged', null, null);
        $this->assertSame(1, SellerFigures::todo($this->business)['returns']);
        OrderReturns::receive($this->business, $return, $this->cash, [], $this->ownerId);
        $total = $this->total();
        $this->assertSame([55000, 11000, 4400, 44600], [$total['goods'], $total['returned'], $total['commission'], $total['stays']]);
        $this->assertSame(SellerLedger::account($this->business)->balance_paisa, SellerFigures::dues($this->business));

        $product = SellerFigures::products($this->business, $this->today(), $this->today())[0];
        $this->assertSame(['মসুর ডাল', 1, 55000], [$product['name'], $product['orders'], $product['paisa']]);
        $this->assertEqualsWithDelta(5.0, (float) $product['qty'], 0.0001);

        $this->get(route('panel.seller_dashboard.index', ['period' => 'today']))->assertOk()->assertSee('৳৪৪৬.০০')->assertSee('মসুর ডাল');
    }

    public function test_days_are_days_in_dhaka_and_every_bucket_is_there(): void
    {
        // 23:30 on the 9th and 00:30 on the 10th in Dhaka are one day apart, though both are the 9th in UTC.
        Carbon::setTestNow(Carbon::parse('2026-12-09 23:30', 'Asia/Dhaka')->utc());
        $this->visitor();
        $this->order(1);
        Carbon::setTestNow(Carbon::parse('2026-12-10 00:30', 'Asia/Dhaka')->utc());
        $this->order(1);
        $from = CarbonImmutable::parse('2026-12-08', 'Asia/Dhaka');
        $to = CarbonImmutable::parse('2026-12-11', 'Asia/Dhaka');
        $this->assertSame([0, 1, 1, 0], array_column(SellerFigures::series($this->business, $from, $to, 'day'), 'orders'));
        $weeks = SellerFigures::series($this->business, CarbonImmutable::parse('2026-12-01', 'Asia/Dhaka'), CarbonImmutable::parse('2026-12-31', 'Asia/Dhaka'), 'week');
        // The 1st is a Tuesday; weeks start on Saturday.
        $this->assertSame([['2026-12-01', '2026-12-04'], ['2026-12-05', '2026-12-11'], ['2026-12-26', '2026-12-31']], array_map(fn ($i) => [$weeks[$i]['from'], $weeks[$i]['to']], [0, 1, 4]));
        $months = SellerFigures::series($this->business, CarbonImmutable::parse('2026-11-15', 'Asia/Dhaka'), $to, 'month');
        $this->assertSame([0, 2], array_column($months, 'orders'));
    }

    public function test_the_time_before(): void
    {
        $d = fn (string $day) => CarbonImmutable::parse($day, 'Asia/Dhaka');
        $before = fn (string $a, string $b) => array_map(fn ($x) => $x->toDateString(), SellerFigures::before($d($a), $d($b)));
        $this->assertSame(['2026-11-01', '2026-11-22'], $before('2026-12-01', '2026-12-22'));
        $this->assertSame(['2026-02-01', '2026-02-28'], $before('2026-03-01', '2026-03-31'));
        $this->assertSame(['2026-02-01', '2026-02-28'], $before('2026-03-01', '2026-03-30'));
        $this->assertSame(['2026-12-08', '2026-12-14'], $before('2026-12-15', '2026-12-21'));
    }

    public function test_what_waits_and_how_orders_ended(): void
    {
        $this->visitor();
        $new = $this->order(1);
        $packed = $this->order(1);
        SellerOrders::accept($this->business, $packed, $this->ownerId);
        SellerOrders::pack($this->business, $packed, $this->ownerId);
        $refused = $this->order(1);
        SellerOrders::refuse($this->business, $refused, 'পণ্য শেষ', $this->ownerId);
        // Waiting for its online payment: not the seller's yet (M18.03).
        $hidden = $this->order(1);
        SellerOrder::query()->withoutGlobalScopes()->whereKey($hidden->id)->toBase()->update(['payment_method' => 'bkash']);

        $todo = SellerFigures::todo($this->business);
        $this->assertSame([1, 0, 1, 0, 0], [$todo['new'], $todo['to_pack'], $todo['to_hand'], $todo['to_fetch'], $todo['late']]);
        $this->assertSame(3, $this->total()['orders']);
        $this->assertSame(['taken' => 0, 'not_taken' => 0, 'refused' => 1, 'cancelled' => 0, 'timed_out' => 0, 'percent' => 0], SellerFigures::ended($this->business, $this->today(), $this->today()));

        SellerOrder::query()->withoutGlobalScopes()->whereKey($new->id)->toBase()->update(['placed_at' => now()->subDays(3)]);
        $this->assertSame(1, SellerFigures::todo($this->business)['late']);
        $this->asSeller();
        $this->get(route('panel.seller_dashboard.index'))->assertOk()->assertSee(__('seller_dashboard.todo.late'));
    }

    public function test_csv_and_who_may_see_the_money(): void
    {
        $this->rule('10');
        $this->delivered(5);
        $csv = $this->get(route('panel.seller_dashboard.csv', ['period' => 'today']))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString($this->today()->toDateString().','.$this->today()->toDateString().',1,1,550.00,0.00,50.00,0.00,55.00,0.00,0.00,545.00', $csv);

        // A person who does orders but may not see the account with HisabDali.
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.seller_dashboard.index', ['period' => 'today']))->assertOk()->assertDontSee(__('seller_dashboard.earning_help'));
        $this->assertStringNotContainsString('545.00', $this->get(route('panel.seller_dashboard.csv', ['period' => 'today']))->assertOk()->streamedContent());
    }

    public function test_another_seller_sees_none_of_it(): void
    {
        $this->delivered(5);
        $other = $this->seller();
        $this->assertSame(0, SellerFigures::total($other['business'], $this->today(), $this->today())['orders']);
        $this->backAs($other);
        $this->get(route('panel.seller_dashboard.index', ['period' => 'today']))->assertOk()->assertDontSee('মসুর ডাল');
    }
}
