<?php

namespace App\Modules\ShopOrders\Tests;

use App\Models\AuditLog;
use App\Modules\Commission\Tests\CommissionTestSetup;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M24.07 Every shop's orders for the admin: search, filters, sums, CSV, one order, calling off, who may. Added by hand (batch 15). */
class AdminOrdersTest extends TestCase
{
    use CommissionTestSetup, RefreshDatabase;

    private function fresh(int $kg = 1, array $over = []): SellerOrder
    {
        $this->visitor();
        $this->add((string) $kg);

        return $this->place(110 * $kg + ($over['charge'] ?? 50), array_diff_key($over, ['charge' => 1]))->parts()->sole();
    }

    private function look(array $filters = [])
    {
        return $this->get(route('admin.shop_orders.index', $filters))->assertOk();
    }

    public function test_search_and_filters_find_the_right_orders(): void
    {
        $done = $this->delivered();
        $new = $this->fresh(1, ['mobile' => '01899887766', 'district' => 'cumilla', 'thana' => 'লাকসাম', 'charge' => 150]);
        $this->asAdmin();

        // Nothing late: the page opens empty, "all" shows both.
        $this->look()->assertSee('এখানে কোনো অর্ডার নেই।');
        $this->look(['status' => 'all'])->assertSee($done->number)->assertSee($new->number);
        $only = function (array $filters, SellerOrder $in, SellerOrder $out): void {
            $this->look($filters)->assertSee($in->number)->assertDontSee($out->number);
        };
        $only(['q' => '০১৮৯৯-৮৮৭৭৬৬'], $new, $done);
        $only(['q' => '৮৮৭৭৬৬'], $new, $done);
        $only(['q' => strtolower($done->number)], $done, $new);
        $only(['q' => $new->shopOrder->number], $new, $done);
        $only(['state' => 'new'], $new, $done);
        $only(['district' => 'cumilla'], $new, $done);
        $only(['money' => 'paid'], $done, $new);
        $this->look(['q' => $this->business->name])->assertSee($done->number)->assertSee($new->number);
        $this->look(['payment' => 'cod'])->assertSee($done->number);
        $this->look(['seller' => $this->business->id])->assertSee($done->number)->assertSee('শুধু '.$this->business->name);
        $this->look(['seller' => (string) \Illuminate\Support\Str::uuid()])->assertDontSee($done->number);
        $day = now('Asia/Dhaka');
        $this->look(['from' => \App\Support\Display::digits($day->toDateString(), 'bn'), 'to' => $day->toDateString()])->assertSee($done->number);
        $this->look(['to' => $day->copy()->subDay()->toDateString()])->assertDontSee($done->number);
        // Whatever is not a choice counts as not given.
        $this->look(['status' => 'all', 'state' => 'nonsense', 'seller' => '1 or 1=1', 'from' => '2026-13-45', 'q' => ['a']])->assertSee($done->number);

        // The seller has not answered for a day.
        $this->travel(25)->hours();
        $this->asAdmin();
        $this->look(['status' => 'late'])->assertSee($new->number)->assertDontSee($done->number);
    }

    public function test_the_sums_are_over_what_was_found_and_leave_out_what_was_lost(): void
    {
        $this->rule('10');
        $this->delivered(5);
        $new = $this->fresh(2);
        $lost = $this->fresh(3);
        SellerOrders::cancel($this->business, $lost, 'আর লাগবে না', null, 'buyer');
        $this->asAdmin();

        // ৳550 and ৳220 of goods, ৳50 each to bring; 10% of ৳550 is the commission.
        $page = $this->look(['status' => 'all']);
        $this->assertSame(['orders' => 3, 'lost' => 1, 'goods' => 77000, 'delivery' => 10000, 'total' => 87000, 'commission' => 5500, 'dues' => 5500], $page->viewData('totals'));
        $page->assertSee('৳৭৭০')->assertSee('১ টি বাতিল বা ফেরত');
        $this->assertSame([1, 22000, 0], [($t = $this->look(['state' => 'new'])->viewData('totals'))['orders'], $t['goods'], $t['commission']]);
        $this->assertSame(0, $this->look(['q' => 'কিছুই না'])->viewData('totals')['orders']);
        $this->assertNotNull($new->number);
    }

    public function test_the_csv_holds_what_was_found_with_a_masked_mobile(): void
    {
        $this->rule('10');
        $done = $this->delivered();
        $new = $this->fresh();
        // The form refuses such a name; one that came another way must still stay a text.
        $new->forceFill(['buyer_name' => '=HYPERLINK("x")'])->save();
        $this->asAdmin();
        $csv = $this->get(route('admin.shop_orders.export', ['status' => 'all']))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString($done->number, $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString(',550.00,0.00,50.00,600.00,55.00', $csv);
        $this->assertStringNotContainsString('01712345678', $csv);
        $this->assertStringNotContainsString('কলেজ রোড', $csv);

        $one = $this->get(route('admin.shop_orders.export', ['state' => 'new']))->streamedContent();
        $this->assertStringContainsString($new->number, $one);
        $this->assertStringNotContainsString($done->number, $one);
        $this->assertSame(2, AuditLog::query()->withoutGlobalScopes()->where('event', 'platform.shop_order.exported')->count());
    }

    public function test_one_order_shows_goods_steps_commission_money_and_complaints(): void
    {
        $this->rule('10');
        $done = $this->delivered();
        $complaint = Complaints::openForOrder($done, 'less', 'ওজনে আধা কেজি কম', [], null);
        $this->asAdmin();
        $this->get(route('admin.shop_orders.show', $done->number))->assertOk()
            ->assertSee('মসুর ডাল')->assertSee('৳৬০০')->assertSee('৳৫৫')->assertSee($complaint->number)->assertSee('বিক্রেতার মোট বাকি')
            ->assertDontSee('01712345678')->assertDontSee('০১৭১২৩৪৫৬৭৮')->assertDontSee('কলেজ রোড')->assertDontSee('অর্ডার বাতিল করুন');
        $this->get(route('admin.shop_orders.show', 'SO-26-999999'))->assertNotFound();

        // Commission is for those who may see it; the seller's dues page leads to the orders and back.
        $this->asAdmin(['operations']);
        $this->get(route('admin.shop_orders.show', $done->number))->assertOk();
        $this->asAdmin();
        $this->get(route('admin.seller_dues.show', $this->business->id))->assertOk()->assertSee(route('admin.shop_orders.show', $done->number), false)->assertSee(e(route('admin.shop_orders.index', ['status' => 'all', 'seller' => $this->business->id])), false);
        $this->assertSame(1, Complaint::query()->count());
    }

    public function test_an_admin_calls_off_an_order_that_was_not_sent(): void
    {
        $new = $this->fresh(5);
        $sent = $this->sent();
        $this->assertSame([95, 5], $this->stock());
        $admin = $this->asAdmin(['operations']);
        $this->get(route('admin.shop_orders.show', $new->number))->assertOk()->assertSee('অর্ডার বাতিল করুন');
        $this->post(route('admin.shop_orders.call_off', $new->number), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('admin.shop_orders.call_off', $new->number), ['reason' => 'ভুয়া অর্ডার মনে হচ্ছে'])->assertSessionHas('success');
        $new->refresh();
        $this->assertSame([SellerOrder::CANCELLED, 'system', [95, 0]], [$new->state, $new->closed_by, $this->stock()]);
        $this->assertStringContainsString('ভুয়া অর্ডার মনে হচ্ছে', $new->close_reason);
        $log = AuditLog::query()->withoutGlobalScopes()->where('event', 'platform.shop_order.called_off')->sole();
        $this->assertSame((string) $admin->id, (string) $log->actor_user_id);

        // Already over, or already on its way.
        $this->post(route('admin.shop_orders.call_off', $new->number), ['reason' => 'আরেকবার বাতিল'])->assertSessionHas('error');
        $this->post(route('admin.shop_orders.call_off', $sent->number), ['reason' => 'পথে আছে তবু'])->assertSessionHas('error');
        $this->assertSame(SellerOrder::HANDED_OVER, $sent->refresh()->state);
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('event', 'platform.shop_order.called_off')->count());
    }

    public function test_who_may(): void
    {
        $new = $this->fresh();
        foreach (['support', 'content'] as $role) {
            $this->asAdmin([$role]);
            $this->get(route('admin.shop_orders.show', $new->number))->assertForbidden();
            $this->get(route('admin.shop_orders.export'))->assertForbidden();
            $this->post(route('admin.shop_orders.call_off', $new->number), ['reason' => 'আমি পারি কি?'])->assertForbidden();
        }
        $this->assertSame(SellerOrder::NEW, $new->refresh()->state);
    }
}
