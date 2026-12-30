<?php

namespace App\Modules\SafeDeals\Support;

use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Support\Refunds;
use App\Modules\PlatformPay\Support\Txns;
use App\Modules\SafeDeals\Models\SafeDeal;
use App\Modules\SafeDeals\Models\SafeDealHold;
use App\Modules\SafeDeals\Models\SafeDealPayout;
use App\Modules\SellerPayouts\Support\PayoutSettings;
use App\Modules\Stock\Support\Num;
use Closure;

/**
 * M80.18 Where the money of a safe deal is. It lies at the licensed payment
 * company all the time; here is only written what it has to do with it:
 *
 *     what the buyer paid = back to the buyer + fee of HisabDali + sent to the seller
 *
 * always to the paisa, also in the database (safe_deal_holds_check). Back goes
 * only through Refunds::owe; to the seller the company sends it, one admin
 * agrees and another writes the reference (as SellerPayouts, by the same
 * switch two_people). Called with the ad and the deal locked. Added by hand
 * (batch 48).
 */
final class SafeDealMoney
{
    /** The money is at the company (SafeDealPurpose::received). @return int paisa that go back at once */
    public static function received(OnlinePayment $payment): int
    {
        Txns::guard($payment);
        $deal = SafeDeal::query()->find($payment->about_id);
        $paisa = (int) $payment->amount_paisa;

        // Shut a moment ago, or the company does not keep the money any more: nothing new is kept, the job ends the deal.
        if ($deal === null || SafeDealGate::stopped() || ! SafeDealGate::keeps((string) $payment->gateway) || $deal->state !== SafeDeal::AGREED || $deal->pay_paisa !== $paisa || $deal->hold()->exists()) {
            Refunds::owe($payment, null, $paisa, $deal !== null && $deal->hold()->exists() ? 'double' : 'late');

            return $paisa;
        }

        $deal->forceFill(['state' => SafeDeal::PAID, 'paid_at' => now(), 'hand_by' => now()->addDays((int) SafeDealSettings::get('hand_days')), 'reminded_at' => null, 'code' => $deal->way === SafeDeal::PERSON ? SafeDealCodes::fresh() : null, 'code_tries' => 0])->save();
        (new SafeDealHold)->forceFill(['safe_deal_id' => $deal->getKey(), 'online_payment_id' => $payment->getKey(), 'amount_paisa' => $paisa])->save();
        SafeDeals::step($deal, 'paid', SafeDeal::BUYER, $deal->buyer, $paisa);
        SafeDeals::say($deal, SafeDeal::BUYER, 'deal_paid');
        SafeDeals::audit($deal, 'paid');
        SafeDealNotices::tell($deal, SafeDeal::SELLER, 'paid');

        return 0;
    }

    /** How a kept sum is divided when so much of the price goes back. The fee is taken only for the part that is really sold. @return array{refund: int, fee: int, net: int} */
    public static function shares(SafeDeal $deal, int $back): array
    {
        $fee = $deal->fee_paisa === 0 ? 0 : Num::mulDiv($deal->fee_paisa, $deal->price_paisa - $back, $deal->price_paisa);
        // Whole paisa: something is always left for the seller of what was sold.
        $fee = min($fee, $deal->fee_paisa, max(0, $deal->price_paisa - $back - 1));
        $refund = $back + ($deal->fee_by === SafeDeal::BUYER ? $deal->fee_paisa - $fee : 0);

        return ['refund' => $refund, 'fee' => $fee, 'net' => $deal->pay_paisa - $refund - $fee];
    }

    /** The deal is done: a part may go back, the rest waits to be sent to the seller. */
    public static function settle(SafeDeal $deal, int $back, string $reason): void
    {
        $hold = self::held($deal) ?? throw new SafeDealException('moved');
        $s = self::shares($deal, $back);
        $hold->forceFill(['refund_paisa' => $s['refund'], 'fee_paisa' => $s['fee'], 'release_from' => now()])->save();
        Refunds::owe($hold->payment, null, $s['refund'], $reason);
        (new SafeDealPayout)->forceFill(['safe_deal_id' => $deal->getKey(), 'net_paisa' => $s['net']])->save();
        SafeDealNotices::admins($deal, 'admin.safe_deal.pay', 'payout');
        $account = SafeDealAccounts::current($deal->seller_id === null ? null : (string) $deal->seller_id);
        $account === null && SafeDealNotices::tell($deal, SafeDeal::SELLER, 'account');
    }

    /** All of it goes back, the fee too; nothing when no money came. */
    public static function allBack(SafeDeal $deal, string $reason): void
    {
        $hold = self::held($deal);

        if ($hold !== null) {
            $hold->forceFill(['state' => SafeDealHold::CLOSED, 'refund_paisa' => $hold->amount_paisa, 'fee_paisa' => 0])->save();
            Refunds::owe($hold->payment, null, $hold->amount_paisa, $reason);
        }
    }

    /** One admin agrees that it goes to the account the seller has now. @throws SafeDealException */
    public static function approve(SafeDeal $deal, string $adminId): SafeDealPayout
    {
        return self::payout($deal, [SafeDealPayout::DUE, SafeDealPayout::APPROVED], $adminId, function (SafeDealPayout $row, SafeDeal $deal) use ($adminId) {
            // Again only when the seller typed another account after somebody agreed.
            $row->state === SafeDealPayout::DUE || ! $row->account?->isUsable() || throw new SafeDealException('moved');
            $account = SafeDealAccounts::current((string) $deal->seller_id);
            $account !== null || throw new SafeDealException('no_account', words: 'safe_deals_admin');
            $account->isUsable() || throw new SafeDealException('new_account', words: 'safe_deals_admin');
            $row->forceFill(['state' => SafeDealPayout::APPROVED, 'safe_deal_account_id' => $account->getKey(), 'approved_by' => $adminId, 'approved_at' => now()])->save();
            SafeDeals::audit($deal, 'payout_approved');
        });
    }

    /**
     * The company sent it; another admin writes the reference.
     *
     * @param  bool  $went  the seller typed another account after somebody agreed, but the money had gone to the one that was agreed to
     *
     * @throws SafeDealException
     */
    public static function sent(SafeDeal $deal, string $reference, string $sentOn, string $adminId, bool $went = false): SafeDealPayout
    {
        return self::payout($deal, [SafeDealPayout::APPROVED], $adminId, function (SafeDealPayout $row, SafeDeal $deal) use ($reference, $sentOn, $adminId, $went) {
            PayoutSettings::get('two_people') && (string) $row->approved_by === $adminId && throw new SafeDealException('same_person', words: 'safe_deals_admin');

            // The seller typed another account after somebody agreed: either it has gone to the old one, which the admin says, or it is agreed to
            // anew (approve). It stays as it is until then, so that money which has gone is never sent a second time.
            $went || $row->account?->isUsable() || throw new SafeDealException('account_changed', words: 'safe_deals_admin');
            $hold = self::held($deal) ?? throw new SafeDealException('moved');
            $row->forceFill(['state' => SafeDealPayout::SENT, 'reference' => $reference, 'sent_on' => $sentOn, 'sent_at' => now(), 'sent_by' => $adminId])->save();
            $hold->forceFill(['state' => SafeDealHold::RELEASED, 'released_paisa' => $row->net_paisa, 'released_at' => now(), 'sent_on' => $sentOn])->save();
            $deal->forceFill(['stuck_at' => null])->save();
            SafeDeals::step($deal, 'money_sent', 'admin', null, $row->net_paisa);
            SafeDeals::audit($deal, 'payout_sent', ['reference' => $reference] + ($row->account?->isUsable() ? [] : ['to' => 'old_account']));
            SafeDealNotices::tell($deal, SafeDeal::SELLER, 'money_sent');
        });
    }

    private static function held(SafeDeal $deal): ?SafeDealHold
    {
        return SafeDealHold::query()->where('safe_deal_id', $deal->getKey())->where('state', SafeDealHold::HELD)->with('payment')->lockForUpdate()->first();
    }

    /** @param list<string> $states @param Closure(SafeDealPayout, SafeDeal): mixed $do */
    private static function payout(SafeDeal $deal, array $states, string $adminId, Closure $do): SafeDealPayout
    {
        $deal->isOf($adminId) && throw new SafeDealException('own_deal', words: 'safe_deals_admin');

        return SafeDeals::tries(function () use ($deal, $states, $do) {
            $row = SafeDeals::lock((string) $deal->getKey());
            $payout = SafeDealPayout::query()->where('safe_deal_id', $row->getKey())->lockForUpdate()->first();
            $payout !== null && in_array($payout->state, $states, true) || throw new SafeDealException('moved');
            $do($payout, $row);

            return $payout;
        });
    }
}
