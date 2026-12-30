<?php

namespace App\Modules\ServiceBills\Tests;

use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\CommerceReports\Support\SettlementFigures;
use App\Modules\Commission\Models\SellerLedgerEntry;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Commission\Support\SellerStanding;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\PaymentDesk\Support\PaymentFigures;
use App\Modules\PaymentSecurity\Support\Checks;
use App\Modules\SellerPayouts\Models\SellerPayout;
use App\Modules\SellerPayouts\Models\SellerPayoutAccount;
use App\Modules\SellerPayouts\Support\Payouts;
use App\Modules\SellerPayouts\Support\PayoutSettings;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Support\Bills;
use App\Support\Fields\CustomFields;
use Carbon\CarbonImmutable;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use ReflectionMethod;
use Tests\TestCase;

/** M81.09 The online money of a service bill on its way to the provider: less what HisabDali gets, with the same payouts as a shop's. Added by hand (batch 23). */
class OnlineMoneyTest extends TestCase
{
    use BillOnlineTestSetup, RefreshDatabase;

    private function balance(): int
    {
        return (int) SellerLedger::account((string) $this->cool->business_id)->balance_paisa;
    }

    private function sentOn(PaymentHold $hold)
    {
        return $this->post(route('admin.online_payments.release', $hold->id), ['reference' => 'BK-৭৭১', 'sent_on' => now('Asia/Dhaka')->toDateString()]);
    }

    public function test_the_provider_gets_it_less_what_hisabdali_gets(): void
    {
        // What the provider's own books need to follow by themselves (M81.11).
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class]);
        $this->gateway('test', ['fee_bp' => 150, 'seller_pays_fee' => true]);
        $bill = $this->paidBill($this->fees());
        $hold = $this->hold($bill);
        // ৳520: ৳50 commission, ৳7.50 VAT, ৳20 the buyer's fee, ৳10 for the job; the company takes 1.5%.
        $this->assertSame(['left' => 52000, 'withheld' => 8750, 'fee' => 780, 'net' => 42470], Holds::figures($hold));
        $this->assertSame(['days', 8750, 8750], [Holds::whyNot($hold), Holds::covers((string) $this->cool->business_id), $this->balance()]);

        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $bill->booking->number))->assertOk()->assertSee('৳৪২৪.৭০')->assertSee(__('service_online.panel.account_link'));
        $this->get(route('panel.online_money.index'))->assertOk()->assertSee($bill->number)->assertSee('৳৪২৪.৭০')->assertSee(route('panel.service_bookings.show', $bill->booking->number));

        $this->signInAdmin(['super']);
        $this->sentOn($hold)->assertSessionHas('error');
        $this->get(route('admin.online_payments.holds', ['show' => 'held']))->assertOk()->assertSee($bill->number)->assertSee($this->cool->business->name);
        $this->travel(25)->hours();
        $this->signInAdmin(['super']);
        foreach ([$bill->number, $bill->booking->number, mb_strtolower($bill->number)] as $q) {
            $this->get(route('admin.online_payments.holds', ['q' => $q]))->assertOk()->assertSee('৳৪২৪.৭০');
            $this->get(route('admin.online_payments.index', ['q' => $q]))->assertOk()->assertSee($this->last()->number);
        }
        $this->sentOn($hold)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->sentOn($hold)->assertSessionHas('error');
        $hold = $this->hold($bill);
        $this->assertSame([PaymentHold::RELEASED, 42470, 8750, 780], [$hold->state, $hold->released_paisa, $hold->withheld_paisa, $hold->fee_paisa]);
        $this->assertSame([0, -8750, (string) $bill->id], [$this->balance(), (int) SellerLedgerEntry::query()->where('kind', 'withheld')->sole()->amount_paisa, (string) SellerLedgerEntry::query()->where('kind', 'withheld')->sole()->service_bill_id]);
        $this->assertSame(1, DB::table('notifications')->where('user_id', $this->cool->business->owner_id)->where('channel', 'in_app')->where('title', __('service_online.notice.provider.money_sent.title'))->count());
        $this->get(route('admin.online_payments.holds', ['show' => 'released']))->assertOk()->assertSee($bill->number);
        $this->get(route('admin.online_payments.show', $this->last()->number))->assertOk()->assertSee($bill->number);

        // Into the provider's own books: out of "at the payment company".
        $this->asProvider();
        $this->get(route('panel.seller_dues.index'))->assertOk();
        $this->get(route('panel.service_bookings.show', $bill->booking->number))->assertOk()->assertSee(__('service_online.panel.paid', ['amount' => Money::show(52000), 'way' => $hold->payment->gatewayLabel()]));
        $pickers = CategoryVouchers::pickers('expense');
        $own = Holds::ownAccount($this->cool->business);
        $cash = (string) array_key_first(array_diff_key($pickers['payments'], [(string) $own => 1]));
        $before = $this->inBooks($own);
        $category = (string) array_key_first($pickers['categories']);
        $this->post(route('panel.online_money.write', $hold->id), ['account_id' => $cash, 'category_id' => $category])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([-52000, 42470], [$this->inBooks(Holds::ownAccount($this->cool->business)) - $before, $this->inBooks($cash)]);
        // The transfer and the expense. Of the ৳95.30 kept, ৳20 were the buyer's fee for HisabDali: no cost of the provider (M81.11).
        $this->assertSame(2, DB::table('vouchers')->where('business_id', $this->cool->business_id)->where('notes', 'like', '%'.$bill->number.'%')->where('notes', 'like', 'সেবার বিল%অনলাইন টাকা')->count());
        $this->assertSame(7530, $this->inBooks($category));
    }

    public function test_two_people_send_it_with_a_payout(): void
    {
        PayoutSettings::fake(['two_people' => true, 'min_taka' => 100, 'offset_dues' => true]);
        $bill = $this->paidBill($this->fees());
        $other = $this->paidBill($this->fees(), ['slot' => '14-16']);
        // Of this one all is in the provider's hand: what HisabDali gets of it is an ordinary due.
        $cash = $this->bill($this->fees(), ['slot' => '16-18']);
        Bills::take($cash, 'cash', 52000, null, (string) Str::uuid(), null);
        $this->assertSame([26250, 17500], [$this->balance(), Holds::covers((string) $this->cool->business_id)]);
        $this->withAccount();
        $this->assertSame(0, Payouts::make()['made']);
        $this->over();
        $this->assertSame(1, Payouts::make()['made']);
        $payout = SellerPayout::query()->sole();
        $this->assertSame([2, 104000, 17500, 8750, 77750], [$payout->orders, $payout->left_paisa, $payout->withheld_paisa, $payout->offset_paisa, $payout->net_paisa]);

        $this->signInAdmin(['super']);
        $this->sentOn($this->hold($bill))->assertSessionHas('error');
        $this->get(route('admin.seller_payouts.show', $payout->number))->assertOk()->assertSee($bill->number)->assertSee($other->number);
        $file = $this->get(route('admin.seller_payouts.file', $payout->number))->assertOk()->streamedContent();
        $this->assertStringContainsString($bill->number, $file);
        $this->post(route('admin.seller_payouts.approve', $payout->number))->assertSessionHas('success');
        $this->signInAdmin(['super']);
        $this->post(route('admin.seller_payouts.sent', $payout->number), ['reference' => 'EFT-১', 'sent_on' => now('Asia/Dhaka')->toDateString()])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([SellerPayout::SENT, 0, 77750], [$payout->refresh()->state, $this->balance(), (int) PaymentHold::query()->withoutGlobalScope('business')->sum('released_paisa')]);
        $this->assertSame([], SettlementFigures::wrongPayouts(DB::table('payment_holds as h')->where('h.business_id', $this->cool->business_id)));

        $this->asProvider();
        $this->get(route('panel.seller_payouts.index'))->assertOk()->assertSee($payout->number)->assertSee(__('service_online.panel.payouts_intro'));
        $this->get(route('panel.seller_payouts.show', $payout->number))->assertOk()->assertSee($bill->number);
        $this->asProvider($this->cold);
        $this->get(route('panel.seller_payouts.show', $payout->number))->assertNotFound();
        $this->get(route('panel.online_money.index'))->assertOk()->assertDontSee($bill->number);
    }

    public function test_a_complaint_holds_it_and_lets_it_fall_out_of_a_payout(): void
    {
        PayoutSettings::fake(['two_people' => true, 'min_taka' => 0]);
        $bill = $this->paidBill();
        $this->withAccount();
        $this->over();
        $this->assertNull(Holds::whyNot($this->hold($bill)));
        $this->assertSame(1, Payouts::make()['made']);
        (new Complaint)->forceFill([
            'service_booking_id' => $bill->service_booking_id, 'business_id' => $this->cool->business_id, 'number' => 'CP-261227-0001', 'by_side' => Complaint::BUYER, 'user_id' => $this->buyer->id, 'person_name' => 'করিম', 'person_mobile' => '+8801755667788',
            'kind' => 'bad_work', 'state' => Complaint::OPEN, 'waits_on' => 'seller', 'waits_since' => now(), 'opened_at' => now(), 'due_by' => now()->addDays(2),
        ])->save();
        $this->assertSame('complaint', Holds::whyNot($this->hold($bill)));
        $this->signInAdmin(['super']);
        $payout = SellerPayout::query()->sole();
        $this->post(route('admin.seller_payouts.approve', $payout->number))->assertSessionHas('error');
        $this->assertSame([SellerPayout::CANCELLED, null], [$payout->refresh()->state, $this->hold($bill)->payout_id]);
        $this->assertSame(0, Payouts::make()['made']);
    }

    public function test_what_waits_at_the_company_is_nobodys_debt(): void
    {
        CommissionSettings::fake(['enabled' => false, 'vat_percent' => 15, 'due_limit' => 50, 'limit_days' => 0]);
        $this->paidBill($this->fees());
        $this->assertSame([8750, false], [$this->balance(), SellerStanding::stopped($this->cool->business)]);
        // The same by hand is a due.
        $cash = $this->bill($this->fees(), ['slot' => '14-16']);
        Bills::take($cash, 'cash', 52000, null, (string) Str::uuid(), null);
        $this->assertTrue(SellerStanding::stopped($this->cool->business));
    }

    public function test_a_part_by_hand_keeps_out_no_more_than_there_is(): void
    {
        $bill = $this->bill($this->fees());
        Bills::take($bill, 'cash', 50000, null, (string) Str::uuid(), null);
        $this->asBuyer();
        $this->press($bill)->assertRedirect();
        $this->pays($this->last());
        // ৳20 online, HisabDali gets ৳87.50: ৳67.50 stay a due.
        $this->assertSame(['left' => 2000, 'withheld' => 2000, 'fee' => 0, 'net' => 0], Holds::figures($this->hold($bill)));
        $this->over();
        $this->signInAdmin(['super']);
        $this->sentOn($this->hold($bill))->assertSessionHas('success');
        $this->assertSame(6750, $this->balance());
    }

    public function test_the_figures_of_the_admin_and_the_reports_have_it(): void
    {
        $bill = $this->paidBill($this->fees());
        $flow = PaymentFigures::flow(now('Asia/Dhaka')->toDateString(), now('Asia/Dhaka')->toDateString())->sole();
        $this->assertSame([52000, 0], [$flow->orders, $flow->own]);
        $sums = new ReflectionMethod(Checks::class, 'sums');
        $this->assertSame([], $sums->invoke(null)[1]['list']);
        DB::table('service_bill_payments')->update(['amount_paisa' => 100]);
        $this->assertSame([$this->last()->number], $sums->invoke(null)[1]['list']);

        $day = CarbonImmutable::now('Asia/Dhaka');
        $rows = SettlementFigures::grouped(SettlementFigures::holds((string) $this->cool->business_id, $day, $day, 'paid'), 'order', 'paid');
        $this->assertSame([[$bill->number, null, $bill->booking->number, 52000, 52000]], array_map(fn (array $r) => [$r['number'], $r['order_id'], $r['booking'], $r['paid'], $r['held']], $rows));
    }

    public function test_the_pages_of_a_provider_without_a_shop(): void
    {
        $owner = $this->asProvider();
        $this->assertNotContains('M15', CustomFields::modulesOn($this->cool->business));
        $this->get(route('panel.home'))->assertOk()->assertSee(route('panel.online_money.index'))->assertSee(route('panel.seller_payouts.index'));
        $this->get(route('panel.online_money.index'))->assertOk()->assertSee(__('service_online.panel.money_intro'))->assertDontSee(__('online_payment.seller.intro'));
        $owner->forceFill(['password' => Hash::make('Goponkotha-77')])->save();
        $this->asProvider();
        $this->post(route('panel.seller_payouts.account'), ['kind' => 'bkash', 'holder_name' => 'মোঃ রহিম', 'number' => '০১৭১১-২২৩৩৪৪', 'password' => 'Goponkotha-77'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('3344', SellerPayoutAccount::query()->sole()->last4);
        $this->assertGreaterThan(0, DB::table('notifications')->where('user_id', $owner->id)->where('type', 'service.dues')->count());
        $this->rules(['online_on' => 0]);
        $this->asProvider();
        $this->get(route('panel.home'))->assertOk()->assertDontSee(route('panel.online_money.index'));
        $this->withSession(['locale' => 'en']);
        foreach (['panel.online_money.index', 'panel.seller_payouts.index'] as $name) {
            $this->get(route($name))->assertOk()->assertDontSee('service_online.')->assertDontSee('online_payment.')->assertDontSee('seller_payout.panel');
        }
        // Neither a shop nor a provider of services.
        DB::table('business_modules')->where('business_id', $this->cool->business_id)->where('module', 'M81')->update(['enabled' => false]);
        $this->asProvider();
        $this->get(route('panel.online_money.index'))->assertRedirect(route('panel.home'));
    }

    public function test_all_of_batch_23_goes_back_and_comes_again_with_money_in_it(): void
    {
        $bill = $this->paidBill($this->fees());
        $files = collect([...glob(app_path('Modules/*/Database/Migrations/2026_12_28_*.php')), /* batch 48: yearly contracts, members, offices (M81.16) */ ...glob(base_path('app/Modules/Service*/Database/Migrations/2027_01_22_1*.php'))])->sortBy(fn (string $f) => basename($f))->map(fn (string $f) => require $f)->values();
        $files->reverse()->each(fn ($m) => $m->down());
        // The paper of the money stays, though the bill is gone with its table.
        $this->assertSame([1, 1], [DB::table('payment_holds')->where('amount_paisa', $bill->total_paisa)->count(), DB::table('online_payments')->where('purpose', 'service_bill')->count()]);
        $files->each(fn ($m) => $m->up());
        $this->assertSame([1, 1, 0], [DB::table('payment_holds')->count(), DB::table('pg_constraint')->where('conname', 'payment_holds_one_check')->count(), DB::table('service_bills')->count()]);
    }

    public function test_the_tables_go_back_and_come_again_with_money_in_them(): void
    {
        $bill = $this->paidBill();
        $path = app_path('Modules/ServiceBills/Database/Migrations/2026_12_28_102500_open_holds_to_service_bills.php');
        $migration = require $path;
        $migration->down();
        $this->assertSame(1, DB::table('payment_holds')->whereNull('seller_order_id')->count());
        $migration->up();
        $this->assertSame((string) $bill->id, DB::table('payment_holds')->value('service_bill_id'));
        $this->assertSame(ServiceBill::PAID, $bill->refresh()->state);
        $this->expectExceptionMessage('payment_holds_one_check');
        DB::table('payment_holds')->update(['service_bill_id' => null]);
    }
}
