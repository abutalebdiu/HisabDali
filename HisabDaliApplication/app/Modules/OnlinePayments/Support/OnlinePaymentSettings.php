<?php

namespace App\Modules\OnlinePayments\Support;

/** Settings of online payment that only the developer changes, from config('hisabdali.online_payments.*'). The admin's are the gateways' own rows and ShopRules. Added by hand (batch 15). */
final class OnlinePaymentSettings
{
    public const DEFAULTS = [
        'number_prefix' => 'HP',
        'number_pad' => 4,
        'per_page' => 25,
        // The pretend gateway, for trying the way without an agreement; never in production.
        'test_gateway' => false,
        // Seconds we wait for a gateway's answer.
        'timeout' => 30,
        // The job asks about a payment nobody came back from after so many minutes, for so many hours, and so many a run.
        'check_after' => 3,
        'check_hours' => 24,
        'batch' => 200,
        // A refund asked for at the gateway is asked about again after so many minutes (M18.06).
        'refund_check_after' => 30,
        // New tries to pay a minute from one address.
        'tries_per_minute' => 10,
        // The address card companies want for the buyer; ours, not theirs.
        'card_email' => 'orders@example.com',
        'urls' => [
            'bkash' => ['sandbox' => 'https://tokenized.sandbox.bka.sh/v1.2.0-beta', 'live' => 'https://tokenized.pay.bka.sh/v1.2.0-beta'],
            'nagad' => ['sandbox' => 'http://sandbox.mynagad.com:10080/remote-payment-gateway-1.0/api/dfs', 'live' => 'https://api.mynagad.com/api/dfs'],
            'card' => ['sandbox' => 'https://sandbox.sslcommerz.com', 'live' => 'https://securepay.sslcommerz.com'],
        ],
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.online_payments.'.$key) ?? data_get(self::DEFAULTS, $key, $default);
    }
}
