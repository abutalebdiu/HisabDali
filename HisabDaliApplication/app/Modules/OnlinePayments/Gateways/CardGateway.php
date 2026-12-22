<?php

namespace App\Modules\OnlinePayments\Gateways;

use App\Modules\Ledger\Support\Money;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Purposes\Purposes;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use App\Modules\OnlinePayments\Support\OnlinePaymentSettings;

/**
 * M18.03 Cards, through SSLCommerz's hosted page (API v4): the buyer types
 * the card there, never here. The answer counts only after the order
 * validation API said the same. Another company for cards needs a driver of
 * its own. To be tried with the real store account before it is switched on.
 * Added by hand (batch 15).
 */
final class CardGateway implements Gateway, PaysBack
{
    use CallsGateway;

    public static function fields(): array
    {
        return ['store_id' => false, 'store_password' => false];
    }

    public function start(OnlinePayment $payment, string $backUrl, string $notifyUrl): array
    {
        $about = $payment->about();
        $said = $this->ask('session', fn () => $this->http()->asForm()->post($this->base().'/gwprocess/v4/api.php', [
            ...$this->keys(),
            'total_amount' => Money::toTaka($payment->amount_paisa),
            'currency' => 'BDT',
            'tran_id' => $payment->number,
            'success_url' => $backUrl,
            'fail_url' => $backUrl,
            'cancel_url' => $backUrl.'?left=1',
            'ipn_url' => $notifyUrl,
            // The company asks for a buyer; it gets the order number and our own address, not the buyer's.
            'cus_name' => $about,
            'cus_email' => (string) OnlinePaymentSettings::get('card_email'),
            'cus_add1' => 'HisabDali',
            'cus_city' => 'Dhaka',
            'cus_postcode' => '1000',
            'cus_country' => 'Bangladesh',
            'cus_phone' => Purposes::of($payment)->mobile($payment),
            'shipping_method' => 'NO',
            'product_name' => $about,
            'product_category' => $payment->purpose,
            'product_profile' => 'general',
        ]));

        if (mb_strtoupper((string) ($said['status'] ?? '')) !== 'SUCCESS' || ! str_starts_with((string) ($said['GatewayPageURL'] ?? ''), 'https://')) {
            throw new OnlinePaymentException('gateway_refused', ['why' => (string) self::text($said['failedreason'] ?? null)]);
        }

        return ['url' => (string) $said['GatewayPageURL'], 'ref' => self::text($said['sessionkey'] ?? null)];
    }

    public function check(OnlinePayment $payment, array $back = []): Outcome
    {
        // With the validation number the exact payment, else every try under our number.
        if (filled($back['val_id'] ?? null)) {
            $said = $this->ask('validate', fn () => $this->http()->get($this->base().'/validator/api/validationserverAPI.php', $this->keys() + ['val_id' => $back['val_id'], 'format' => 'json']));

            if ($found = $this->paid($payment, $said)) {
                return $found;
            }
        }

        $said = $this->ask('look', fn () => $this->http()->get($this->base().'/validator/api/merchantTransIDvalidationAPI.php', $this->keys() + ['tran_id' => $payment->number, 'format' => 'json']));

        foreach ((array) ($said['element'] ?? []) as $try) {
            if (is_array($try) && ($found = $this->paid($payment, $try))) {
                return $found;
            }
        }

        return new Outcome(match (true) {
            ($back['left'] ?? null) === '1', ($back['status'] ?? null) === 'CANCELLED' => Outcome::CANCELLED,
            in_array($back['status'] ?? null, ['FAILED', 'EXPIRED', 'UNATTEMPTED'], true) => Outcome::FAILED,
            default => Outcome::WAITING,
        }, said: self::only($said, ['APIConnect', 'no_of_trans_found']));
    }

    /** M18.06 The company starts it at once; the bank needs some days, so it is asked about later. */
    public function payBack(OnlinePayment $payment, PaymentRefund $refund): PaidBack
    {
        $said = $this->ask('refund', fn () => $this->http()->get($this->base().'/validator/api/merchantTransIDvalidationAPI.php', $this->keys() + [
            'bank_tran_id' => (string) $payment->txn_id, 'refund_trans_id' => (string) $refund->getKey(), 'refund_amount' => Money::toTaka($refund->amount_paisa), 'refund_remarks' => $refund->reason, 'format' => 'json',
        ]));

        return $this->back($said);
    }

    public function askPaidBack(OnlinePayment $payment, PaymentRefund $refund): PaidBack
    {
        // Without the company's number there is nothing to ask with: an admin looks at the company's page.
        return $refund->gateway_ref === null ? new PaidBack(PaidBack::WAITING)
            : $this->back($this->ask('refund status', fn () => $this->http()->get($this->base().'/validator/api/merchantTransIDvalidationAPI.php', $this->keys() + ['refund_ref_id' => $refund->gateway_ref, 'format' => 'json'])));
    }

    private function back(array $said): PaidBack
    {
        $ref = self::text($said['refund_ref_id'] ?? null, 100);

        return match (true) {
            ($said['APIConnect'] ?? null) !== 'DONE' => new PaidBack(filled($said['APIConnect'] ?? null) ? PaidBack::REFUSED : PaidBack::WAITING, $ref, self::text($said['errorReason'] ?? $said['APIConnect'] ?? null)),
            ($said['status'] ?? null) === 'refunded' => new PaidBack(PaidBack::DONE, $ref),
            in_array($said['status'] ?? null, ['failed', 'cancelled'], true) => new PaidBack(PaidBack::REFUSED, $ref, self::text($said['errorReason'] ?? $said['status'])),
            default => new PaidBack(PaidBack::WAITING, $ref),
        };
    }

    private function paid(OnlinePayment $payment, array $said): ?Outcome
    {
        if (! in_array($said['status'] ?? null, ['VALID', 'VALIDATED'], true) || (string) ($said['tran_id'] ?? '') !== $payment->number || blank($said['bank_tran_id'] ?? null)) {
            return null;
        }

        $safe = (string) ($said['risk_level'] ?? '0') === '0' && ($said['currency_type'] ?? $said['currency'] ?? 'BDT') === 'BDT';

        return new Outcome($safe ? Outcome::PAID : Outcome::RISKY, self::text($said['bank_tran_id'], 100), self::paisa($said['amount'] ?? null),
            self::only($said, ['status', 'tran_id', 'val_id', 'amount', 'store_amount', 'currency_type', 'bank_tran_id', 'card_type', 'card_brand', 'card_issuer', 'risk_level', 'risk_title']));
    }

    /** @return array<string, string> */
    private function keys(): array
    {
        return ['store_id' => $this->gateway->secret('store_id'), 'store_passwd' => $this->gateway->secret('store_password')];
    }
}
