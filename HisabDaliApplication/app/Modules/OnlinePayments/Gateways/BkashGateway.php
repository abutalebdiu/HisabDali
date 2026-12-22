<?php

namespace App\Modules\OnlinePayments\Gateways;

use App\Modules\Ledger\Support\Money;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use Illuminate\Support\Facades\Cache;

/**
 * M18.03 bKash checkout (tokenized checkout, URL based): grant token, create,
 * the buyer pays at bKash, execute, and the payment's status. Written from
 * bKash's published API; to be tried with the real merchant account before
 * it is switched on. Added by hand (batch 15).
 */
final class BkashGateway implements Gateway, PaysBack
{
    use CallsGateway;

    private const OK = '0000';

    public static function fields(): array
    {
        return ['app_key' => false, 'app_secret' => false, 'username' => false, 'password' => false];
    }

    public function start(OnlinePayment $payment, string $backUrl, string $notifyUrl): array
    {
        $said = $this->call('create', '/tokenized/checkout/create', [
            'mode' => '0011',
            'payerReference' => $payment->number,
            'callbackURL' => $backUrl,
            'amount' => Money::toTaka($payment->amount_paisa),
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => $payment->number,
        ]);

        if (($said['statusCode'] ?? null) !== self::OK || blank($said['paymentID'] ?? null) || ! str_starts_with((string) ($said['bkashURL'] ?? ''), 'https://')) {
            throw new OnlinePaymentException('gateway_refused', ['why' => (string) self::text($said['statusMessage'] ?? null)]);
        }

        return ['url' => (string) $said['bkashURL'], 'ref' => (string) $said['paymentID']];
    }

    public function check(OnlinePayment $payment, array $back = []): Outcome
    {
        if ($payment->gateway_ref === null) {
            return new Outcome(Outcome::WAITING);
        }

        $id = ['paymentID' => $payment->gateway_ref];

        // The buyer finished at bKash: only execute moves the money. Said twice, bKash refuses the second and the status tells.
        if (($back['status'] ?? null) === 'success') {
            $said = $this->call('execute', '/tokenized/checkout/execute', $id);

            if (($said['statusCode'] ?? null) === self::OK && ($said['transactionStatus'] ?? null) === 'Completed') {
                return $this->outcome($payment, $said, $back);
            }
        }

        return $this->outcome($payment, $this->call('status', '/tokenized/checkout/payment/status', $id), $back);
    }

    /** M18.06 */
    public function payBack(OnlinePayment $payment, PaymentRefund $refund): PaidBack
    {
        $said = $this->call('refund', '/tokenized/checkout/payment/refund', [
            'paymentID' => (string) $payment->gateway_ref, 'trxID' => (string) $payment->txn_id, 'amount' => Money::toTaka($refund->amount_paisa),
            'sku' => $payment->number, 'reason' => $refund->reason,
        ]);

        if (($said['statusCode'] ?? null) === self::OK && ($said['transactionStatus'] ?? null) === 'Completed' && filled($said['refundTrxID'] ?? null)) {
            return new PaidBack(PaidBack::DONE, self::text($said['refundTrxID'], 100));
        }

        // Only a clear "no" with a number of its own is a no; anything else is asked about again.
        return filled($said['statusCode'] ?? $said['errorCode'] ?? null) && ($said['statusCode'] ?? null) !== self::OK
            ? new PaidBack(PaidBack::REFUSED, null, self::text($said['statusMessage'] ?? $said['errorMessage'] ?? null))
            : new PaidBack(PaidBack::WAITING);
    }

    /** The same address without an amount tells of the last refund of the payment, which may be another one of ours. */
    public function askPaidBack(OnlinePayment $payment, PaymentRefund $refund): PaidBack
    {
        $said = $this->call('refund status', '/tokenized/checkout/payment/refund', ['paymentID' => (string) $payment->gateway_ref, 'trxID' => (string) $payment->txn_id]);
        $ref = self::text($said['refundTrxID'] ?? null, 100);
        $mine = $ref !== null && self::paisa($said['amount'] ?? null) === $refund->amount_paisa
            && PaymentRefund::query()->where('online_payment_id', $payment->getKey())->whereKeyNot($refund->getKey())->where('reference', $ref)->doesntExist();

        return $mine && ($said['transactionStatus'] ?? null) === 'Completed' ? new PaidBack(PaidBack::DONE, $ref) : new PaidBack(PaidBack::WAITING);
    }

    private function outcome(OnlinePayment $payment, array $said, array $back): Outcome
    {
        $keep = self::only($said, ['statusCode', 'statusMessage', 'transactionStatus', 'trxID', 'amount', 'currency', 'merchantInvoiceNumber']);
        $mine = ! isset($said['merchantInvoiceNumber']) || (string) $said['merchantInvoiceNumber'] === $payment->number;

        if (($said['transactionStatus'] ?? null) === 'Completed' && filled($said['trxID'] ?? null)) {
            return new Outcome($mine && ($said['currency'] ?? 'BDT') === 'BDT' ? Outcome::PAID : Outcome::RISKY, self::text($said['trxID'], 100), self::paisa($said['amount'] ?? null), $keep);
        }

        return new Outcome(match ($back['status'] ?? null) {
            'cancel' => Outcome::CANCELLED,
            'failure', 'success' => Outcome::FAILED,
            default => Outcome::WAITING,
        }, said: $keep);
    }

    private function call(string $what, string $path, array $body): array
    {
        return $this->ask($what, fn () => $this->http()->withHeaders(['Authorization' => $this->token(), 'X-APP-Key' => $this->gateway->secret('app_key')])->post($this->base().$path, $body));
    }

    /** bKash's pass for an hour, kept a little shorter. */
    private function token(): string
    {
        $key = 'online_payments.bkash.'.hash('sha256', $this->base().$this->gateway->secret('app_key').$this->gateway->secret('username').$this->gateway->updated_at);
        $kept = Cache::get($key);

        if (is_string($kept)) {
            return decrypt($kept);
        }

        $said = $this->ask('token', fn () => $this->http()->withHeaders(['username' => $this->gateway->secret('username'), 'password' => $this->gateway->secret('password')])
            ->post($this->base().'/tokenized/checkout/token/grant', ['app_key' => $this->gateway->secret('app_key'), 'app_secret' => $this->gateway->secret('app_secret')]));

        if (blank($said['id_token'] ?? null)) {
            throw new OnlinePaymentException('gateway_refused', ['why' => (string) self::text($said['statusMessage'] ?? null)]);
        }

        Cache::put($key, encrypt((string) $said['id_token']), max(60, (int) ($said['expires_in'] ?? 3600) - 300));

        return (string) $said['id_token'];
    }
}
