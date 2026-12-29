<?php

namespace App\Modules\Sales\Support;

use App\Models\Business;

/**
 * Limits and defaults of M12 Sales. Each value is read as
 * config('hisabdali.sales.<key>') first and falls back to DEFAULTS, so the
 * lead can copy DEFAULTS into config/hisabdali.php ("sales" block) and the
 * admin can change them there. Business settings (businesses.settings)
 * win where a key is the owner's own choice: discount_limits, memo_phone,
 * memo_footer, memo_show_total_due.
 */
final class SalesSettings
{
    public const DEFAULTS = [
        // FR-M12.01-18: item lines on one sale.
        'max_item_lines' => 100,
        // Money lines on one sale, collection or return ("আরেকভাবে পেলাম").
        'max_payment_lines' => 5,
        // Selling costs on one sale (FR-M12.01-11).
        'max_charge_lines' => 5,
        // Empty item rows the sale form starts with.
        'form_item_rows' => 3,
        // Reason to reverse (10–250) and the return's own reason (5–200).
        'reverse_reason' => [10, 250],
        'return_reason' => [5, 200],
        // "প্রতি মণে কেজি" on a মণ line [ASSUMPTION — OI-114].
        'kg_per_maund' => [40, 45],
        'maund_unit_key' => 'maund',
        // M12.05 Owner's rule: most discount each role may give, in % of the
        // bill (line discounts and the bill discount together). The owner
        // has no limit. Roles not listed (custom roles) get "other".
        // The owner changes these on /panel/sales/settings (businesses.settings.discount_limits).
        'discount_limits' => ['manager' => 20, 'data_entry' => 5, 'viewer' => 0], // OI-177 starting values
        'discount_limit_other_roles' => 0,
        // Ledger accounts by code (BR-M12.01-01, BR-M12.02-01, BR-M12.03-01).
        'accounts' => [
            'receivable' => '1100',
            'sales_returns' => '4900',
            'cogs' => '5010',
            'cash' => '1010',
            'charge' => '5200',
        ],
        // Income account of a line by chart template and item kind
        // (BR-M12.01-04): on the farm chart produce goes to 4010 ফসল বিক্রি and
        // everything else to 4020 অন্যান্য বিক্রি; the shop chart calls 4010
        // "পণ্য বিক্রি" and 4020 "সেবা ও মেরামত আয়"; the service chart the other
        // way round. Kinds: produce, input, goods, service.
        'income_accounts' => [
            'farm' => ['produce' => '4010', 'input' => '4020', 'goods' => '4020', 'service' => '4020'],
            'shop' => ['produce' => '4010', 'input' => '4010', 'goods' => '4010', 'service' => '4020'],
            'service' => ['produce' => '4020', 'input' => '4020', 'goods' => '4020', 'service' => '4010'],
            'general' => ['produce' => '4010', 'input' => '4010', 'goods' => '4010', 'service' => '4010'],
        ],
        // Batch 45 (M78.02): types of business whose services have an income account of their own (SystemAccounts).
        'income_accounts_by_type' => ['vet' => ['service' => '4990']],
        // Stand-in for lots (M09.03 not built): a produce line takes the crop
        // cycle (and its plot) of the newest harvest of that item into that
        // store, so crop profit still gets the sale (FR-M12.01-08).
        'cycle_from_last_harvest' => true,
        // M12.04 memo.
        'memo' => [
            'footer' => 'কেনার জন্য ধন্যবাদ',
            'show_total_due' => true,
            // Days a shared memo link works (signed URL).
            'link_days' => 7,
            'max_lines_per_page' => 25,
            // Memos per user per minute (FR-M12.04-11).
            'web_rate_per_minute' => 30,
            'footer_max' => 120,
        ],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.sales.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** Ledger account code of a named sales account. */
    public static function account(string $key): string
    {
        return (string) self::get('accounts.'.$key);
    }

    /** Income account code for an item of this kind in this business's chart (BR-M12.01-04). */
    public static function incomeAccount(Business $business, string $kind): string
    {
        // Batch 45: made here when it is first needed, or the posting would not find it.
        if (($own = ((array) self::get('income_accounts_by_type'))[$business->type][$kind] ?? null) !== null) {
            return (string) \App\Modules\Ledger\Support\SystemAccounts::ensure($business, (string) $own)->code;
        }

        $template = \App\Modules\Ledger\Support\ChartTemplates::templateFor($business->type);
        $map = (array) self::get('income_accounts');

        return (string) ($map[$template][$kind] ?? $map['general'][$kind] ?? '4010');
    }

    /**
     * Discount limit per role key, in percent: the owner's own list on the
     * business, else the defaults.
     *
     * @return array<string, float>
     */
    public static function discountLimits(Business $business): array
    {
        $own = ($business->settings ?? [])['discount_limits'] ?? null;
        $limits = is_array($own) ? $own : (array) self::get('discount_limits');

        return array_map(fn ($v) => (float) $v, $limits);
    }

    /** One memo setting: the business's own value, else the default. */
    public static function memo(Business $business, string $key): mixed
    {
        $own = ($business->settings ?? [])['memo_'.$key] ?? null;

        return $own ?? self::get('memo.'.$key);
    }
}
