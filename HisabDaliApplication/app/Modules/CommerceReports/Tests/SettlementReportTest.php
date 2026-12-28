<?php

namespace App\Modules\CommerceReports\Tests;

use App\Modules\AiQuestions\Support\QuestionAnswers;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\OnlinePayments\Tests\OnlinePaymentTestSetup;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Settings\ShopRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M23.05 Where the money paid online is. Every sum worked out by hand: 1 kg is ৳110, delivery ৳50, commission 10%. Added by hand (batch 16). */
class SettlementReportTest extends TestCase
{
    use OnlinePaymentTestSetup;
    use RefreshDatabase;

    private string $payout;

    /**
     * Four orders, all paid online today:
     *   5 kg = 600, with the buyer, sent alone: 55 commission kept, 545 sent
     *   3 kg = 380, in a payout: 33 commission, 7.60 gateway, 20 dues kept, 319.40 sent
     *   2 kg = 270, called off: all back
     *   1 kg = 160, still held
     */
    private function story(): void
    {
        // Far from the turn of a year: the money is paid some days before it is sent (batch 39).
        $this->travelTo(now()->addYear()->setDate((int) now()->addYear()->year, 3, 10)->setTime(6, 0));
        $this->rule('10');
        $alone = $this->got(5);
        $inPayout = $this->got(3);
        $off = $this->paidOrder(2);
        SellerOrders::accept($this->business, $off, $this->ownerId);
        SellerOrders::cancel($this->business, $off->refresh(), 'মাল নেই', $this->ownerId);
        $this->paidOrder(1);

        $this->travel((int) ShopRules::get('release_days') + 1)->days();
        Holds::release($this->hold($alone), 'REF-1', now('Asia/Dhaka')->toDateString(), null);

        // The payouts of M18.06 are made by another part; here the rows alone.
        $this->payout = (string) Str::uuid7();
        DB::table('seller_payouts')->insert([
            'id' => $this->payout, 'number' => 'PO-26-000001', 'business_id' => $this->business->id, 'gateway' => 'test', 'settle_mode' => 'provider', 'state' => 'sent', 'orders' => 1,
            'left_paisa' => 38000, 'withheld_paisa' => 3300, 'fee_paisa' => 760, 'offset_paisa' => 2000, 'net_paisa' => 31940, 'sent_on' => now('Asia/Dhaka')->toDateString(), 'sent_at' => now(), 'reference' => 'BANK-9',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->hold($inPayout)->forceFill([
            'state' => PaymentHold::RELEASED, 'withheld_paisa' => 3300, 'fee_paisa' => 760, 'offset_paisa' => 2000, 'released_paisa' => 31940, 'released_at' => now(),
            'sent_on' => now('Asia/Dhaka')->toDateString(), 'reference' => 'BANK-9', 'payout_id' => $this->payout,
        ])->save();
        $this->asSeller();
    }

    public function test_every_taka_the_buyer_paid_is_in_one_column(): void
    {
        $this->story();
        $page = $this->report(['group_by' => 'order', 'period' => 'this_year']);
        $this->assertSame(['name' => 'x', 'orders' => '৪', 'paid' => '৳১,৪১০.০০', 'back' => '৳২৭০.০০', 'kept' => '৳৮৮.০০', 'fee' => '৳৭.৬০', 'offset' => '৳২০.০০', 'sent' => '৳৮৬৪.৪০', 'held' => '৳১৬০.০০'],
            ['name' => 'x', 'orders' => '৪'] + $page->viewData('totals'));
        $page->assertSee('সব ঘর যোগ করলে ক্রেতার দেওয়া টাকার সমান হয়')->assertSee('PO-২৬-০০০০০১')->assertSee('REF-১');

        foreach ($page->viewData('rows') as $row) {
            $this->assertSame($this->paisa($row['paid']), array_sum(array_map($this->paisa(...), array_intersect_key($row, array_flip(['back', 'kept', 'fee', 'offset', 'sent', 'held'])))));
        }

        // The same money by month of paying; and the page of that money says the same ৳160.
        $this->assertSame('৳১,৪১০.০০', $this->report(['group_by' => 'month', 'period' => 'this_year'])->viewData('totals')['paid']);
        $this->assertSame('৳১৬০.০০', $page->viewData('boxes')['held_now']);
        $this->get(route('panel.online_money.index'))->assertOk()->assertSee('৳১৬০.০০');
    }

    public function test_what_was_sent_by_payout_and_each_leads_to_its_orders(): void
    {
        $this->story();
        $page = $this->report(['group_by' => 'payout', 'period' => 'today']);
        $rows = collect($page->viewData('rows'))->keyBy('name');
        $this->assertSame(['৳৩১৯.৪০', '৳৫৪৫.০০'], [$rows['PO-26-000001']['sent'], $rows['একা পাঠানো']['sent']]);
        $this->assertSame('৳৮৬৪.৪০', $page->viewData('totals')['sent']);
        // Only what was sent is here: 600 + 380.
        $this->assertSame('৳৯৮০.০০', $page->viewData('totals')['paid']);

        $one = $this->get($rows['PO-26-000001']['url'])->assertOk()->assertSee('শুধু PO-২৬-০০০০০১ নম্বরে');
        $this->assertCount(1, $one->viewData('rows'));
        $this->assertSame('৳৩১৯.৪০', $one->viewData('totals')['sent']);
        // The choice stays when the time is changed.
        $one->assertSee('name="payout" value="'.$this->payout.'"', false);

        // A payout whose own sum is not that of its orders is told.
        DB::table('seller_payouts')->update(['left_paisa' => 38001, 'net_paisa' => 31941]);
        $this->report(['group_by' => 'payout', 'period' => 'today'])->assertSee('হিসাব মিলছে না');
    }

    public function test_another_seller_sees_no_payout_even_by_its_number(): void
    {
        $this->story();
        $other = $this->seller();
        $this->backAs($other);
        $page = $this->report(['group_by' => 'order', 'basis' => 'sent', 'period' => 'this_year', 'payout' => $this->payout]);
        $this->assertSame([], $page->viewData('rows'));
        $page->assertDontSee('PO-26-000001')->assertDontSee('PO-২৬');
    }

    public function test_full_pages_open_in_both_languages(): void
    {
        $this->story();

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);

            foreach (['order', 'payout', 'day', 'month'] as $by) {
                foreach (['paid', 'sent'] as $basis) {
                    $this->report(['group_by' => $by, 'basis' => $basis, 'period' => 'this_year'])->assertDontSee('commerce_reports.');
                }
            }
        }

        $this->withSession(['locale' => 'bn']);
        $csv = $this->get(route('panel.reports.online_settlement', ['group_by' => 'month', 'basis' => 'sent', 'period' => 'today', 'export' => 'csv']))->assertOk()->getContent();
        $this->assertStringContainsString(',2,980.00,0.00,88.00,7.60,20.00,864.40,0.00', $csv);
    }

    /** M36.04 The answers about online orders and money are the figures of the same tables. */
    public function test_an_asked_question_gets_the_same_figures(): void
    {
        $this->story();
        $user = $this->owner['user'];
        $orders = QuestionAnswers::of($this->business, $user, 'online_orders', []);
        // The 1 kg order waits for the seller's answer, now longer than allowed: it is new and late.
        $this->assertSame(['১', '১'], array_column($orders['rows'], 'count'));
        $this->assertSame(1, SellerOrder::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->where('state', SellerOrder::NEW)->count());

        $money = QuestionAnswers::of($this->business, $user, 'online_money', []);
        $this->assertSame([['১', '৳১৬০.০০'], ['০', '৳০.০০'], ['২', '৳৮৬৪.৪০']], array_map(fn (array $r) => [$r['count'], $r['amount']], $money['rows']));
        $this->assertStringContainsString('৳১৬০.০০', $money['text']);
    }

    // -------------------------------------------------------------- inside

    private function report(array $query): TestResponse
    {
        return $this->get(route('panel.reports.online_settlement', $query))->assertOk();
    }

    private function paisa(string $text): int
    {
        return (int) round(((float) ReportExport::plain($text)) * 100);
    }
}
