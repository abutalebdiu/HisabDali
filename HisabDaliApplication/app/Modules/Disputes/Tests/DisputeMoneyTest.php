<?php

namespace App\Modules\Disputes\Tests;

use App\Modules\Commission\Models\SellerLedgerEntry;
use App\Modules\Commission\Support\CommissionInvoices;
use App\Modules\Disputes\Models\Dispute;
use App\Modules\Disputes\Support\Disputes;
use App\Modules\Disputes\Support\DisputeSettings;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\OrderReturns\Support\OrderReturnException;
use App\Modules\OrderReturns\Support\OrderReturns;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Sellers\Support\Sellers;
use App\Modules\Settings\ShopRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M20.02 The money of a dispute, worked out by hand: held at the company, sent on, paid at the door, partly returned before. Added by hand (batch 16). */
class DisputeMoneyTest extends TestCase
{
    use DisputeTestSetup, RefreshDatabase;

    public function test_money_that_is_held_goes_back_from_there_when_the_decision_is_final(): void
    {
        ShopRules::fake(['door_code' => false, 'wrong_days' => 30]);
        $order = $this->online();
        $this->refused($order);
        $this->assertSame([60000, 5500], [Disputes::most($order), $this->balance()]);
        $dispute = $this->answered($this->dispute($order, ['wants' => 'part', 'wants_amount' => '২০০']));
        $this->assertSame([Dispute::SUPPORT, 20000, Dispute::FROM_REFUSED], [$dispute->state, $dispute->wants_paisa, $dispute->source]);

        // The days of the hold are over, but nothing is final: the money waits.
        $this->travel(4)->days();
        $this->assertSame('complaint', Holds::whyNot($this->hold($order)));

        $this->asAdmin();
        $this->decide($dispute, 'part', ['amount' => '৬০০.০১'])->assertSessionHasErrors('amount');
        $this->decide($dispute, 'part')->assertSessionHasErrors('amount');
        $this->decide($dispute, 'part', ['amount' => '১১০'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $dispute->refresh();
        // Both may still appeal: the buyer got less than wanted, the seller pays.
        $this->assertSame([Dispute::DECIDED, 11000, true, true, 0], [$dispute->state, $dispute->decision_paisa, Disputes::mayAppeal($dispute, 'buyer'), Disputes::mayAppeal($dispute, 'seller'), PaymentRefund::query()->count()]);
        $this->assertSame('complaint', Holds::whyNot($this->hold($order)));

        $this->travel(3)->days();
        $this->travel(1)->minutes();
        $this->assertSame(1, Disputes::run()['final']);
        $dispute->refresh();
        $refund = PaymentRefund::query()->sole();
        $this->assertSame([Dispute::DONE, 'hold', 'hold', 11000], [$dispute->state, $dispute->closed_how, $dispute->money_by, $dispute->given_paisa]);
        $this->assertSame(['dispute', 11000, 49000, 49000], [$refund->reason, $refund->amount_paisa, $this->hold($order)->left(), Disputes::most($order)]);
        // A fifth of the goods (৳110 of ৳550), so a fifth of the commission.
        $this->assertSame([4400, -1100], [$this->balance(), $this->kinds()['commission_back']]);
        $this->assertNull(Holds::whyNot($this->hold($order)));
        $this->assertSame(['left' => 49000, 'withheld' => 4400, 'fee' => 0, 'net' => 44600], Holds::figures($this->hold($order)));

        // The seller's books: ৳600 at the company, ৳110 of it given back.
        $this->asSeller();
        $this->assertSame(60000, $this->inBooks(Holds::ownAccount($this->business)));
        $this->get(route('panel.disputes.show', $dispute->number))->assertOk()->assertSee(__('dispute.books.do'));
        $heading = $this->heading();
        $this->post(route('panel.disputes.books', $dispute->number), ['category_id' => 'x'])->assertSessionHasErrors('category_id');
        $this->post(route('panel.disputes.books', $dispute->number), ['category_id' => $heading])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->post(route('panel.disputes.books', $dispute->number), ['category_id' => $heading])->assertSessionHas('error');
        $this->assertSame([49000, 11000, 0], [$this->inBooks(Holds::ownAccount($this->business)), $this->inBooks($heading), $this->inBooks($this->cash)]);

        // Returns after it: 5 kg cost ৳550, only ৳490 is left; 4 kg (৳440) fit.
        $line = $this->lineOf($order);
        try {
            OrderReturns::ask($order->refresh(), [$line => 5000], 'damaged', null, null);
            $this->fail('More than was paid went back.');
        } catch (OrderReturnException $e) {
            $this->assertSame('over_paid', $e->reason);
        }
        $return = OrderReturns::ask($order, [$line => 4000], 'damaged', null, null);
        OrderReturns::receive($this->business, $return, null, [], $this->ownerId);
        $this->assertSame([5000, 5000], [$this->hold($order)->left(), Disputes::most($order)]);
        // ৳44 is all that was left of the commission.
        $this->assertSame([0, -5500], [$this->balance(), $this->kinds()['commission_back']]);
    }

    public function test_after_a_return_only_what_is_left_can_go_back(): void
    {
        ShopRules::fake(['door_code' => false, 'wrong_days' => 30]);
        $order = $this->atDoor();
        OrderReturns::receive($this->business, OrderReturns::ask($order, [$this->lineOf($order) => 2000], 'wrong', null, null), $this->cash, [], $this->ownerId);
        // ৳600 paid, ৳220 given back; commission ৳55 less ৳22.
        $this->assertSame([38000, 38000, 3300], [Disputes::most($order->refresh()), $this->inBooks($this->cash), $this->balance()]);
        $this->complained($order);
        $dispute = $this->dispute($order, ['wants' => 'all']);
        $this->askFor($order, ['wants' => 'part', 'wants_amount' => '380.01'])->assertSessionHasErrors('dispute');

        // The seller gives in: final at once, and nobody holds the money.
        $this->asSeller();
        $this->post(route('panel.disputes.give', $dispute->number))->assertSessionHasNoErrors()->assertSessionHas('success');
        $dispute->refresh();
        $this->assertSame([Dispute::PAYING, 'seller', 38000, 'seller', 3300], [$dispute->state, $dispute->money_by, $dispute->given_paisa, $dispute->decided_side, $this->balance()]);
        $this->assertSame(0, Disputes::most($order));

        $this->giveBack($dispute, ['paid_ref' => ''])->assertSessionHasErrors('paid_ref');
        $this->giveBack($dispute, ['paid_on' => now('Asia/Dhaka')->addDay()->toDateString()])->assertSessionHasErrors('paid_on');
        $this->giveBack($dispute)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([Dispute::PAID, 0, 38000], [$dispute->refresh()->state, $this->inBooks($this->cash), $this->inBooks($this->heading())]);
        $this->assertSame(['bkash', 'BK৭৭AA'], [$dispute->paid_how, $dispute->paid_ref]);

        $this->asBuyer($this->buyer);
        $this->get(route('disputes.show', $dispute->number))->assertOk()->assertSee('৳৩৮০')->assertSee('BK৭৭AA');
        $this->post(route('disputes.got', $dispute->number))->assertSessionHasNoErrors();
        // ৳330 of goods were left, so all of the commission is gone; the ৳50 above it is delivery.
        $this->assertSame([Dispute::DONE, 'buyer', 0], [$dispute->refresh()->state, $dispute->closed_how, $this->balance()]);
        $this->assertSame(33000, (int) SellerLedgerEntry::query()->where('dispute_id', $dispute->id)->sole()->base_paisa);
        $this->assertSame('nothing_first', Disputes::whyNot($order->refresh()));
    }

    public function test_money_already_sent_on_comes_from_the_seller_and_again_when_it_did_not_arrive(): void
    {
        $order = $this->sentOn($this->online());
        // The commission was kept out of it.
        $this->assertSame([0, 60000], [$this->balance(), Disputes::most($order)]);
        $this->complained($order);
        $dispute = $this->answered($this->dispute($order));
        $first = $this->asAdmin(['finance']);
        $this->decide($dispute, 'all')->assertSessionHasNoErrors()->assertSessionHas('success');
        $dispute->refresh();
        $this->assertFalse(Disputes::mayAppeal($dispute, 'buyer'));

        // The seller accepts: nobody else could appeal, so it is final now.
        $this->asSeller();
        $this->post(route('panel.disputes.agree', $dispute->number))->assertSessionHasNoErrors();
        $dispute->refresh();
        $this->assertSame([Dispute::PAYING, 60000, 0], [$dispute->state, $dispute->given_paisa, PaymentRefund::query()->count()]);
        $this->giveBack($dispute)->assertSessionHasNoErrors();
        $voucher = $dispute->refresh()->voucher;
        $this->assertSame([-60000, 60000], [$this->inBooks($this->cash), $this->inBooks($this->heading())]);

        $this->asBuyer($this->buyer);
        $this->post(route('disputes.not_come', $dispute->number), ['body' => 'কিছু আসেনি'])->assertSessionHasNoErrors();
        $this->assertSame(Dispute::CHECK, $dispute->refresh()->state);
        $this->assertGreaterThan(0, $this->heard((string) $first->id, 'dispute.for_support'));
        $this->asAdmin(['support']);
        $this->post(route('admin.disputes.check', $dispute->number), ['came' => 'no', 'body' => 'নম্বর মেলেনি'])->assertForbidden();
        $this->asAdmin(['finance']);
        $this->post(route('admin.disputes.check', $dispute->number), ['body' => 'নম্বর মেলেনি'])->assertSessionHasErrors('came');
        $this->get(route('admin.disputes.show', $dispute->number))->assertOk()->assertSee(__('dispute.admin.check'));
        $this->post(route('admin.disputes.check', $dispute->number), ['came' => 'no', 'body' => 'নম্বর মেলেনি'])->assertSessionHasNoErrors();
        $this->assertSame(Dispute::PAYING, $dispute->refresh()->state);

        // The payment that never arrived leaves the books, the new one goes in: once in all.
        $this->giveBack($dispute, ['paid_ref' => 'BK88'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertTrue($voucher->refresh()->isReversed());
        $this->assertSame([-60000, 60000, 'BK88'], [$this->inBooks($this->cash), $this->inBooks($this->heading()), $dispute->refresh()->paid_ref]);

        // The buyer says nothing for a week.
        $this->travel(6)->days();
        $this->assertSame(0, Disputes::run()['silent']);
        $this->travel(2)->days();
        $this->assertSame(1, Disputes::run()['silent']);
        $this->assertSame([Dispute::DONE, 'silent', -5500], [$dispute->refresh()->state, $dispute->closed_how, $this->balance()]);
    }

    public function test_the_commission_of_two_disputes_and_a_month_adds_up(): void
    {
        DisputeSettings::fake(['appeal_days' => 0]);
        $order = $this->online();
        $this->refused($order, 1);
        $first = $this->answered($this->dispute($order, ['wants' => 'part', 'wants_amount' => '55']));
        $this->asAdmin();
        // No days to appeal: the money goes at once.
        $this->decide($first, 'part', ['amount' => '55'])->assertSessionHasNoErrors();
        $this->assertSame([Dispute::DONE, 4950, 54500], [$first->refresh()->state, $this->balance(), $this->hold($order)->left()]);

        $this->complained($order);
        $second = $this->answered($this->dispute($order));
        $this->asAdmin();
        $this->decide($second, 'all')->assertSessionHasNoErrors();
        $this->assertSame([54500, 'closed', 0], [$second->refresh()->given_paisa, $this->hold($order)->state, $this->balance()]);
        $this->assertSame([5500, 49500], SellerLedgerEntry::query()->where('kind', 'commission_back')->orderBy('entry_no')->pluck('base_paisa')->all());
        // Sold ৳550 and all of it back.
        $this->nextMonth();
        $this->assertSame(1, CommissionInvoices::make());
        $this->assertSame([0, 0], array_values((array) \Illuminate\Support\Facades\DB::table('commission_invoices')->select('sales_paisa', 'commission_paisa')->first()));
    }

    public function test_a_seller_who_does_not_pay_in_time_is_not_shown_until_they_do(): void
    {
        $order = $this->atDoor();
        $this->refused($order);
        $dispute = $this->answered($this->dispute($order, ['wants' => 'part', 'wants_amount' => '১০০']));
        $admin = $this->asAdmin();
        $this->decide($dispute, 'part', ['amount' => '100'])->assertSessionHasNoErrors();
        $this->asSeller();
        $this->post(route('panel.disputes.agree', $dispute->number))->assertSessionHasNoErrors();
        // The buyer got what was wanted, so nobody is left to appeal.
        $this->assertSame(Dispute::PAYING, $dispute->refresh()->state);
        $this->travel(2)->days();
        $this->assertSame(0, Disputes::run()['unpaid']);
        $this->assertNull(Sellers::whyNotPublish($this->business));
        $this->travel(2)->days();
        $told = $this->heard((string) $admin->id, 'dispute.for_support');
        $this->assertSame(1, Disputes::run()['unpaid']);
        $this->assertSame(0, Disputes::run()['unpaid']);
        $this->assertSame($told + 1, $this->heard((string) $admin->id, 'dispute.for_support'));
        $this->assertSame(['dispute', true], [Sellers::whyNotPublish($this->business), $dispute->refresh()->isLate()]);
        $this->assertNull(PublicListings::find($this->listing->slug));
        $this->asSeller();
        $this->get(route('panel.online_listings.index'))->assertOk()->assertSee(__('sellers.not_publish.dispute'));
        $this->get(route('panel.disputes.index'))->assertOk()->assertSee(__('sellers.not_publish.dispute'));

        $this->giveBack($dispute, ['paid_how' => 'cash', 'paid_ref' => ''])->assertSessionHasNoErrors();
        $this->assertNull(Sellers::whyNotPublish($this->business));
        $this->assertNotNull(PublicListings::find($this->listing->slug));
        // ৳100 of ৳550 of goods: 5500 - 1000.
        Disputes::got($dispute->refresh(), null);
        $this->assertSame(4500, $this->balance());
    }

    public function test_the_courier_has_the_money_the_buyer_paid_so_it_can_go_back(): void
    {
        $order = $this->atDoor(null);
        $this->assertSame([false, 60000], [$order->isPaid(), Disputes::most($order)]);
        $this->refused($order);
        $dispute = $this->dispute($order, ['wants' => 'part', 'wants_amount' => '50']);
        Disputes::give($dispute, $this->ownerId);
        $this->assertSame([5000, 55000], [$dispute->refresh()->given_paisa, Disputes::most($order)]);
        // What the courier still has does not change.
        $this->assertSame(60000, SellerOrders::leftToPay($this->business, $order->refresh()));
    }

    public function test_the_buyer_owes_it_still_so_only_goods_can_go_back(): void
    {
        $this->asBuyer($this->buyer);
        $this->add('5');
        $order = $this->bring($this->place(600)->parts()->withoutGlobalScope('business')->sole(), deliver: false);
        $order = SellerOrders::delivered($this->business, $order, null, $this->ownerId, ['holder' => 'buyer']);
        $this->refused($order);
        $this->assertSame([0, ['return']], [Disputes::most($order), Disputes::choices($order, OrderReturns::of($order)->first())]);
        $this->askFor($order, ['wants' => 'all'])->assertSessionHasErrors('wants');
        $this->askFor($order, ['wants' => 'return'])->assertSessionHasNoErrors();
    }

    public function test_goods_that_never_came_end_the_order_with_all_of_the_money_back(): void
    {
        $this->asBuyer($this->buyer);
        $order = $this->bring($this->part($this->pays($this->waiting())), deliver: false);
        $this->assertSame('nothing_first', Disputes::whyNot($order));
        $this->complained($order, 'not_come');
        $this->assertSame([Dispute::ALL], Disputes::choices($order));
        $dispute = $this->dispute($order);
        $this->travel(49)->hours();
        $this->assertSame(1, Disputes::run()['passed_on']);
        $this->asAdmin();
        $this->decide($dispute, 'all')->assertSessionHasNoErrors();
        $this->travel(4)->days();
        $this->assertSame(1, Disputes::run()['final']);
        $this->assertSame([Dispute::DONE, 'came_back', 60000], [$dispute->refresh()->state, $dispute->closed_how, $dispute->given_paisa]);
        $this->assertSame([SellerOrder::CAME_BACK, 'closed', 60000, 'came_back'], [$order->refresh()->state, $this->hold($order)->state, PaymentRefund::query()->sole()->amount_paisa, PaymentRefund::query()->sole()->reason]);
        $this->assertSame([0, 100], [$this->balance(), $this->stock()[0]]);
    }

    public function test_money_that_went_back_meanwhile_is_not_given_twice(): void
    {
        $order = $this->atDoor();
        $return = OrderReturns::ask($order, [$this->lineOf($order) => 2000], 'wrong', null, null);
        $this->travel(49)->hours();
        // Not answered in time: a dispute; then the seller does take the goods back after all.
        $dispute = $this->dispute($order, ['wants' => 'all']);
        $this->assertSame(Dispute::FROM_LATE, $dispute->source);
        OrderReturns::receive($this->business, $return->refresh(), $this->cash, [], $this->ownerId);
        $this->assertSame([Dispute::DONE, 'settled', 0], [$dispute->refresh()->state, $dispute->closed_how, $dispute->given_paisa]);
        $this->assertSame(OrderReturn::DONE, $return->refresh()->state);
    }

    /** Down and up again with a dispute, its return and two lowered commissions there. */
    public function test_the_tables_go_and_come_back_with_rows_in_place(): void
    {
        DisputeSettings::fake(['appeal_days' => 0]);
        $order = $this->online();
        $this->refused($order, 1);
        Disputes::give($this->dispute($order, ['wants' => 'part', 'wants_amount' => '55']), $this->ownerId);
        $this->complained($order);
        Disputes::give($this->dispute($order, ['wants' => 'part', 'wants_amount' => '55']), $this->ownerId);
        $this->complained($order);
        Disputes::give($this->dispute($order, ['wants' => 'return', 'lines' => [$this->lineOf($order) => '1']]), $this->ownerId);
        $this->assertSame([3, 2], [Dispute::query()->count(), SellerLedgerEntry::query()->where('kind', 'commission_back')->count()]);
        $tables = [require app_path('Modules/Disputes/Database/Migrations/2026_12_22_803000_create_disputes_tables.php'), require app_path('Modules/CodRemits/Database/Migrations/2026_12_22_803100_create_cod_remits_tables.php')];
        array_map(fn ($m) => $m->down(), array_reverse($tables));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('order_returns', 'dispute_id'));
        $this->assertSame(1, OrderReturn::query()->withoutGlobalScopes()->where('state', OrderReturn::AGREED)->count());
        array_map(fn ($m) => $m->up(), $tables);
        $this->assertSame([0, 2], [Dispute::query()->count(), SellerLedgerEntry::query()->where('kind', 'commission_back')->count()]);
    }
}
