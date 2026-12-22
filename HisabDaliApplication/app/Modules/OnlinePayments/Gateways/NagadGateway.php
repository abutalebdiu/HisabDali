<?php

namespace App\Modules\OnlinePayments\Gateways;

use App\Modules\Ledger\Support\Money;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * M18.03 Nagad online payment: initialize, complete, the buyer pays at Nagad,
 * then verify by Nagad's reference. What is sent is encrypted with Nagad's
 * public key and signed with the merchant's own. Nagad gives its manual only
 * to merchants; this follows the integrations that are public, so compare it
 * with the manual and try it before it is switched on. Added by hand
 * (batch 15).
 */
final class NagadGateway implements Gateway
{
    use CallsGateway;

    public static function fields(): array
    {
        return ['merchant_id' => false, 'merchant_number' => false, 'public_key' => true, 'private_key' => true];
    }

    public function start(OnlinePayment $payment, string $backUrl, string $notifyUrl): array
    {
        $merchant = $this->gateway->secret('merchant_id');
        // Letters and digits only.
        $order = self::orderId($payment);
        $time = Carbon::now('Asia/Dhaka')->format('YmdHis');

        $first = $this->post($payment, "/check-out/initialize/{$merchant}/{$order}", [
            'accountNumber' => $this->gateway->secret('merchant_number'),
            'dateTime' => $time,
        ] + $this->seal(['merchantId' => $merchant, 'datetime' => $time, 'orderId' => $order, 'challenge' => Str::random(40)]));
        $open = $this->open($first);

        if (blank($open['paymentReferenceId'] ?? null) || blank($open['challenge'] ?? null)) {
            throw new OnlinePaymentException('gateway_refused', ['why' => (string) self::text($first['message'] ?? null)]);
        }

        $ref = (string) $open['paymentReferenceId'];
        $done = $this->post($payment, '/check-out/complete/'.rawurlencode($ref), $this->seal([
            'merchantId' => $merchant, 'orderId' => $order, 'currencyCode' => '050', 'amount' => Money::toTaka($payment->amount_paisa), 'challenge' => (string) $open['challenge'],
        ]) + ['merchantCallbackURL' => $backUrl]);

        if (($done['status'] ?? null) !== 'Success' || ! str_starts_with((string) ($done['callBackUrl'] ?? ''), $this->gateway->sandbox ? 'http' : 'https://')) {
            throw new OnlinePaymentException('gateway_refused', ['why' => (string) self::text($done['message'] ?? null)]);
        }

        return ['url' => (string) $done['callBackUrl'], 'ref' => $ref];
    }

    public function check(OnlinePayment $payment, array $back = []): Outcome
    {
        if ($payment->gateway_ref === null) {
            return new Outcome(Outcome::WAITING);
        }

        $said = $this->ask('verify', fn () => $this->http()->withHeaders($this->headers($payment))->get($this->base().'/verify/payment/'.rawurlencode($payment->gateway_ref)));
        $keep = self::only($said, ['status', 'statusCode', 'orderId', 'amount', 'issuerPaymentRefNo', 'issuerPaymentDateTime', 'message']);

        if (($said['status'] ?? null) === 'Success' && filled($said['issuerPaymentRefNo'] ?? null)) {
            return new Outcome((string) ($said['orderId'] ?? '') === self::orderId($payment) ? Outcome::PAID : Outcome::RISKY, self::text($said['issuerPaymentRefNo'], 100), self::paisa($said['amount'] ?? null), $keep);
        }

        return new Outcome(match ($back['status'] ?? null) {
            'Aborted', 'Cancelled' => Outcome::CANCELLED,
            'Failed', 'Success', 'InvalidRequest', 'Fraud' => Outcome::FAILED,
            default => Outcome::WAITING,
        }, said: $keep);
    }

    public static function orderId(OnlinePayment $payment): string
    {
        return (string) preg_replace('/[^A-Za-z0-9]/', '', $payment->number);
    }

    private function post(OnlinePayment $payment, string $path, array $body): array
    {
        return $this->ask('checkout', fn () => $this->http()->withHeaders($this->headers($payment))->post($this->base().$path, $body));
    }

    /** @return array<string, string> */
    private function headers(OnlinePayment $payment): array
    {
        return ['X-KM-Api-Version' => 'v-0.2.0', 'X-KM-IP-V4' => (string) (request()->ip() ?? '127.0.0.1'), 'X-KM-Client-Type' => 'PC_WEB'];
    }

    /** @param array<string, string> $data @return array{sensitiveData: string, signature: string} */
    private function seal(array $data): array
    {
        $plain = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $public = openssl_pkey_get_public(self::pem($this->gateway->secret('public_key'), 'PUBLIC KEY'));
        $private = openssl_pkey_get_private(self::pem($this->gateway->secret('private_key'), 'PRIVATE KEY'));

        if ($public === false || $private === false || ! openssl_public_encrypt($plain, $sealed, $public, OPENSSL_PKCS1_PADDING) || ! openssl_sign($plain, $signature, $private, OPENSSL_ALGO_SHA256)) {
            throw new OnlinePaymentException('gateway_keys');
        }

        return ['sensitiveData' => base64_encode($sealed), 'signature' => base64_encode($signature)];
    }

    /** Nagad's answer, believed only with Nagad's own signature. @return array<string, mixed> */
    private function open(array $said): array
    {
        $private = openssl_pkey_get_private(self::pem($this->gateway->secret('private_key'), 'PRIVATE KEY'));
        $public = openssl_pkey_get_public(self::pem($this->gateway->secret('public_key'), 'PUBLIC KEY'));
        $sealed = base64_decode((string) ($said['sensitiveData'] ?? ''), true);
        $signature = base64_decode((string) ($said['signature'] ?? ''), true);

        if ($private === false || $public === false || ! $sealed || ! $signature || ! openssl_private_decrypt($sealed, $plain, $private, OPENSSL_PKCS1_PADDING)
            || openssl_verify($plain, $signature, $public, OPENSSL_ALGO_SHA256) !== 1) {
            return [];
        }

        return (array) json_decode($plain, true);
    }

    /** Nagad gives its keys as one line without a head. */
    private static function pem(string $key, string $kind): string
    {
        return str_contains($key, 'BEGIN') ? $key : "-----BEGIN {$kind}-----\n".chunk_split((string) preg_replace('/\s+/', '', $key), 64, "\n")."-----END {$kind}-----";
    }
}
