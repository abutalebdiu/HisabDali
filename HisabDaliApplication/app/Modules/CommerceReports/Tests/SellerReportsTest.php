<?php

namespace App\Modules\CommerceReports\Tests;

use App\Models\Voucher;
use App\Modules\Cod\Models\CodRecord;
use App\Modules\Commission\Models\CommissionInvoice;
use App\Modules\Commission\Support\CommissionInvoices;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Commission\Tests\CommissionTestSetup;
use App\Modules\OrderReturns\Support\OrderReturns;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * M23.05 A seller's orders, commission and money at the door. 1 kg is ৳110,
 * delivery ৳50; every sum below is worked out by hand. Added by hand (batch
 * 16).
 */
class SellerReportsTest extends TestCase
{
    use CommissionTestSetup;
    use RefreshDatabase;

    private const PAGES = ['online_orders', 'online_commission', 'online_settlement', 'online_door_money'];

    public function test_the_registry_takes_the_five_reports_without_a_fault(): void
    {
        $this->assertSame([], ReportRegistry::errors());
        $this->assertCount(5, array_filter(array_keys(ReportRegistry::all()['reports']), fn ($k) => str_starts_with((string) (is_string($k) ? $k : ReportRegistry::all()['reports'][$k]['key']), 'commerce.seller.')));
    }

    public function test_orders_add_up_by_state_day_district_product_and_one_by_one(): void
    {
        // Yesterday at noon: 2 kg to Dhaka, delivered: goods 220, delivery 50, total 270.
        $now = now('Asia/Dhaka')->startOfMonth()->addDays(14)->setTime(12, 0);
        Carbon::setTestNow($now->copy()->subDay());
        $this->delivered(2);
        // Today: 3 kg on the way, 4 kg refused, 1 kg new and not answered for 30 hours.
        Carbon::setTestNow($now);
        $this->visitor();
        $this->sent([], 3);
        $refused = $this->order(4);
        SellerOrders::refuse($this->business, $refused, 'মাল নেই', $this->ownerId);
        $this->order(1, ['buyer' => ['name' => 'রহিম', 'mobile' => '01712345679', 'district' => 'bogura', 'upazila' => 'শেরপুর', 'address' => 'বাজার', 'note' => null]]);
        Carbon::setTestNow($now->copy()->addHours(30));
        $this->asSeller();
        $this->freshAccess();

        $page = $this->report('online_orders', ['group_by' => 'state']);
        $this->assertTotals($page, ['orders' => '৪', 'open' => '২', 'taken' => '১', 'called_off' => '১', 'came_back' => '০', 'late' => '১', 'goods' => '৳২২০.০০', 'delivery' => '৳৫০.০০', 'total' => '৳২৭০.০০', 'returned' => '৳০.০০']);
        $this->assertSame(['নতুন' => '১'], $this->column($page, 'name', 'orders', 'নতুন'));

        $page = $this->report('online_orders', ['group_by' => 'day']);
        $this->assertSame(['৩', '১'], array_column($page->viewData('rows'), 'orders'));
        $this->assertSame(['৳০.০০', '৳২৭০.০০'], array_column($page->viewData('rows'), 'total'));

        // The link of a row opens exactly its orders.
        $day = $this->get($page->viewData('rows')[0]['url'])->assertOk();
        $this->assertCount(3, $day->viewData('rows'));
        $this->assertSame('৳০.০০', $day->viewData('totals')['total']);

        $page = $this->report('online_orders', ['group_by' => 'district']);
        $this->assertSame(['ঢাকা' => '৩', 'বগুড়া' => '১'], array_column($page->viewData('rows'), 'orders', 'name'));

        // Four orders of one line each; only the 2 kg were sold.
        $page = $this->report('online_orders', ['group_by' => 'product']);
        $this->assertCount(1, $page->viewData('rows'));
        $this->assertSame(['name' => 'মসুর ডাল', 'times' => '৪', 'sold' => '১', 'goods' => '৳২২০.০০'], array_diff_key($page->viewData('rows')[0], ['qty' => 1]));
        $this->assertStringStartsWith('২ ', $page->viewData('rows')[0]['qty']);

        $page = $this->report('online_orders', ['group_by' => 'order', 'state' => 'delivered']);
        $this->assertCount(1, $page->viewData('rows'));
        $this->assertSame('৳২৭০.০০', $page->viewData('rows')[0]['total']);
        $page = $this->report('online_orders', ['group_by' => 'month', 'district' => 'bogura']);
        $this->assertSame('১', $page->viewData('totals')['orders']);
    }

    public function test_goods_given_back_later_are_shown_apart_and_never_made_twice(): void
    {
        $order = $this->delivered(5);
        $this->giveBack($order, 2);
        $this->asSeller();

        // 5 kg = 550 + 50 delivery; 2 kg back = 220.
        $page = $this->report('online_orders', ['group_by' => 'day']);
        $this->assertTotals($page, ['orders' => '১', 'taken' => '১', 'total' => '৳৬০০.০০', 'returned' => '৳২২০.০০']);
    }

    public function test_commission_by_month_and_order_is_what_the_invoice_says(): void
    {
        CommissionSettings::fake(['enabled' => true, 'vat_percent' => '15', 'tax_percent' => '1']);
        $this->rule('10');
        // 5 kg = 550: commission 55, VAT 8.25, tax 5.50 = 68.75. 2 kg back: 22, 3.30, 2.20 off = 27.50; 41.25 is left.
        $first = $this->delivered(5);
        $this->giveBack($first, 2);
        // 1 kg = 110: 11, 1.65, 1.10 = 13.75. And the admin takes ৳5 off.
        $this->delivered(1);
        SellerLedger::adjust($this->business, -500, 'ভুল ঠিক', null);
        $this->asSeller();

        $page = $this->report('online_commission');
        $this->assertCount(1, $page->viewData('rows'));
        $this->assertTotals($page, ['commission' => '৳৪৪.০০', 'vat' => '৳৬.৬০', 'tax' => '৳৪.৪০', 'other' => '−৳৫.০০', 'total' => '৳৫০.০০', 'invoiced' => '৳০.০০', 'not_invoiced' => '৳৫০.০০']);

        $page = $this->report('online_commission', ['group_by' => 'order']);
        $this->assertSame(['−৳৫.০০', '৳১৩.৭৫', '৳৪১.২৫'], array_column($page->viewData('rows'), 'total'));

        // Three lines for each sale, three for the return, one of the admin.
        $page = $this->report('online_commission', ['group_by' => 'entry']);
        $this->assertCount(10, $page->viewData('paginator'));
        $this->assertSame('৳৫০.০০', $page->viewData('totals')['amount']);

        // The invoice of the month has the same sum, and the report finds it.
        $month = now('Asia/Dhaka')->format('Y-m');
        $this->nextMonth();
        CommissionInvoices::make();
        $invoice = CommissionInvoice::query()->sole();
        $this->assertSame(5000, $invoice->total_paisa);
        $page = $this->report('online_commission', ['period' => 'last_month']);
        $this->assertTotals($page, ['total' => '৳৫০.০০', 'invoiced' => '৳৫০.০০', 'not_invoiced' => '৳০.০০']);
        $this->assertSame($invoice->number, $page->viewData('rows')[0]['invoices']);
        $page->assertSee('১টা বিলের টাকা তার লাইনগুলোর যোগফলের সাথে মিলেছে');
        $this->assertStringContainsString('from='.$month.'-01', $page->viewData('rows')[0]['url']);
        $this->assertCount(10, $this->get($page->viewData('rows')[0]['url'])->assertOk()->viewData('paginator'));

        // An invoice that does not agree is told.
        \DB::table('commission_invoices')->update(['other_paisa' => -501, 'total_paisa' => 4999, 'unpaid_paisa' => 4999]);
        $this->report('online_commission', ['period' => 'last_month'])->assertSee('যোগফলের সাথে মেলেনি');
    }

    public function test_money_at_the_door_by_carrier_agrees_with_the_page_of_that_money(): void
    {
        // Received 270 (2 kg, own person), with a courier 380 (3 kg), on the way 160 (1 kg), and 4 kg that came back.
        $this->delivered(2);
        $courier = $this->withCourier(3);
        SellerOrders::delivered($this->business, $courier, null, $this->ownerId, ['holder' => CodRecord::CARRIED]);
        $this->withCourier(1);
        $back = $this->withCourier(4);
        SellerOrders::cameBack($this->business, $back, 'নেননি', [], $this->ownerId, 'buyer');
        $this->asSeller();
        $states = CodRecord::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->pluck('state')->countBy()->all();
        ksort($states);
        $this->assertSame(['carried' => 1, 'nothing' => 1, 'received' => 1, 'waiting' => 1], $states);

        $page = $this->report('online_door_money');
        $this->assertTotals($page, ['orders' => '৪', 'came_back' => '১', 'to_take' => '৳৮১০.০০', 'received' => '৳২৭০.০০', 'carried' => '৳৩৮০.০০', 'owed' => '৳০.০০', 'waiting' => '৳১৬০.০০']);
        $row = collect($page->viewData('rows'))->firstWhere('name', 'সুন্দরবন কুরিয়ার');
        $this->assertSame(['৩', '৳৫৪০.০০', '৳৩৮০.০০'], [$row['orders'], $row['to_take'], $row['carried']]);

        $one = $this->get($row['url'])->assertOk()->assertSee('সুন্দরবন কুরিয়ার');
        $this->assertCount(3, $one->viewData('rows'));
        $this->assertSame('৳৫৪০.০০', $one->viewData('totals')['to_take']);

        // The page of that money (M18.01) says the same ৳380.
        $this->get(route('panel.cod_records.index'))->assertOk()->assertSee('৳৩৮০.০০');
        $this->assertSame('৳৮১০.০০', $this->report('online_door_money', ['group_by' => 'month'])->viewData('totals')['to_take']);
    }

    public function test_every_page_opens_in_both_languages_empty_and_full_and_can_be_taken_as_a_file(): void
    {
        $this->rule('10');
        $this->asSeller();

        foreach (['empty', 'full'] as $when) {
            if ($when === 'full') {
                $this->delivered(2);
            }

            foreach (['bn', 'en'] as $locale) {
                $this->withSession(['locale' => $locale]);

                foreach (self::PAGES as $page) {
                    $response = $this->report($page, ['lang' => $locale])->assertDontSee('commerce_reports.');
                    $response->assertDontSee('—', false);
                }
            }
        }

        $this->withSession(['locale' => 'bn']);

        foreach (self::PAGES as $page) {
            foreach (['csv', 'xlsx', 'pdf'] as $format) {
                $this->get(route('panel.reports.'.$page, ['export' => $format]))->assertOk();
            }
        }

        $csv = $this->get(route('panel.reports.online_orders', ['group_by' => 'day', 'export' => 'csv']))->getContent();
        $this->assertStringContainsString(',1,0,1,0,0,0,220.00,0.00,50.00,270.00,0.00', $csv);
        $this->assertDatabaseHas('audit_logs', ['event' => 'commerce.seller.orders.exported']);
    }

    public function test_another_seller_sees_nothing_and_the_permissions_hold(): void
    {
        $this->rule('10');
        $this->delivered(2);
        $other = $this->seller();
        $this->backAs($other);

        foreach (self::PAGES as $page) {
            $this->assertSame([], $this->report($page)->viewData('rows'), $page);
        }

        // Someone who may see the orders but not the dues: two pages, and only their tabs.
        $this->signInStaff($this->business, 'data_entry');
        $this->report('online_orders')->assertDontSee(route('panel.reports.online_commission'));
        $this->report('online_door_money');
        $this->get(route('panel.reports.online_commission'))->assertForbidden();
        $this->get(route('panel.reports.online_settlement'))->assertForbidden();
        $this->get(route('panel.reports.online_orders', ['export' => 'csv']))->assertForbidden();
    }

    public function test_reading_a_report_writes_nothing(): void
    {
        $this->rule('10');
        $this->delivered(2);
        $count = fn () => [Voucher::withoutGlobalScope('business')->count(), \DB::table('audit_logs')->count(), \DB::table('seller_ledger_entries')->count(), SellerOrder::query()->withoutGlobalScope('business')->max('updated_at')];
        $before = $count();

        foreach (self::PAGES as $page) {
            $this->report($page);
        }

        $this->assertEquals($before, $count());
    }

    public function test_both_languages_have_the_same_words(): void
    {
        $keys = function (array $a, string $at = '') use (&$keys): array {
            $out = [];
            foreach ($a as $k => $v) {
                $out = [...$out, ...(is_array($v) ? $keys($v, $at.$k.'.') : [$at.$k])];
            }

            return $out;
        };
        $bn = require __DIR__.'/../lang/bn/commerce_reports.php';
        $en = require __DIR__.'/../lang/en/commerce_reports.php';
        $this->assertSame($keys($bn), $keys($en));
        $this->assertStringNotContainsString('—', json_encode([$bn, $en], JSON_UNESCAPED_UNICODE));
    }

    // -------------------------------------------------------------- inside

    private function report(string $page, array $query = []): TestResponse
    {
        return $this->get(route('panel.reports.'.$page, $query))->assertOk();
    }

    /** @param array<string, string> $expected */
    private function assertTotals(TestResponse $page, array $expected): void
    {
        $this->assertEquals($expected, array_intersect_key($page->viewData('totals'), $expected));
    }

    private function column(TestResponse $page, string $key, string $value, string $only): array
    {
        return array_intersect_key(array_column($page->viewData('rows'), $value, $key), [$only => 1]);
    }

    /** The buyer sends so many kg back and gets the price in cash. */
    private function giveBack(SellerOrder $order, int $kg): void
    {
        OrderReturns::receive($this->business, OrderReturns::ask($order, [(string) $order->lines()->value('id') => $kg * 1000], 'wrong', null, null), $this->cash, [], $this->ownerId);
    }

    private function withCourier(int $kg): SellerOrder
    {
        $this->visitor();
        $this->add((string) $kg);
        $part = $this->place(110 * $kg + 50)->parts()->withoutGlobalScope('business')->sole();
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part, $this->ownerId);

        return SellerOrders::handOver($this->business, $part, ['carrier_kind' => 'courier', 'carrier_name' => 'সুন্দরবন কুরিয়ার', 'carrier_mobile' => '01811223344'], $this->ownerId);
    }
}
