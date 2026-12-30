<?php

namespace App\Modules\OnlinePayments\Support;

use App\Modules\OnlinePayments\Gateways\BkashGateway;
use App\Modules\OnlinePayments\Gateways\CardGateway;
use App\Modules\OnlinePayments\Gateways\Gateway;
use App\Modules\OnlinePayments\Gateways\NagadGateway;
use App\Modules\OnlinePayments\Gateways\PaysBack;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\PaymentSecurity\Support\PaymentSecurity;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M18.03 The ways to pay online: which there are, which the admin has
 * switched on, and what is missing before one may be. One can only be on
 * with every key filled in and an agreement written down in which the
 * licensed provider keeps the money until the buyer has the goods (M18.04;
 * HisabDali may hold none, Plan G1). Added by hand (batch 15).
 */
final class Gateways
{
    public const COD = 'cod';

    public const TEST = 'test';

    /** @var array<string, class-string<Gateway>> */
    public const DRIVERS = ['bkash' => BkashGateway::class, 'nagad' => NagadGateway::class, 'card' => CardGateway::class, self::TEST => TestGateway::class];

    /** Those the admin sees. @return list<string> */
    public static function keys(): array
    {
        return array_values(array_filter(array_keys(self::DRIVERS), fn (string $k) => $k !== self::TEST || self::mayTest()));
    }

    public static function row(string $key): PaymentGateway
    {
        return PaymentGateway::query()->where('key', $key)->first() ?? (new PaymentGateway)->forceFill(['key' => $key]);
    }

    public static function driver(string $key): Gateway
    {
        $class = self::DRIVERS[$key] ?? throw new OnlinePaymentException('gateway_off');

        return $class === TestGateway::class ? new TestGateway : new $class(self::row($key));
    }

    /** Does this company's server take refunds from us at all? Nagad gives no public way, so there every refund is made by hand on its own page (M18.06). Added by hand (batch 50). */
    public static function paysBack(string $key): bool
    {
        return is_a(self::DRIVERS[$key] ?? '', PaysBack::class, true);
    }

    /** The provider keeps the money and sends it to the sellers, or HisabDali does with a written legal answer (M18.08). */
    public const PROVIDER = 'provider';

    public const PLATFORM = 'platform';

    /**
     * What stands between this one and being switched on (lang online_payment.missing.*).
     *
     * @param  string  $for  order: money of buyers for sellers; fee: HisabDali's own income (M32.05), which nobody has to keep
     * @return list<string>
     */
    public static function missing(PaymentGateway $gateway, string $for = 'order'): array
    {
        if ($gateway->key === self::TEST) {
            return self::mayTest() ? [] : ['test'];
        }

        $out = [];

        foreach (array_keys((self::DRIVERS[$gateway->key])::fields()) as $field) {
            if ($gateway->secret($field) === '') {
                $out[] = 'keys';
                break;
            }
        }

        if (blank($gateway->agreement_no) || $gateway->agreement_on === null) {
            $out[] = 'agreement';
        }

        if ($for === 'order') {
            if ($gateway->settle_mode === self::PLATFORM && (blank($gateway->legal_no) || $gateway->legal_on === null)) {
                $out[] = 'legal';
            } elseif ($gateway->settle_mode !== self::PLATFORM && ! $gateway->holds_money) {
                $out[] = 'holds';
            }
        }

        if (app()->isProduction()) {
            if ($gateway->sandbox) {
                $out[] = 'sandbox';
            } elseif (! PaymentSecurity::liveAllowed((string) $gateway->key)) {
                // M26.09 (batch 16): no real money before the security test.
                $out[] = 'security';
            }
        }

        return $out;
    }

    public static function usable(string $key): bool
    {
        if (! isset(self::DRIVERS[$key])) {
            return false;
        }

        $row = self::row($key);

        return $row->enabled && self::missing($row) === [];
    }

    /** Online ways for an order of this sum, in our order. @param int|null $paisa null = whatever it costs @return list<string> */
    public static function forOrder(?int $paisa = null): array
    {
        try {
            $rows = PaymentGateway::query()->where('enabled', true)->get()->keyBy('key');
        } catch (Throwable) {
            // No table yet.
            return [];
        }

        return array_values(array_filter(array_keys(self::DRIVERS), fn (string $k) => $rows->has($k) && self::missing($rows[$k]) === []
            && ($paisa === null || ($paisa >= $rows[$k]->min_paisa && ($rows[$k]->max_paisa === 0 || $paisa <= $rows[$k]->max_paisa)))));
    }

    /** Ways to pay HisabDali itself (M32.05). @param int|null $paisa null = whatever it costs @return list<string> */
    public static function forFees(?int $paisa = null): array
    {
        try {
            $rows = PaymentGateway::query()->where('fees_enabled', true)->get()->keyBy('key');
        } catch (Throwable) {
            return [];
        }

        // The limits of the row are those of the company, for any payment.
        return array_values(array_filter(array_keys(self::DRIVERS), fn (string $k) => $rows->has($k) && self::missing($rows[$k], 'fee') === []
            && ($paisa === null || ($paisa >= $rows[$k]->min_paisa && ($rows[$k]->max_paisa === 0 || $paisa <= $rows[$k]->max_paisa)))));
    }

    /**
     * The admin's form. A key left empty stays as it was.
     *
     * @param  array<string, mixed>  $data  columns of payment_gateways without credentials
     * @param  array<string, ?string>  $keys
     *
     * @throws OnlinePaymentException not_ready
     */
    public static function save(string $key, array $data, array $keys, string $reason, ?string $adminId): PaymentGateway
    {
        return DB::transaction(function () use ($key, $data, $keys, $reason, $adminId) {
            $row = PaymentGateway::query()->where('key', $key)->lockForUpdate()->first() ?? (new PaymentGateway)->forceFill(['key' => $key]);
            $typed = array_filter($keys, filled(...));
            // What the company's server cannot do is never on, whatever a form says (batch 50).
            $row->forceFill((self::paysBack($key) ? [] : ['refunds_by_api' => false, 'refunds_auto' => false]) + $data + ['updated_by' => $adminId]);

            if ($typed !== []) {
                $row->credentials = array_replace((array) $row->credentials, $typed);
            }

            foreach (['enabled' => 'order', 'fees_enabled' => 'fee'] as $switch => $for) {
                if ($row->{$switch} && ($missing = self::missing($row, $for)) !== []) {
                    throw new OnlinePaymentException('not_ready', ['missing' => implode(' ', array_map(fn ($m) => __('online_payment.missing.'.$m), $missing))], $switch);
                }
            }

            $row->save();
            $changes = array_diff_key(Audit::diff($row), ['credentials' => 1, 'updated_by' => 1]);
            Audit::record('platform.payment_gateway.updated', $row, summary: __('online_payment.audit.gateway', ['name' => __('site.checkout.payments.'.$key.'.title', [], 'bn')], 'bn'),
                // Which keys were typed again, never what they are.
                changes: $changes, meta: array_filter(['reason' => $reason, 'keys_changed' => array_keys($typed)]), business: false);

            return $row;
        });
    }

    private static function mayTest(): bool
    {
        return (bool) OnlinePaymentSettings::get('test_gateway') && ! app()->isProduction();
    }
}
