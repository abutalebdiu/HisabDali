<?php

namespace App\Modules\SafeDeals\Tests;

use App\Models\AuditLog;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\GatewayRecon\Models\GatewayStatement;
use App\Modules\OnlinePayments\Gateways\Outcome;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Support\OnlinePayments;
use App\Modules\OnlinePayments\Support\Refunds;
use App\Modules\PaymentDesk\Support\PaymentFigures;
use App\Modules\SafeDeals\Models\SafeDeal;
use App\Modules\SafeDeals\Models\SafeDealAccount;
use App\Modules\SafeDeals\Support\SafeDealMoney;
use App\Modules\SafeDeals\Support\SafeDeals;
use App\Modules\SafeDeals\Support\SafeDealSettings;
use App\Modules\SafeDeals\Support\SafeDealTroubles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** M80.18 Every paisa of a safe deal: kept, back, sent, fee; the seller's account; two people; what the desk, the check and the statements say; an account that goes. Added by hand (batch 48). */
class SafeDealMoneyTest extends TestCase
{
    use SafeDealSetup;

    private const ACCOUNT = ['kind' => 'bkash', 'holder_name' => 'রহিম মিয়া', 'number' => '০১৮৯৯-১২৩৪৫৬', 'password' => 'gopon-kotha'];

    /** @param array<string, mixed> $over */
    private function account(array $over = []): SafeDealAccount
    {
        $this->person->forceFill(['password' => Hash::make('gopon-kotha')])->save();
        $this->as($this->person);
        $this->post(route('account.safe_deals.account.save'), $over + self::ACCOUNT)->assertSessionHasNoErrors()->assertRedirect();

        return SafeDealAccount::query()->whereNull('replaced_at')->sole();
    }

    private function done(): SafeDeal
    {
        return $this->good($this->asker, $this->looking(), 'good');
    }

    public function test_two_people_send_it_to_an_account_that_is_old_enough(): void
    {
        $this->openDeals();
        $deal = $this->done();
        $this->admin('finance');
        $approve = fn () => $this->post(route('admin.safe_deals.approve', $deal->number));
        $this->whole($this->get(route('admin.safe_deals.index')))->assertSee($deal->number)->assertSee('অনুমোদন লাগবে');
        $approve()->assertSessionHas('error', __('safe_deals_admin.errors.no_account'));

        $this->person->forceFill(['password' => Hash::make('gopon-kotha')])->save();
        $this->as($this->person);
        $this->post(route('account.safe_deals.account.save'), ['password' => 'ভুল'] + self::ACCOUNT)->assertSessionHasErrors('password');
        $account = $this->account();
        $raw = (string) DB::table('safe_deal_accounts')->value('number');
        $this->assertSame(['01899123456', '3456', false], [$account->number, $account->last4, str_contains($raw, '01899123456')]);
        $page = (string) $this->whole($this->get(route('account.safe_deals.account')))->assertSee('••••৩৪৫৬')->getContent();
        $this->assertStringNotContainsString('01899123456', $page);
        $this->assertStringNotContainsString('01899123456', DB::table('audit_logs')->get()->toJson().DB::table('notifications')->get()->toJson());

        $first = $this->admin('finance');
        $approve()->assertSessionHas('error', __('safe_deals_admin.errors.new_account'));
        $this->travel(49)->hours();
        $first = $this->admin('finance');
        $approve()->assertSessionHas('success');
        $sent = fn (string $ref = 'BKPAY-77') => $this->post(route('admin.safe_deals.sent', $deal->number), ['reference' => $ref, 'sent_on' => now('Asia/Dhaka')->toDateString()]);
        $sent()->assertSessionHas('error', __('safe_deals_admin.errors.same_person'));

        // The seller types another one meanwhile: it is looked at again; the paper waits as it was, for the money may have gone already.
        $this->account(['number' => '01899123457']);
        $this->admin('finance');
        $sent()->assertSessionHas('error', __('safe_deals_admin.errors.account_changed'));
        $this->assertSame(['approved', null], [$deal->payout()->value('state'), $deal->payout()->value('reference')]);
        $approve()->assertSessionHas('error', __('safe_deals_admin.errors.new_account'));
        $this->travel(49)->hours();
        $this->admin('finance');
        $approve()->assertSessionHas('success');
        $this->whole($this->get(route('admin.safe_deals.show', $deal->number)))->assertSee('01899123457');
        $this->admin('finance');
        $sent('')->assertSessionHasErrors('reference');
        $sent()->assertSessionHas('success');
        $sent()->assertSessionHas('error');
        $deal->refresh();
        $this->assertSame(['released', 1800000, 'sent', 'BKPAY-77'], [$deal->hold->state, $deal->hold->released_paisa, $deal->payout->state, $deal->payout->reference]);
        $this->assertDoesNotMatchRegularExpression('/01899123457/', (string) $this->get(route('admin.safe_deals.show', $deal->number))->getContent());
        $this->assertMoneyFits();
        $this->as($this->person);
        $this->whole($this->get(route('account.safe_deals.show', $deal->number)))->assertSee('BKPAY-77')->assertSee('••••৩৪৫৭');
        $this->as($this->asker);
        $this->get(route('account.safe_deals.show', $deal->number))->assertOk()->assertDontSee('BKPAY-77')->assertDontSee('৩৪৫৭');

        // The file, and the payment company's list: the payment and the payout are ours.
        $this->admin('finance');
        $csv = $this->get(route('admin.safe_deals.file'))->assertOk()->streamedContent();
        $this->assertStringContainsString($deal->number, $csv);
        $this->assertStringContainsString('BKPAY-77', $csv);
        $this->assertStringNotContainsString('রহিম', $csv);
        $day = now('Asia/Dhaka')->format('d/m/Y h:i A');
        $lines = "Date Time,Trx ID,Transaction Amount,Transaction Type,Status\r\n{$day},BKPAY-77,-18000.00,Payout,Completed\r\n{$day},{$deal->hold->payment->txn_id},18000.00,Payment,Completed";
        $this->post(route('admin.gateway_statements.store'), ['gateway' => 'test', 'from_on' => now('Asia/Dhaka')->subDays(20)->toDateString(), 'to_on' => now('Asia/Dhaka')->toDateString(), 'file' => UploadedFile::fake()->createWithContent('x.csv', $lines)])->assertSessionHasNoErrors();
        $row = GatewayStatement::query()->sole();
        $this->assertSame([['payout', 'ok'], ['payment', 'ok']], $row->lines()->orderBy('row_no')->get()->map(fn ($l) => [$l->kind, $l->result])->all());
        $this->whole($this->get(route('admin.gateway_statements.show', [$row->id, 'show' => 'all'])))->assertSee(route('admin.safe_deals.show', $deal->number));
    }

    public function test_a_fee_is_said_to_both_and_divided_to_the_paisa(): void
    {
        $this->openDeals(['fee_on' => true, 'fee_bp' => 133, 'fee_by' => 'buyer']);
        $ad = $this->liveAd(['price_paisa' => 1000001]);
        $this->as($this->asker);
        // 1.33% of ৳10,000.01 is 13300.0133 paisa: ৳133.00.
        $this->whole($this->get(route('account.safe_deals.create', $ad->getKey())))->assertSee('HisabDali-র ফি (ক্রেতা দেন)')->assertSee('৳১৩৩')->assertSee('৳১০,১৩৩.০১');
        $deal = $this->asked($ad);
        $this->assertSame([13300, 1013301], [$deal->fee_paisa, $deal->pay_paisa]);
        $this->as($this->person);
        $this->get(route('account.safe_deals.show', $deal->number))->assertSee('HisabDali-র ফি (ক্রেতা দেন)');

        // The figure changes meanwhile: what was said stays.
        SafeDealSettings::fake(['on' => true, 'min_taka' => 500, 'max_taka' => 50000, 'fee_on' => true, 'fee_bp' => 500, 'fee_by' => 'seller']);
        $deal = $this->looking(deal: $this->agreed(deal: $deal));
        $this->good($this->asker, $deal, 'trouble', ['reason' => 'broken', 'words' => 'হাতল ভাঙা আছে।']);
        $this->good($this->person, $deal, 'offer', ['back' => '3333.33']);
        $deal = $this->good($this->asker, $deal, 'take', ['back' => '3333.33', 'goods' => '0']);
        // Fee for the part that is sold: 13300 × 666668 / 1000001 = 8866.67, so 8867; the rest of the fee goes back with the part.
        $h = $deal->hold;
        $this->assertSame([8867, 333333 + 13300 - 8867, 666668], [$h->fee_paisa, $h->refund_paisa, $deal->payout->net_paisa]);
        $this->assertSame($h->refund_paisa, $this->backs($deal));
        $this->assertMoneyFits();

        // Borne by the seller, sold whole; and one that is called off costs nobody a fee.
        $deal = $this->good($this->asker, $this->looking(deal: $this->agreed(deal: $this->asked($this->liveAd(['slug' => 'other-2'], 2)))), 'good');
        $this->assertSame([90000, 1800000, 1710000], [$deal->hold->fee_paisa, $deal->pay_paisa, $deal->payout->net_paisa]);
        $deal = $this->good($this->person, $this->paid(deal: $this->agreed(deal: $this->asked($this->liveAd(['slug' => 'other-3'], 3)))), 'off');
        $this->assertSame([0, 1800000], [$deal->hold->fee_paisa, $this->backs($deal)]);
        // One paisa sold with a high fee: it is the seller's.
        $this->assertSame(['refund' => 1799999, 'fee' => 0, 'net' => 1], SafeDealMoney::shares((new SafeDeal)->forceFill(['price_paisa' => 1800000, 'fee_paisa' => 900000, 'fee_by' => 'seller', 'pay_paisa' => 1800000]), 1799999));
        $this->assertMoneyFits();
    }

    public function test_the_desk_of_payments_knows_it(): void
    {
        $this->openDeals();
        $today = now('Asia/Dhaka')->toDateString();
        $deal = $this->looking();
        $now = fn () => (array) PaymentFigures::now()->first();
        $this->assertSame([1800000, 0, 0], [$now()['held'], $now()['due'], $now()['back']]);
        $deal = $this->good($this->asker, $deal, 'trouble', ['reason' => 'broken', 'words' => 'হাতল ভাঙা আছে।']);
        $this->good($this->person, $deal, 'offer', ['back' => '1000']);
        $deal = $this->good($this->asker, $deal, 'take', ['back' => '1000', 'goods' => '0']);
        // The clock of the database stands at the beginning of the test.
        DB::table('safe_deal_holds')->update(['release_from' => now()->subHour()]);
        $this->assertSame([0, 1700000, 100000, 1800000], [$now()['held'], $now()['due'], $now()['back'], $now()['total']]);
        $this->account();
        $this->travel(49)->hours();
        $one = $this->admin('finance');
        $this->assertContains('safe_deals', array_column(PaymentFigures::todo(), 'key'));
        $this->whole($this->get(route('admin.payment_desk.index')));
        $this->post(route('admin.safe_deals.approve', $deal->number))->assertSessionHas('success');
        $this->admin('finance');
        $day = now('Asia/Dhaka')->toDateString();
        $this->post(route('admin.safe_deals.sent', $deal->number), ['reference' => 'BKPAY-78', 'sent_on' => $day])->assertSessionHas('success');
        Refunds::done(PaymentRefund::query()->sole(), 'RF-1', $day, null);
        $flow = PaymentFigures::flow($today, $day)->sole();
        $this->assertSame([1800000, 0, 100000, 1700000, 0], [$flow->orders, $flow->own, $flow->back, $flow->sent, $flow->kept]);
        $days = PaymentFigures::days($today, $day, true);
        $this->assertSame([1800000, 1800000], [(int) $days->sum('paid'), (int) $days->sum('back') + (int) $days->sum('sent')]);
        $this->assertTrue(PaymentFigures::now()->isEmpty());
        $this->assertMoneyFits();
        $payment = OnlinePayment::query()->sole();
        $this->whole($this->get(route('admin.online_payments.index', ['q' => $deal->number])))->assertSee($payment->number);
        $this->whole($this->get(route('admin.online_payments.show', $payment->number)))->assertSee($deal->number)->assertSee('নিরাপদ লেনদেন');
        $this->whole($this->get(route('admin.online_payments.refunds')));
    }

    public function test_another_sum_waits_for_an_admin_and_is_not_called_off(): void
    {
        $this->openDeals();
        $deal = $this->agreed();
        $payment = $this->begun($deal);
        TestGateway::say($payment, Outcome::PAID, 1700000);
        $this->get(route('shop.pay.back', $payment->getKey()));
        $this->assertSame([OnlinePayment::REVIEW, SafeDeal::AGREED], [$payment->refresh()->state, $deal->refresh()->state]);
        $this->as($this->asker);
        $this->whole($this->get(route('account.safe_deals.show', $deal->number)))->assertSee('আবার টাকা দেবেন না');
        $this->travel(30)->hours();
        $this->assertSame(0, SafeDeals::run()['not_paid']);
        OnlinePayments::decide($payment, false, 'অঙ্ক মেলে না', null);
        $this->assertSame(1, SafeDeals::run()['not_paid']);
        $this->assertSame(1700000, $this->backs($deal));

        // No way to begin one with a company whose money HisabDali would pass on.
        $deal = $this->agreed(deal: $this->asked($deal->ad));
        $this->gateway(['settle_mode' => 'platform', 'legal_no' => 'L-1', 'legal_on' => '2026-12-01']);
        $this->press($this->asker, $deal, 'pay', ['gateway' => 'test'])->assertSessionHasErrors('deal');
        $this->assertSame(1, OnlinePayment::query()->count());
    }

    public function test_an_ad_taken_down_and_an_account_that_wants_to_go(): void
    {
        $this->openDeals();
        $deal = $this->paid();
        $ad = $deal->ad;
        $ad->forceFill(['state' => Ad::REJECTED])->save();
        $this->assertSame(SafeDeal::PAID, $deal->refresh()->state);
        $this->ban($this->person);

        // Neither of the two can leave while the money is on its way; it still comes to its end.
        foreach ([$this->person, $this->asker] as $who) {
            $this->assertStringContainsString('নিরাপদ লেনদেনের টাকা', (string) AccountDeletion::whyNot($who));
        }

        $this->account();
        $sets = fn ($who) => collect(ExportSets::personal($who))->whereIn('key', ['safe_deals', 'safe_deal_troubles', 'safe_deal_accounts'])->mapWithKeys(fn ($s) => [$s['key'] => $s['query']->get()]);
        $deal = $this->good($this->person, $deal, 'hand', ['code' => $deal->code]);
        $deal = $this->good($this->asker, $deal, 'trouble', ['reason' => 'broken', 'words' => 'হাতল ভাঙা আছে।', 'photos' => [$this->picture(9)]]);
        // The copy of one's own data holds the own words and nothing of the other one.
        [$mine, $theirs] = [$sets($this->asker), $sets($this->person)];
        $this->assertSame(['buyer', 'আজকেই নিতে চাই।', 'হাতল ভাঙা আছে।', 0], [$mine['safe_deals'][0]->side, $mine['safe_deals'][0]->my_words, $mine['safe_deal_troubles'][0]->my_words, count($mine['safe_deal_accounts'])]);
        $this->assertSame(['seller', self::WORDS, null, 1], [$theirs['safe_deals'][0]->side, $theirs['safe_deals'][0]->my_words, $theirs['safe_deal_troubles'][0]->my_words, count($theirs['safe_deal_accounts'])]);
        $admin = $this->admin();
        SafeDealTroubles::decide($deal, 0, false, 'ছবিতে ঠিক আছে।', $admin);
        $this->travel(50)->hours();
        SafeDeals::run();
        $this->assertSame([SafeDeal::DONE, Ad::REJECTED], [$deal->refresh()->state, $ad->refresh()->state]);
        $this->assertNull(AccountDeletion::whyNot($this->asker));
        $this->assertNotNull(AccountDeletion::whyNot($this->person));
        $this->post(route('admin.safe_deals.approve', $deal->number))->assertSessionHas('success');
        $this->admin();
        $this->post(route('admin.safe_deals.sent', $deal->number), ['reference' => 'BKPAY-79', 'sent_on' => now('Asia/Dhaka')->toDateString()])->assertSessionHas('success');
        $this->assertNull(AccountDeletion::whyNot($this->person));

        // What they wrote and the number go, the sums stay.
        DB::table('ad_sanctions')->delete();
        $open = $this->asked($this->liveAd(['slug' => 'other-5', 'user_id' => $this->newSeller()], 6));
        DB::transaction(fn () => SafeDeals::forget((string) $this->asker->getKey()));
        DB::transaction(fn () => SafeDeals::forget((string) $this->person->getKey()));
        $deal->refresh();
        $this->assertSame([null, null, null, 0, SafeDeal::OFF], [$deal->buyer_id, $deal->seller_id, $deal->way_words, $deal->photos()->count(), $open->refresh()->state]);
        $this->assertNull($deal->troubles()->value('words'));
        $this->assertSame(['-', null], [$deal->payout->account->number, $deal->payout->account->user_id]);
        $this->assertMoneyFits();
        $this->whole($this->get(route('admin.safe_deals.show', $deal->number)))->assertSee('একজন ব্যবহারকারী');
        $this->assertStringNotContainsString('হাতল', AuditLog::query()->withoutGlobalScopes()->get()->toJson(JSON_UNESCAPED_UNICODE));
    }

    private function newSeller(): string
    {
        $user = $this->newPerson(['name' => 'জামাল', 'mobile' => '+8801755667711']);
        $this->verify($user);

        return (string) $user->getKey();
    }
}
