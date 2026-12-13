<?php

namespace App\Modules\CoreReports\Support;

/**
 * M23.02 Settings of the stock, sales, expense and dues reports. Added by
 * hand. Each value is read as config('hisabdali.core_reports.<key>') first
 * and falls back to DEFAULTS, so the lead can copy DEFAULTS into
 * config/hisabdali.php ("core_reports" block). Period presets, export
 * limits and formats belong to the Reports module (ReportSettings).
 */
final class CoreReportsSettings
{
    public const DEFAULTS = [
        // FR-M23.02-14 / BR-M23.06-04 rule 5: rows per page on the screen (limit 25, max 100).
        'per_page' => 25,
        'per_page_max' => 100,
        // RPT-08 groupings and the default (FR-M23.02-03).
        'sales_group_by' => ['voucher', 'item', 'party', 'operation', 'day', 'month'],
        'sales_default_group' => 'voucher',
        // RPT-09 groupings, scopes and defaults (FR-M23.02-06, -07).
        'expense_group_by' => ['account', 'operation', 'asset', 'party', 'month', 'voucher'],
        'expense_default_group' => 'account',
        'expense_scopes' => ['running', 'all'],
        'expense_default_scope' => 'running',
        // RPT-10 views and groupings (FR-M23.02-08 to -10). "lot" waits for M09.03 lots.
        'stock_views' => ['balance', 'movement'],
        'stock_default_view' => 'balance',
        'stock_group_by' => ['item', 'store', 'category'],
        'stock_default_group' => 'item',
        // MSG-M23.02-13: more items than this moved in the period → choose one item.
        'movement_max_items' => 50,
        // SRS item types of the filters → the stock kinds of M09 / M12 (StockAccounts::kindOf, LedgerLines::kindOf).
        'item_types' => [
            'crop' => 'produce',
            'crop_variety' => 'produce',
            'input' => 'input',
            'goods' => 'goods',
            'service' => 'service',
        ],
        // RPT-04 dues tab: sort used when none is chosen comes from the Receivables settings.
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.core_reports.'.$key, data_get(self::DEFAULTS, $key, $default));
    }

    /** @return list<string> */
    public static function list(string $key): array
    {
        return array_values(array_map('strval', (array) self::get($key, [])));
    }

    /** One of the allowed values, or the default. */
    public static function pick(mixed $value, string $listKey, string $defaultKey): string
    {
        $allowed = self::list($listKey);

        return is_string($value) && in_array($value, $allowed, true) ? $value : (string) self::get($defaultKey, $allowed[0] ?? '');
    }

    public static function perPage(mixed $asked = null): int
    {
        $max = (int) self::get('per_page_max');
        $n = is_numeric($asked) ? (int) $asked : (int) self::get('per_page');

        return max(1, min($n, $max));
    }
}
