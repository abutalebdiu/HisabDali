<?php

namespace App\Modules\SellerOrders\Support;

/**
 * Settings of the seller's orders and delivery page (M15.06, M15.08) from
 * config('hisabdali.seller_orders.*'), with the defaults below when a key
 * is missing. The HisabDali delivery charges are the admin's own settings
 * (App\Modules\Settings\ShopRules). Added by hand (batch 12).
 */
final class SellerOrderSettings
{
    public const DEFAULTS = [
        'number_prefix' => 'SO',
        'number_pad' => 6,
        'per_page' => 20,
        // Lines in one order.
        'max_lines' => 50,
        // How an order may be paid; the online ways come with M18.
        'payment_methods' => ['cod'],
        // Heading of the delivery charge by chart template (ChartTemplates::templateFor): the shop's own one, else other income.
        'delivery_income_accounts' => ['shop' => '4030', 'other' => '4090'],
        // Shortest and longest reason for refusing or cancelling.
        'reason' => [3, 300],
        // The longest time a seller may need to get goods ready, hours (14 days).
        'ready_hours_max' => 336,
        // Orders one run of the time-limit job looks at.
        'deadline_batch' => 500,
        // The public status page: tries a minute from one address.
        'status_per_minute' => 10,
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.seller_orders.'.$key, data_get(self::DEFAULTS, $key, $default));
    }

    /** @return array{0: int, 1: int} */
    public static function reason(): array
    {
        $value = array_values((array) self::get('reason'));

        return [(int) ($value[0] ?? 3), min(300, (int) ($value[1] ?? 300))];
    }
}
