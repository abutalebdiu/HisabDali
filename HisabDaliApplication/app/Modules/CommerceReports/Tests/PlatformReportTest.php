<?php

namespace App\Modules\CommerceReports\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Commission\Tests\CommissionTestSetup;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M23.05 All sellers together for the admin. Every sum is worked out by hand. Added by hand (batch 16). */
class PlatformReportTest extends TestCase
{
    use CommissionTestSetup;
    use RefreshDatabase;

    private Business $second;

    /**
     * The first seller, all placed at 10:00 on the 15th: 2 kg (270) answered in 1 hour and sent in 3; 3 kg (380) answered in 2 and sent in 5;
     * 4 kg refused; 1 kg not answered yet. The second: one of 1000 (900 and 100) answered in 10 hours and sent in 40, and one whose online
     * money never came. Commission 10%, VAT on it 15%, tax 1%: 550 of goods is 55, 8.25 and 5.50. The admin adds 10 to the second.
     */
    private function story(): void
    {
        CommissionSettings::fake(['enabled' => true, 'vat_percent' => '15', 'tax_percent' => '1']);
        $this->rule('10');
        $noon = now('Asia/Dhaka')->startOfMonth()->addDays(14)->setTime(10, 0);
        Carbon::setTestNow($noon);
        $a = $this->delivered(2);
        $b = $this->delivered(3);
        $refused = $this->order(4);
        SellerOrders::refuse($this->business, $refused, 'মাল নেই', $this->ownerId);
        $this->order(1);
        $at = fn (int $hours) => $noon->copy()->addHours($hours)->utc();
        DB::table('seller_orders')->where('id', $a->id)->update(['accepted_at' => $at(1), 'left_at' => $at(3)]);
        DB::table('seller_orders')->where('id', $b->id)->update(['accepted_at' => $at(2), 'left_at' => $at(5)]);

        $this->second = $this->seller()['business'];
        $this->second->forceFill(['name' => 'রহমান ট্রেডার্স'])->save();
        $this->copy($a, ['items_paisa' => 90000, 'delivery_paisa' => 10000, 'total_paisa' => 100000, 'accepted_at' => $at(10), 'left_at' => $at(40), 'buyer_district' => 'bogura'], 90000);
        $this->copy($a, ['state' => SellerOrder::CANCELLED, 'payment_method' => 'bkash', 'payment_state' => SellerOrder::DUE, 'paid_at' => null, 'accepted_at' => null, 'left_at' => null, 'delivered_at' => null, 'sale_voucher_id' => null, 'delivery_voucher_id' => null], 22000);
        SellerLedger::adjust($this->second, 1000, 'পরীক্ষা', null);
        Carbon::setTestNow($noon->copy()->addHours(5));
        $this->asAdmin();
    }

    public function test_orders_and_sums_by_seller_and_every_link_opens_the_same_orders(): void
    {
        $this->story();
        $page = $this->report([]);
        $totals = ['orders' => '৬', 'never_paid' => '১', 'open' => '১', 'taken' => '৩', 'called_off' => '১', 'came_back' => '০', 'goods' => '৳১,৪৫০.০০', 'vat' => '৳০.০০', 'delivery' => '৳২০০.০০', 'total' => '৳১,৬৫০.০০', 'returned' => '৳০.০০'];
        $this->assertEquals($totals, array_intersect_key($page->viewData('totals'), $totals));
        $rows = collect($page->viewData('paginator')->items())->keyBy('name');
        $this->assertSame(['২', '৳১,০০০.০০'], [$rows['রহমান ট্রেডার্স']['orders'], $rows['রহমান ট্রেডার্স']['total']]);
        $this->assertSame(['৪', '৳৬৫০.০০'], [$rows[$this->business->name]['orders'], $rows[$this->business->name]['total']]);

        foreach (['seller' => 2, 'day' => 1, 'month' => 1, 'district' => 2, 'state' => 4] as $by => $n) {
            $page = $this->report(['group_by' => $by]);
            $this->assertEquals($totals, array_intersect_key($page->viewData('totals'), $totals), $by);
            $this->assertCount($n, $page->viewData('paginator')->items(), $by);

            foreach ($page->viewData('paginator')->items() as $row) {
                $linked = $this->get($row['url'])->assertOk()->viewData('totals');
                $this->assertSame($row['orders'], Fmt::count($linked['orders']), $by.' '.$row['name']);
            }
        }
    }

    public function test_how_fast_sellers_answer_and_send(): void
    {
        $this->story();
        $page = $this->report(['show' => 'speed']);
        $rows = collect($page->viewData('paginator')->items())->keyBy('name');
        // 1 and 2 hours: 1½; 3 and 5: 4. One of four was refused.
        $first = $rows[$this->business->name];
        $this->assertSame(['৪', '২', '১ ঘণ্টা ৩০ মিনিট', '২', '৪ ঘণ্টা', '১', '২৫%'], [$first['orders'], $first['answered'], $first['answer'], $first['sent_n'], $first['send'], $first['refused'], $first['refused_part']]);
        // The one that was never paid is nobody's slowness.
        $second = $rows['রহমান ট্রেডার্স'];
        $this->assertSame(['১', '১০ ঘণ্টা', '১ দিন ১৬ ঘণ্টা', '০%'], [$second['orders'], $second['answer'], $second['send'], $second['refused_part']]);
        // Of 1, 2 and 10 hours the middle one is 2; of 3, 5 and 40 it is 5. One of five was refused.
        $all = $page->viewData('totals');
        $this->assertSame(['৫', '২ ঘণ্টা', '৫ ঘণ্টা', '২০%'], [$all['orders'], $all['answer'], $all['send'], $all['refused_part']]);
    }

    public function test_the_income_of_hisabdali_agrees_with_the_sellers_accounts(): void
    {
        $this->story();
        $page = $this->report(['show' => 'income']);
        $totals = ['commission' => '৳৫৫.০০', 'vat' => '৳৮.২৫', 'tax' => '৳৫.৫০', 'other' => '৳১০.০০', 'total' => '৳৭৮.৭৫'];
        $this->assertEquals($totals, array_intersect_key($page->viewData('totals'), $totals));
        $this->assertSame(['৳৫৫.০০', '৳৮.২৫', '৳৫.৫০', '৳১০.০০'], array_values(array_intersect_key($page->viewData('boxes'), array_flip(['income', 'income_vat', 'income_tax', 'income_other']))));

        // Nobody paid anything yet, so what each owes is the same sum.
        $rows = collect($page->viewData('paginator')->items())->keyBy('name');
        $this->assertSame('৳৬৮.৭৫', $rows[$this->business->name]['total']);
        $this->assertSame(6875, SellerLedger::account($this->business)->balance_paisa);
        $this->get($rows[$this->business->name]['url'])->assertOk()->assertSee('৳৬৮.৭৫');

        // Order by order: two orders and the line without one; a day leads there.
        $day = $this->report(['show' => 'income', 'group_by' => 'day']);
        $this->assertCount(3, $this->get($day->viewData('paginator')->items()[0]['url'])->assertOk()->viewData('paginator')->items());
        // With a district chosen the admin's own line has no order and is left out.
        $page = $this->report(['show' => 'income', 'district' => 'dhaka']);
        $this->assertSame('৳৬৮.৭৫', $page->viewData('totals')['total']);
    }

    public function test_the_filters_and_the_kinds_of_goods(): void
    {
        $this->story();
        $page = $this->report(['seller' => $this->second->id]);
        $this->assertSame('৳১,০০০.০০', $page->viewData('totals')['total']);
        $page = $this->report(['district' => 'dhaka', 'group_by' => 'state']);
        $this->assertSame(['৫', '৳৬৫০.০০'], [$page->viewData('totals')['orders'], $page->viewData('totals')['total']]);

        // The goods of the first seller move under another kind; the parent finds them too.
        $parent = ProductCategory::query()->whereNull('parent_id')->where('key', '!=', 'other')->orderBy('sort')->firstOrFail();
        $child = new ProductCategory;
        $child->forceFill(['key' => 'test_dal', 'name_bn' => 'ডাল', 'name_en' => 'Lentils', 'parent_id' => $parent->id, 'sort' => 1, 'status' => ProductCategory::ACTIVE])->save();
        DB::table('online_listings')->where('business_id', $this->business->id)->update(['category_id' => $child->id]);

        foreach ([$child->id, $parent->id] as $id) {
            $page = $this->report(['category' => $id]);
            $this->assertSame('৬', $page->viewData('totals')['orders']);
            $page->assertSee('এই ধরনের পণ্য আছে এমন পুরো অর্ডার ধরা হয়েছে');
            $this->assertArrayNotHasKey('url', $page->viewData('paginator')->items()[0]);
        }

        $page = $this->report(['group_by' => 'category']);
        $this->assertSame([['name' => $parent->label().' › ডাল', 'times' => '৬', 'sold' => '৩', 'goods' => '৳১,৪৫০.০০']], $page->viewData('paginator')->items());
        $this->assertSame('০', $this->report(['category' => ProductCategory::query()->where('key', 'other')->value('id')])->viewData('totals')['orders']);

        // Anything that is not a choice counts as not given.
        $page = $this->report(['seller' => "x' or 1=1", 'district' => ['a'], 'category' => 'x', 'group_by' => 'id; drop', 'show' => 'x']);
        $this->assertSame('৬', $page->viewData('totals')['orders']);
    }

    public function test_the_file_the_languages_and_who_may_look(): void
    {
        $this->story();
        $this->second->forceFill(['name' => '=1+1'])->save();

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);

            foreach (['orders' => ['seller', 'day', 'month', 'district', 'state', 'category'], 'speed' => ['seller', 'day', 'month', 'district'], 'income' => ['seller', 'day', 'month', 'order']] as $show => $ways) {
                foreach ($ways as $by) {
                    // The buyers are never named.
                    $this->report(['show' => $show, 'group_by' => $by])->assertDontSee('commerce_reports.')->assertDontSee('করিম মিয়া')->assertDontSee('01712345678');
                    $this->report(['show' => $show, 'group_by' => $by, 'period' => 'yesterday']);
                }
            }
        }

        $this->withSession(['locale' => 'bn']);
        $file = $this->get(route('admin.commerce_report.index', ['export' => 'csv']))->assertOk();
        $csv = $file->streamedContent();
        $this->assertStringContainsString("'=1+1,2,1,0,1,0,0,0,900.00,0.00,100.00,1000.00,0.00", $csv);
        $this->assertStringContainsString(',6,1,1,3,1,0,0,1450.00,0.00,200.00,1650.00,0.00', $csv);
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.commerce_report.exported']);
        $this->get(route('admin.commerce_report.index', ['export' => 'pdf']))->assertStatus(422);

        // In the menu for those who see the commission, closed for others.
        $this->get(route('admin.seller_dues.index'))->assertOk()->assertSee(route('admin.commerce_report.index'));
        $this->asAdmin(['content']);
        $this->freshAccess();
        $this->get(route('admin.commerce_report.index'))->assertForbidden();
    }

    // -------------------------------------------------------------- inside

    private function report(array $query): TestResponse
    {
        return $this->get(route('admin.commerce_report.index', $query))->assertOk();
    }

    /** The same order at the second seller, with other figures. @param array<string, mixed> $over */
    private function copy(SellerOrder $order, array $over, int $goods): void
    {
        $id = (string) Str::uuid7();
        $row = array_replace((array) DB::table('seller_orders')->where('id', $order->id)->first(), ['id' => $id, 'number' => 'T'.strtoupper(Str::random(8)), 'client_key' => Str::random(12), 'business_id' => $this->second->id, 'shop_order_id' => null], $over);
        DB::table('seller_orders')->insert($row);
        $line = (array) DB::table('seller_order_lines')->where('seller_order_id', $order->id)->first();
        DB::table('seller_order_lines')->insert(array_replace($line, ['id' => (string) Str::uuid7(), 'seller_order_id' => $id, 'business_id' => $this->second->id, 'amount_paisa' => $goods]));
    }
}
