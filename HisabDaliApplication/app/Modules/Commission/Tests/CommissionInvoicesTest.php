<?php

namespace App\Modules\Commission\Tests;

use App\Modules\Commission\Models\CommissionInvoice;
use App\Modules\Commission\Support\CommissionInvoices;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\OrderReturns\Support\OrderReturns;
use App\Modules\Sellers\Support\Sellers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M18.12 The month's invoice: what is in it, what is unpaid of it, its last day, and its pages. Added by hand (batch 14). */
class CommissionInvoicesTest extends TestCase
{
    use CommissionTestSetup;
    use RefreshDatabase;

    public function test_the_month_is_put_together_once_with_its_lines(): void
    {
        CommissionSettings::fake(['enabled' => true, 'vat_percent' => '15', 'tax_percent' => '1']);
        $this->rule('2');
        $order = $this->delivered();
        $this->delivered(3);
        OrderReturns::receive($this->business, OrderReturns::ask($order, [(string) $order->lines->sole()->id => 1000], 'wrong', null, null), $this->cash, [], $this->ownerId);
        $this->owe(5);
        $this->assertSame(0, CommissionInvoices::make());
        $month = now('Asia/Dhaka')->startOfMonth();
        $balance = $this->balance();

        $this->nextMonth();
        $this->assertSame(['made' => 1, 'stopped' => 0], CommissionInvoices::run());
        $invoice = CommissionInvoice::query()->sole();
        // ৳880 sold, ৳110 back: commission 15.40, VAT 2.31, tax 7.70, and the admin's ৳5.
        $this->assertSame([2, 77000, 1540, 231, 770, 500, 3041], [$invoice->orders, $invoice->sales_paisa, $invoice->commission_paisa, $invoice->vat_paisa, $invoice->tax_paisa, $invoice->other_paisa, $invoice->total_paisa]);
        $this->assertSame([$balance, 'open', $month->toDateString()], [$invoice->unpaid_paisa, $invoice->state(), $invoice->period->toDateString()]);
        $this->assertSame(now('Asia/Dhaka')->addDays(7)->toDateString(), $invoice->due_on->toDateString());
        $this->assertStringStartsWith('CI-'.now('Asia/Dhaka')->format('y').'-000001', $invoice->number);
        $this->assertSame(10, $invoice->entries()->count());
        $this->assertSame($invoice->total_paisa, (int) $invoice->entries()->sum('amount_paisa'));
        $this->assertSame(0, CommissionInvoices::make());

        // On paper for the seller and the admin; not for another business.
        $this->asSeller();
        $this->get(route('panel.seller_dues.index'))->assertOk()->assertSee($invoice->number)->assertSee($invoice->month());
        $this->get(route('panel.seller_dues.invoice', $invoice))->assertOk()->assertSee('৳৩০.৪১')->assertSee($order->number);
        $this->seller();
        $this->get(route('panel.seller_dues.invoice', $invoice))->assertNotFound();
        $this->asAdmin(['operations']);
        $this->get(route('admin.commission_invoices.index', ['show' => 'unpaid', 'q' => $invoice->number]))->assertOk()->assertSee($this->business->name);
        $this->get(route('admin.commission_invoices.print', $invoice))->assertOk()->assertSee($invoice->number);
    }

    public function test_payments_go_to_the_oldest_invoice_first(): void
    {
        $this->owe(100);
        $this->nextMonth();
        CommissionInvoices::make();
        $this->owe(50);
        $this->nextMonth();
        CommissionInvoices::make();
        $this->owe(30);
        $unpaid = fn () => CommissionInvoice::query()->orderBy('period')->pluck('unpaid_paisa')->all();
        $this->assertSame([10000, 5000], $unpaid());

        $this->asAdmin();
        $pay = fn (string $taka) => $this->post(route('admin.seller_dues.record', $this->business), ['method' => 'bank', 'amount_paid' => $taka, 'txn_id' => 'BANK-'.$taka, 'paid_on' => now('Asia/Dhaka')->toDateString()])->assertSessionHasNoErrors();
        $pay('60');
        $this->assertSame([4000, 5000], $unpaid());
        $pay('65');
        $this->assertSame([0, 2500], $unpaid());
        $this->assertSame(['paid', 'open'], CommissionInvoice::query()->orderBy('period')->get()->map->state()->all());
        $pay('500');
        $this->assertSame([0, 0], $unpaid());
        $this->assertSame(-44500, $this->balance());

        // A month paid in advance: its invoice is paid when it is made.
        $this->nextMonth();
        CommissionInvoices::make();
        $this->assertSame([0, 0, 0], $unpaid());
    }

    public function test_an_invoice_past_its_last_day_takes_the_products_out_until_it_is_paid(): void
    {
        $this->owe(100);
        $this->nextMonth();
        CommissionInvoices::run();
        $this->assertNull(Sellers::whyNotPublish($this->business->fresh()));
        $told = fn () => DB::table('notifications')->where('type', 'commission.dues')->where('channel', 'in_app')->count();
        $before = $told();
        $this->nextDays(6);
        CommissionInvoices::run();
        CommissionInvoices::run();
        $this->assertSame($before + 1, $told());
        $this->nextDays(2);
        $this->assertSame(['made' => 0, 'stopped' => 1], CommissionInvoices::run());
        $this->assertSame(['invoice', 'dues', 'overdue'], [$this->account()->stop_reason, Sellers::whyNotPublish($this->business->fresh()), CommissionInvoice::query()->sole()->state()]);
        SellerLedger::adjust($this->business, -10000, 'টাকা পেয়েছি', null);
        $this->assertNull(Sellers::whyNotPublish($this->business->fresh()));
    }

    public function test_the_admin_makes_them_by_hand(): void
    {
        $this->owe(100);
        $this->asAdmin();
        $this->post(route('admin.commission_invoices.make'))->assertSessionHas('success', __('seller_dues.invoices.none_to_make'));
        $this->nextMonth();
        $this->asAdmin();
        $this->post(route('admin.commission_invoices.make'))->assertSessionHas('success', __('seller_dues.invoices.made', ['count' => '১']));
        $this->assertNotNull(CommissionInvoice::query()->sole()->created_by);
    }

    private function nextDays(int $days): void
    {
        Carbon::setTestNow(now()->addDays($days));
    }
}
