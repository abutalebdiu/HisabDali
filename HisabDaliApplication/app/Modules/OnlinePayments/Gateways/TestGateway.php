<?php

namespace App\Modules\OnlinePayments\Gateways;

use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use Illuminate\Support\Facades\Cache;

/**
 * M18.03 A payment company that does not exist: its page is ours
 * (/shop/pay/{payment}/test) and no money moves. For trying the whole way
 * without an agreement; it can never be used in production. Added by hand
 * (batch 15).
 */
final class TestGateway implements Gateway, PaysBack
{
    public static function fields(): array
    {
        return [];
    }

    public function start(OnlinePayment $payment, string $backUrl, string $notifyUrl): array
    {
        return ['url' => route('shop.pay.test', $payment->getKey()), 'ref' => 'TEST-'.$payment->number];
    }

    public function check(OnlinePayment $payment, array $back = []): Outcome
    {
        $said = Cache::get(self::key($payment));

        return match ($said['state'] ?? null) {
            Outcome::PAID, Outcome::RISKY => new Outcome($said['state'], $said['txn'], (int) $said['paisa'], ['test' => 'yes']),
            Outcome::FAILED, Outcome::CANCELLED => new Outcome($said['state'], said: ['test' => 'yes']),
            default => new Outcome(Outcome::WAITING, said: ['test' => 'yes']),
        };
    }

    /** What the buyer pressed on the test page, as a company's server would remember it. */
    public static function say(OnlinePayment $payment, string $state, ?int $paisa = null, ?string $txn = null): void
    {
        Cache::put(self::key($payment), ['state' => $state, 'paisa' => $paisa ?? $payment->amount_paisa, 'txn' => $txn ?? 'T'.mb_strtoupper(substr(sha1((string) $payment->getKey()), 0, 9))], now()->addDays(2));
    }

    /** M18.06 Done at once, unless sayBack() told something else. */
    public function payBack(OnlinePayment $payment, PaymentRefund $refund): PaidBack
    {
        return $this->back($refund);
    }

    public function askPaidBack(OnlinePayment $payment, PaymentRefund $refund): PaidBack
    {
        return $this->back($refund);
    }

    /** What the pretend company answers to the next questions about refunds: done, waiting, refused, or down (no answer). */
    public static function sayBack(string $state): void
    {
        Cache::put('online_payments.test.back', $state, now()->addDays(2));
    }

    private function back(PaymentRefund $refund): PaidBack
    {
        $state = (string) Cache::get('online_payments.test.back', PaidBack::DONE);

        return $state === 'down' ? throw new OnlinePaymentException('gateway_down')
            : new PaidBack($state, 'TR'.mb_strtoupper(substr(sha1((string) $refund->getKey()), 0, 9)), $state === PaidBack::REFUSED ? 'test' : null);
    }

    private static function key(OnlinePayment $payment): string
    {
        return 'online_payments.test.'.$payment->getKey();
    }
}
