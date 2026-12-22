<?php

namespace App\Modules\Commission\Tests;

use App\Modules\Commission\Models\SellerLedgerEntry;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\OrderReturns\Support\OrderReturns;
use App\Modules\SellerOrders\Support\SellerOrders;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M18.05 What a sale, a part of it and a return do to the seller's account. Added by hand (batch 14). */
class SellerLedgerTest extends TestCase
{
    use CommissionTestSetup;
    use RefreshDatabase;

    public function test_a_delivered_order_adds_commission_vat_and_tax_on_the_goods_only(): void
    {
        CommissionSettings::fake(['enabled' => true, 'vat_percent' => '15', 'tax_percent' => '1', 'due_limit' => 0]);
        $this->rule('2');
        $order = $this->delivered();

        // ৳550 of goods; the ৳50 delivery charge is not counted.
        $this->assertSame(['commission' => 1100, 'vat' => 165, 'tax' => 550], $this->kinds());
        $this->assertSame(1815, $this->balance());
        $first = SellerLedgerEntry::query()->orderBy('entry_no')->first();
        $this->assertSame([1, 55000, 200, (string) $order->id], [$first->entry_no, $first->base_paisa, $first->rate_bp, (string) $first->seller_order_id]);
        $this->assertSame([1100, 1265, 1815], SellerLedgerEntry::query()->orderBy('entry_no')->pluck('balance_after_paisa')->all());

        // The seller's own page shows it.
        $this->get(route('panel.seller_dues.index'))->assertOk()->assertSee('৳১৮.১৫')->assertSee($order->number)->assertSee(__('seller_dues.kinds.tax'));
    }

    public function test_nothing_is_written_without_a_rule_or_while_commission_is_off(): void
    {
        $this->delivered();
        $this->rule('2');
        CommissionSettings::fake(['enabled' => false, 'tax_percent' => '1']);
        $this->delivered();
        $this->assertSame([0, 0], [SellerLedgerEntry::query()->count(), $this->balance()]);
        $this->get(route('panel.seller_dues.index'))->assertOk()->assertSee(__('seller_dues.panel.off'));
    }

    public function test_only_what_the_buyer_took_is_counted(): void
    {
        $this->rule('2');
        $this->visitor();
        $part = $this->sent();
        SellerOrders::delivered($this->business, $part, $this->cash, $this->ownerId, ['took' => [(string) $part->lines->sole()->id => 3000]]);
        $this->assertSame(660, $this->balance());
    }

    public function test_a_return_gives_the_same_share_back_and_a_full_one_leaves_nothing(): void
    {
        CommissionSettings::fake(['enabled' => true, 'vat_percent' => '15', 'tax_percent' => '0.33', 'due_limit' => 0]);
        $this->rule('2.77');
        $order = $this->delivered();
        $line = (string) $order->lines->sole()->id;
        // 55000 x 2.77% = 1523.5; VAT 15% of 1524 = 228.6; tax 0.33% = 181.5.
        $this->assertSame(['commission' => 1524, 'vat' => 229, 'tax' => 182], $this->kinds());

        OrderReturns::receive($this->business, OrderReturns::ask($order, [$line => 2000], 'wrong', null, null), $this->cash, [], $this->ownerId);
        $kinds = $this->kinds();
        // The commission of ৳220 goes back (609.4), then VAT of what is left (137.25) and tax of ৳330 (108.9).
        $this->assertSame([915, 137, 109], [$kinds['commission'] + $kinds['commission_back'], $kinds['vat'] + $kinds['vat_back'], $kinds['tax'] + $kinds['tax_back']]);

        OrderReturns::receive($this->business, OrderReturns::ask($order->refresh(), [$line => 3000], 'wrong', null, null), $this->cash, [], $this->ownerId);
        $kinds = $this->kinds();
        $this->assertSame([0, 0, 0, 0], [$kinds['commission'] + $kinds['commission_back'], $kinds['vat'] + $kinds['vat_back'], $kinds['tax'] + $kinds['tax_back'], $this->balance()]);
    }

    public function test_an_entry_can_never_be_changed_or_deleted(): void
    {
        $this->owe(10);
        $entry = SellerLedgerEntry::query()->sole();

        foreach ([fn () => $entry->forceFill(['amount_paisa' => 1])->save(), fn () => $entry->delete()] as $try) {
            $this->assertThrows($try, \LogicException::class);
        }

        foreach (['update seller_ledger_entries set amount_paisa = 1', 'delete from seller_ledger_entries'] as $sql) {
            $this->assertThrows(fn () => DB::transaction(fn () => DB::statement($sql)), QueryException::class);
        }

        $this->assertSame(1000, $this->balance());
    }

    public function test_the_admin_puts_an_account_right_with_a_reason(): void
    {
        $this->asAdmin(['finance']);
        $to = route('admin.seller_dues.adjust', $this->business);
        $this->post($to, ['direction' => 'more', 'amount' => '৫০', 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post($to, ['direction' => 'up', 'amount' => '0', 'reason' => 'ভুল ছিল'])->assertSessionHasErrors(['direction', 'amount']);
        $this->post($to, ['direction' => 'more', 'amount' => '৫০.২৫', 'reason' => 'আগের হিসাব'])->assertSessionHasNoErrors();
        $this->post($to, ['direction' => 'less', 'amount' => '৮০', 'reason' => 'মাফ করা হলো'])->assertSessionHasNoErrors();
        $this->assertSame(-2975, $this->balance());
        $this->get(route('admin.seller_dues.show', $this->business))->assertOk()->assertSee('মাফ করা হলো')->assertSee(__('seller_dues.credit'));
        $this->get(route('admin.seller_dues.index', ['show' => 'credit']))->assertOk()->assertSee($this->business->name);
        $this->get(route('admin.seller_dues.index'))->assertOk()->assertDontSee($this->number());
        $this->get(route('admin.seller_dues.index', ['q' => $this->number()]))->assertOk()->assertSee($this->business->name);

        $this->asSeller();
        $this->get(route('panel.seller_dues.index'))->assertOk()->assertSee('মাফ করা হলো')->assertSee(__('seller_dues.credit'))->assertDontSee(__('seller_dues.pay.claim'));
    }

    public function test_who_may_see_and_write(): void
    {
        $this->asAdmin(['operations']);
        $this->get(route('admin.seller_dues.show', $this->business))->assertOk()->assertDontSee(__('seller_dues.adjust.button'));
        $this->post(route('admin.seller_dues.adjust', $this->business), ['direction' => 'less', 'amount' => '5', 'reason' => 'চেষ্টা'])->assertForbidden();
        $this->put(route('admin.seller_dues.limit', $this->business), ['limit_note' => 'চেষ্টা'])->assertForbidden();
        $this->post(route('admin.commission_invoices.make'))->assertForbidden();
        $this->asAdmin(['content']);
        $this->get(route('admin.seller_dues.index'))->assertForbidden();
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.seller_dues.index'))->assertForbidden();
    }
}
