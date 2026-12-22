<?php

namespace App\Modules\OnlinePayments\Gateways;

use App\Modules\Ledger\Support\Money;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use App\Modules\OnlinePayments\Support\OnlinePaymentSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** M18.03 What the drivers of real companies share: the address, the waiting time and what happens when nobody answers. Added by hand (batch 15). */
trait CallsGateway
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    private function base(): string
    {
        return rtrim((string) OnlinePaymentSettings::get('urls.'.$this->gateway->key.'.'.($this->gateway->sandbox ? 'sandbox' : 'live')), '/');
    }

    private function http(): PendingRequest
    {
        return Http::timeout((int) OnlinePaymentSettings::get('timeout'))->connectTimeout(10)->withoutRedirecting()->acceptJson();
    }

    /** @param callable(): Response $call @return array<string, mixed> @throws OnlinePaymentException */
    private function ask(string $what, callable $call): array
    {
        try {
            $answer = $call();
        } catch (ConnectionException $e) {
            Log::warning('online_payments.gateway no answer', ['gateway' => $this->gateway->key, 'call' => $what]);

            throw new OnlinePaymentException('gateway_down');
        }

        $data = $answer->json();

        if (! is_array($data) || $answer->serverError()) {
            Log::warning('online_payments.gateway odd answer', ['gateway' => $this->gateway->key, 'call' => $what, 'status' => $answer->status()]);

            throw new OnlinePaymentException('gateway_down');
        }

        return $data;
    }

    /** "1250.00" as whole paisa; null when it is no amount. */
    private static function paisa(mixed $amount): ?int
    {
        $amount = is_string($amount) || is_int($amount) || is_float($amount) ? trim((string) $amount) : '';

        return preg_match('/^\d{1,13}(\.\d{1,2}0*)?$/', $amount) ? Money::toPaisa((string) preg_replace('/(\.\d{2})0+$/', '$1', $amount)) : null;
    }

    private static function text(mixed $value, int $max = 150): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? mb_substr(trim((string) $value), 0, $max) : null;
    }

    /** @param list<string> $keys @return array<string, string> only these, short */
    private static function only(array $data, array $keys): array
    {
        return array_filter(array_map(fn ($v) => self::text($v), array_intersect_key($data, array_flip($keys))), fn ($v) => $v !== null);
    }
}
