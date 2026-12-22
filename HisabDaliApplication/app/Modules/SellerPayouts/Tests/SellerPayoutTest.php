<?php

namespace App\Modules\SellerPayouts\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Notifications\Models\Notification;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\OnlinePayments\Tests\OnlinePaymentTestSetup;
use App\Modules\SellerPayouts\Models\SellerPayout;
use App\Modules\SellerPayouts\Models\SellerPayoutAccount;
use App\Modules\SellerPayouts\Support\PayoutAccounts;
use App\Modules\SellerPayouts\Support\Payouts;
use App\Modules\SellerPayouts\Support\PayoutSettings;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** M18.08, M18.11 Sellers' accounts and payouts: two people, figures by hand, and what falls out. Goods cost ৳110 a kilo with ৳50 delivery, commission is 10%. Added by hand (batch 16). */
class SellerPayoutTest extends TestCase
{
    use OnlinePaymentTestSetup, RefreshDatabase;

    private const PASSWORD = 'Goponkotha-77';

    /** @param array<string, mixed> $over */
    private function rules(array $over = []): void
    {
        PayoutSettings::fake($over);
    }

    /** @param array<string, mixed> $over */
    private function accountForm(array $over = []): array
    {
        return $over + ['kind' => 'bkash', 'holder_name' => 'মোঃ রহিম', 'number' => '০১৭১১-২২৩৩৪৪', 'password' => self::PASSWORD];
    }

    private function withAccount(): SellerPayoutAccount
    {
        $row = PayoutAccounts::submit($this->business, ['kind' => 'bank', 'holder_name' => 'সাভার স্টোর', 'number' => '0112233445566', 'bank_name' => 'সোনালী ব্যাংক', 'branch_name' => 'সাভার', 'routing_no' => '200264100'], $this->ownerId);
        $row = PayoutAccounts::decide($row, true, null, null);
        SellerPayoutAccount::query()->whereKey($row->id)->update(['usable_from' => now()->subHour()]);

        return $row->refresh();
    }

    /** Orders of so many kilos with their buyers and the days over. @return list<\App\Modules\SellerOrders\Models\SellerOrder> */
    private function readyOrders(int ...$kilos): array
    {
        $orders = array_map(fn (int $kg) => $this->got($kg), $kilos);
        $this->over();

        return $orders;
    }

    /** The days after delivery are over. */
    private function over(): void
    {
        PaymentHold::query()->withoutGlobalScope('business')->whereNotNull('release_from')->toBase()->update(['release_from' => now()->subMinute()]);
    }

    private function draft(): SellerPayout
    {
        $this->assertSame(1, Payouts::make()['made']);

        return SellerPayout::query()->orderByDesc('number')->firstOrFail();
    }

    private function send(SellerPayout $payout, array $over = [])
    {
        return $this->post(route('admin.seller_payouts.sent', $payout->number), $over + ['reference' => 'EFT-৭৭১২', 'sent_on' => now('Asia/Dhaka')->toDateString()]);
    }

    private function approve(SellerPayout $payout)
    {
        return $this->post(route('admin.seller_payouts.approve', $payout->number));
    }

    public function test_the_account_is_given_with_the_password_and_checked_by_an_admin(): void
    {
        $this->rules();
        User::query()->whereKey($this->ownerId)->firstOrFail()->forceFill(['password' => Hash::make(self::PASSWORD)])->save();
        $this->owner['user'] = User::query()->findOrFail($this->ownerId);
        $this->asSeller();
        $this->get(route('panel.seller_payouts.index'))->assertOk()->assertSee(__('seller_payout.panel.no_account'));
        $to = route('panel.seller_payouts.account');
        $this->post($to, $this->accountForm(['password' => 'bhul']))->assertSessionHasErrors('password');
        $this->post($to, $this->accountForm(['number' => '১২৩']))->assertSessionHasErrors('number');
        $this->post($to, $this->accountForm(['kind' => 'bank']))->assertSessionHasErrors(['bank_name', 'branch_name', 'routing_no']);
        $this->post($to, $this->accountForm(['kind' => 'bank', 'number' => '০১১২ ২৩৩৪ ৪৫৫', 'bank_name' => 'সোনালী ব্যাংক', 'branch_name' => 'সাভার', 'routing_no' => '১২৩']))->assertSessionHasErrors('routing_no');
        $this->assertSame(0, SellerPayoutAccount::query()->count());

        $this->post($to, $this->accountForm())->assertSessionHasNoErrors()->assertSessionHas('success');
        $first = SellerPayoutAccount::query()->sole();
        $this->assertSame(['01711223344', '3344', 'waiting'], [$first->number, $first->last4, $first->state]);
        $this->assertStringNotContainsString('01711223344', (string) DB::table('seller_payout_accounts')->value('number'));
        $this->get(route('panel.seller_payouts.index'))->assertOk()->assertSee('••••3344')->assertDontSee('01711223344');
        $this->assertGreaterThan(0, Notification::query()->withoutGlobalScopes()->where('user_id', $this->ownerId)->where('body', 'like', '%3344%')->count());
        // The audit log has the last digits only.
        $this->assertStringNotContainsString('01711223344', AuditLog::query()->withoutGlobalScopes()->get()->toJson());

        // Another one before the first was looked at takes its place.
        $this->post($to, $this->accountForm(['kind' => 'bank', 'number' => '০১১২ ২৩৩৪ ৪৫৫', 'bank_name' => 'সোনালী ব্যাংক', 'branch_name' => 'সাভার', 'routing_no' => '২০০-২৬৪-১০০']))->assertSessionHasNoErrors();
        $second = SellerPayoutAccount::query()->where('state', 'waiting')->sole();
        $this->assertSame(['01122334455', '200264100', 'replaced'], [$second->number, $second->routing_no, $first->refresh()->state]);

        $this->asAdmin(['operations']);
        $this->get(route('admin.seller_payouts.accounts'))->assertOk();
        $this->post(route('admin.seller_payouts.accounts.accept', $second->id))->assertForbidden();
        $this->asAdmin(['finance']);
        $this->get(route('admin.seller_payouts.accounts'))->assertOk()->assertSee('01122334455')->assertSee($this->business->name);
        $this->post(route('admin.seller_payouts.accounts.refuse', $second->id), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('admin.seller_payouts.accounts.refuse', $second->id), ['note' => 'নাম মেলেনি'])->assertSessionHas('success');
        $this->post(route('admin.seller_payouts.accounts.accept', $second->id))->assertSessionHas('error');
        $this->asSeller();
        $this->get(route('panel.seller_payouts.index'))->assertOk()->assertSee('নাম মেলেনি');

        // Accepted: money may go there after the wait.
        $third = PayoutAccounts::submit($this->business, ['kind' => 'nagad', 'holder_name' => 'মোঃ রহিম', 'number' => '01811223355', 'bank_name' => null, 'branch_name' => null, 'routing_no' => null], $this->ownerId);
        $this->asAdmin();
        $this->post(route('admin.seller_payouts.accounts.accept', $third->id))->assertSessionHas('success');
        $this->assertFalse($third->refresh()->isUsable());
        $this->travel(47)->hours();
        $this->assertFalse($third->isUsable());
        $this->travel(2)->hours();
        $this->assertTrue($third->isUsable());
    }

    public function test_only_the_owner_changes_the_account(): void
    {
        $this->visitor();
        $this->signInStaff($this->business, 'manager');
        $this->get(route('panel.seller_payouts.index'))->assertOk();
        $this->post(route('panel.seller_payouts.account'), $this->accountForm())->assertForbidden();
    }

    public function test_one_approves_and_another_one_sends(): void
    {
        $this->rule('10');
        $this->gateway('test', ['fee_bp' => 150, 'seller_pays_fee' => true]);
        $this->rules();
        [$five, $two] = $this->readyOrders(5, 2);
        $this->assertSame(['made' => 0, 'no_account' => 1, 'small' => 0, 'open' => 0], Payouts::make());
        $account = $this->withAccount();

        $first = $this->asAdmin(['finance']);
        // ৳600 and ৳270, less 1.5% of each (900, 405 paisa) and 10% of the goods (5500, 2200).
        $this->get(route('admin.seller_payouts.index'))->assertOk()->assertSee($this->business->name)->assertSee('৳৮৭০');
        $this->post(route('admin.seller_payouts.make'))->assertSessionHas('success');
        $payout = SellerPayout::query()->sole();
        $this->assertSame([SellerPayout::DRAFT, 2, 87000, 7700, 1305, 0, 77995, 'provider', $first->id], [$payout->state, $payout->orders, $payout->left_paisa, $payout->withheld_paisa, $payout->fee_paisa, $payout->offset_paisa, $payout->net_paisa, $payout->settle_mode, $payout->made_by]);
        $this->assertSame('PO-'.now('Asia/Dhaka')->format('y').'-000001', $payout->number);
        $this->assertSame(['made' => 0, 'no_account' => 0, 'small' => 0, 'open' => 0], Payouts::make());
        $this->get(route('admin.seller_payouts.show', $payout->number))->assertOk()->assertSee($five->number)->assertSee($two->number)->assertSee('••••5566')->assertDontSee('0112233445566')->assertSee('৳৭৭৯.৯৫');

        // One order of it alone cannot go another way.
        $this->post(route('admin.online_payments.release', $this->hold($five)->id), ['reference' => 'X-১২৩', 'sent_on' => now('Asia/Dhaka')->toDateString()])->assertSessionHas('error');
        $this->send($payout)->assertSessionHas('error');
        $this->approve($payout)->assertSessionHas('success');
        $this->approve($payout)->assertSessionHas('error');
        $this->send($payout)->assertSessionHas('error', __('seller_payout.errors.same_person'));
        $this->assertSame(SellerPayout::APPROVED, $payout->refresh()->state);

        $this->asAdmin(['operations']);
        $this->get(route('admin.seller_payouts.show', $payout->number))->assertOk();
        $this->send($payout)->assertForbidden();
        $this->get(route('admin.seller_payouts.file', $payout->number))->assertForbidden();
        $second = $this->asAdmin(['finance']);
        // The whole number is there for the one who sends it.
        $this->get(route('admin.seller_payouts.show', $payout->number))->assertOk()->assertSee('0112233445566');

        $rows = array_map(str_getcsv(...), explode("\n", trim($this->get(route('admin.seller_payouts.file', $payout->number))->assertOk()->streamedContent())));
        $this->assertCount(3, $rows);
        $this->assertContains($this->hold($five)->payment->txn_id, array_column($rows, 10));
        $this->assertEqualsCanonicalizing([['64.00', '536.00'], ['26.05', '243.95']], array_map(fn ($r) => array_slice($r, -2), array_slice($rows, 1)));
        $list = $this->get(route('admin.seller_payouts.files'))->assertOk()->streamedContent();
        $this->assertStringContainsString('779.95', $list);
        $this->assertStringContainsString("'0112233445566", $list);
        $this->assertSame(2, AuditLog::query()->withoutGlobalScopes()->where('event', 'platform.payout.file')->count());

        $this->send($payout, ['reference' => ''])->assertSessionHas('error', __('seller_payout.errors.reference'));
        $this->send($payout, ['sent_on' => now()->addDays(3)->toDateString()])->assertSessionHasErrors('sent_on');
        $this->send($payout)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->send($payout)->assertSessionHas('error');
        $payout->refresh();
        $this->assertSame([SellerPayout::SENT, $first->id, $second->id, $account->id], [$payout->state, $payout->approved_by, $payout->sent_by, $payout->payout_account_id]);
        $holds = PaymentHold::query()->withoutGlobalScope('business')->orderByDesc('amount_paisa')->get();
        $this->assertSame([[PaymentHold::RELEASED, 53600, 5500, 900], [PaymentHold::RELEASED, 24395, 2200, 405]], $holds->map(fn ($h) => [$h->state, $h->released_paisa, $h->withheld_paisa, $h->fee_paisa])->all());
        $this->assertSame([77995, 0], [$holds->sum('released_paisa'), $this->balance()]);
        // The seller hears once, not once for each order.
        $this->assertSame([1, 0], [Notification::query()->withoutGlobalScopes()->where('user_id', $this->ownerId)->where('channel', 'in_app')->where('body', 'like', '%'.$payout->number.'%')->count(), Notification::query()->withoutGlobalScopes()->where('type', 'order.money_sent')->count()]);

        $this->asSeller();
        $this->get(route('panel.seller_payouts.index'))->assertOk()->assertSee($payout->number)->assertSee('৳৭৭৯.৯৫');
        $this->get(route('panel.seller_payouts.show', $payout->number))->assertOk()->assertSee($five->number)->assertSee($payout->reference);
        $other = BusinessSetup::create(User::factory()->create(), ['name' => 'অন্য দোকান', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        SellerPayout::query()->whereKey($payout->id)->update(['business_id' => $other->id]);
        $this->get(route('panel.seller_payouts.show', $payout->number))->assertNotFound();
    }

    public function test_an_order_that_may_not_go_any_more_falls_out_and_it_is_approved_again(): void
    {
        $this->rules();
        [$five, $two] = $this->readyOrders(5, 2);
        $this->withAccount();
        $payout = $this->draft();
        $this->asAdmin();
        $this->approve($payout)->assertSessionHas('success');
        Complaints::openForOrder($two->fresh(), 'less', 'ওজনে আধা কেজি কম', [], null);
        $this->asAdmin();
        $this->send($payout)->assertSessionHas('error', __('seller_payout.errors.changed'));
        $payout->refresh();
        $this->assertSame([SellerPayout::DRAFT, null, 1, 60000], [$payout->state, $payout->approved_by, $payout->orders, $payout->net_paisa]);
        $this->assertSame([$payout->id, null, PaymentHold::HELD], [$this->hold($five)->payout_id, $this->hold($two)->payout_id, $this->hold($five)->state]);

        // Nothing left: it is called off by itself.
        Complaints::openForOrder($five->fresh(), 'less', 'ওজনে আধা কেজি কম', [], null);
        $this->asAdmin();
        $this->approve($payout)->assertSessionHas('error');
        $this->assertSame([SellerPayout::CANCELLED, null], [$payout->refresh()->state, $this->hold($five)->payout_id]);
        $this->get(route('admin.seller_payouts.index', ['show' => 'cancelled']))->assertOk()->assertSee($payout->number);
        $this->asSeller();
        $this->get(route('panel.seller_payouts.show', $payout->number))->assertNotFound();
    }

    public function test_money_that_goes_back_after_the_yes_changes_the_payout(): void
    {
        $this->rules();
        [$five, $two] = $this->readyOrders(5, 2);
        $this->withAccount();
        $payout = $this->draft();
        $this->asAdmin();
        $this->approve($payout)->assertSessionHas('success');
        // A dispute decided meanwhile: ৳100 of one, all of the other.
        DB::transaction(fn () => Holds::dispute($five->fresh(), 10000));
        DB::transaction(fn () => Holds::dispute($two->fresh(), 27000));
        $this->asAdmin();
        $this->send($payout)->assertSessionHas('error', __('seller_payout.errors.changed'));
        $this->assertSame([SellerPayout::DRAFT, 1, 50000, null], [$payout->refresh()->state, $payout->orders, $payout->net_paisa, $this->hold($two)->payout_id]);
        $this->approve($payout)->assertSessionHas('success');
        $this->asAdmin();
        $this->send($payout)->assertSessionHas('success');
        $this->assertSame([50000, 0], [$this->hold($five)->released_paisa, $this->hold($two)->released_paisa ?? 0]);
    }

    public function test_a_payout_called_off_frees_its_orders_and_a_new_account_needs_a_new_yes(): void
    {
        $this->rules();
        [$five] = $this->readyOrders(5);
        $this->withAccount();
        $payout = $this->draft();
        $this->asAdmin();
        $this->post(route('admin.seller_payouts.cancel', $payout->number), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('admin.seller_payouts.cancel', $payout->number), ['note' => 'ভুল হিসাব'])->assertSessionHas('success');
        $this->assertSame([SellerPayout::CANCELLED, null], [$payout->refresh()->state, $this->hold($five)->payout_id]);
        $again = $this->draft();
        $this->assertStringEndsWith('-000002', $again->number);
        $this->approve($again)->assertSessionHas('success');

        // A new account between yes and sending: back to the one who says yes, and not before its wait is over.
        $new = PayoutAccounts::submit($this->business, ['kind' => 'bkash', 'holder_name' => 'মোঃ রহিম', 'number' => '01811223355', 'bank_name' => null, 'branch_name' => null, 'routing_no' => null], $this->ownerId);
        PayoutAccounts::decide($new, true, null, null);
        $this->asAdmin();
        $this->send($again)->assertSessionHas('error');
        $this->assertSame([SellerPayout::DRAFT, $new->id], [$again->refresh()->state, $again->payout_account_id]);
        $this->approve($again)->assertSessionHas('error', __('seller_payout.errors.account'));
        $this->assertSame(SellerPayout::DRAFT, $again->refresh()->state);
    }

    public function test_other_dues_are_kept_out_only_when_switched_on(): void
    {
        $this->rule('10');
        $this->rules();
        [$five, $two] = $this->readyOrders(5, 2);
        $this->withAccount();
        $this->owe(300);
        $plain = $this->draft();
        // 60000 - 5500 and 27000 - 2200.
        $this->assertSame([0, 79300], [$plain->offset_paisa, $plain->net_paisa]);
        Payouts::cancel($plain, 'আবার', null);

        $this->rules(['offset_dues' => true]);
        $payout = $this->draft();
        $this->assertSame([30000, 49300], [$payout->offset_paisa, $payout->net_paisa]);
        $this->asAdmin();
        $this->approve($payout)->assertSessionHas('success');
        $this->asAdmin();
        $this->send($payout)->assertSessionHas('success');
        $holds = PaymentHold::query()->withoutGlobalScope('business')->get();
        $this->assertSame([49300, 30000, 7700, 0, -30000], [$holds->sum('released_paisa'), $holds->sum('offset_paisa'), $holds->sum('withheld_paisa'), $this->balance(), $this->kinds()['offset']]);

        // In the seller's books all of it leaves "at the gateway", what was kept as an expense.
        $this->asSeller();
        $category = (string) array_key_first(CategoryVouchers::pickers('expense')['categories']);
        foreach ($holds as $hold) {
            $this->post(route('panel.online_money.write', $hold->id), ['account_id' => $this->cash, 'category_id' => $category])->assertSessionHasNoErrors()->assertSessionHas('success');
        }
        $this->assertSame([0, 49300, 37700], [$this->inBooks(Holds::ownAccount($this->business)), $this->inBooks($this->cash), $this->inBooks($category)]);
        $this->get(route('panel.seller_dues.index'))->assertOk()->assertSee(__('seller_dues.kinds.offset'));
    }

    public function test_dues_bigger_than_the_money_send_nothing_and_need_no_reference(): void
    {
        $this->rules(['offset_dues' => true, 'two_people' => false]);
        $this->readyOrders(2);
        $this->withAccount();
        $this->owe(1000);
        $payout = $this->draft();
        $this->assertSame([27000, 0], [$payout->offset_paisa, $payout->net_paisa]);
        $this->asAdmin();
        $this->approve($payout);
        $this->send($payout, ['reference' => ''])->assertSessionHas('success');
        $this->assertSame([SellerPayout::SENT, $payout->number, 73000], [$payout->refresh()->state, $payout->reference, $this->balance()]);
    }

    public function test_small_sums_wait_and_pretend_money_never_goes_with_real_money(): void
    {
        $this->rules(['min_taka' => 700]);
        $this->readyOrders(5);
        $this->withAccount();
        $this->assertSame(['made' => 0, 'no_account' => 0, 'small' => 1, 'open' => 0], Payouts::make());
        $this->readyOrders(2);
        // The gateway is real now; what was paid before was pretend.
        $this->gateway('test', ['sandbox' => false]);
        $this->assertSame(['made' => 0, 'no_account' => 0, 'small' => 0, 'open' => 0], Payouts::make());
        $this->gateway('test');
        $this->assertSame(87000, $this->draft()->net_paisa);

        $this->rules(['auto_make' => false]);
        $this->assertSame([], Payouts::run());
        $this->artisan('schedule:list')->assertSuccessful();
    }

    public function test_the_settings_and_the_two_people_rule_for_one_order(): void
    {
        PayoutSettings::fake(null);
        [$order] = $this->readyOrders(5);
        $form = ['two_people' => '0', 'auto_make' => '1', 'offset_dues' => '0', 'min_taka' => '৫০০', 'wait_hours' => '২৪', 'change_reason' => 'একজনই অ্যাডমিন'];
        $alone = fn () => $this->post(route('admin.online_payments.release', $this->hold($order)->id), ['reference' => 'BK-৭৭১', 'sent_on' => now('Asia/Dhaka')->toDateString()]);
        $this->asAdmin();
        $this->get(route('admin.seller_payouts.settings'))->assertOk();
        $alone()->assertSessionHas('error');
        $this->put(route('admin.seller_payouts.settings.save'), ['change_reason' => ''] + $form)->assertSessionHasErrors('change_reason');
        $this->put(route('admin.seller_payouts.settings.save'), $form)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([false, true, false, 500, 24], [PayoutSettings::get('two_people'), PayoutSettings::get('auto_make'), PayoutSettings::get('offset_dues'), PayoutSettings::get('min_taka'), PayoutSettings::get('wait_hours')]);
        $alone()->assertSessionHas('success');
        $this->assertSame(PaymentHold::RELEASED, $this->hold($order)->state);
        $this->asAdmin(['finance']);
        $this->put(route('admin.seller_payouts.settings.save'), $form)->assertForbidden();
    }

    public function test_every_page_opens_in_both_languages_and_every_word_is_there(): void
    {
        $this->rule('10');
        $this->rules(['two_people' => false]);
        $this->readyOrders(5);
        $this->withAccount();
        PayoutAccounts::submit($this->business, ['kind' => 'rocket', 'holder_name' => 'মোঃ রহিম', 'number' => '018112233556', 'bank_name' => null, 'branch_name' => null, 'routing_no' => null], $this->ownerId);
        $payout = $this->draft();
        foreach (['bn', 'en'] as $locale) {
            $clean = fn (string $url) => $this->withSession(['locale' => $locale])->get($url)->assertOk()->assertDontSee('seller_payout.')->assertDontSee('admin.menu.')->assertDontSee('panel.menu.');
            $this->asSeller();
            $clean(route('panel.seller_payouts.index'));
            $clean(route('panel.seller_payouts.show', $payout->number));
            $this->asAdmin();
            foreach (['draft', 'approved', 'sent', 'cancelled'] as $state) {
                $clean(route('admin.seller_payouts.index', ['show' => $state, 'q' => 'PO']));
            }
            foreach (['waiting', 'approved', 'refused', 'replaced'] as $state) {
                $clean(route('admin.seller_payouts.accounts', ['show' => $state]));
            }
            $clean(route('admin.seller_payouts.settings'));
            $clean(route('admin.seller_payouts.show', $payout->number));
            $payout->refresh()->state === SellerPayout::DRAFT ? $this->approve($payout) : $this->send($payout);
            $clean(route('admin.seller_payouts.show', $payout->number));
        }
        $this->assertSame(SellerPayout::SENT, $payout->refresh()->state);
        $flat = fn (string $l) => array_keys(\Illuminate\Support\Arr::dot((array) trans('seller_payout', [], $l)));
        $this->assertSame([], array_merge(array_diff($flat('bn'), $flat('en')), array_diff($flat('en'), $flat('bn'))));
        $this->assertSame(0, SellerLedger::account($this->business)->balance_paisa);
    }
}
