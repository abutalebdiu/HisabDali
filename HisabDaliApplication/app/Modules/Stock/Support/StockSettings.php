<?php

namespace App\Modules\Stock\Support;

use App\Models\Business;
use App\Modules\ModuleRegistry\Support\ModuleSettings;

/**
 * Stock settings from config('hisabdali.stock.*'), with the batch-3
 * defaults below used until that block is added to config/hisabdali.php
 * (see the batch report, CONFIG). Code reads stock settings only through here.
 */
final class StockSettings
{
    public const DEFAULTS = [
        // Name and kind of the store every business gets (FR-M09.01-01).
        'default_store' => ['name' => 'বাড়ি', 'kind' => 'home'],
        // Name of the field store made by "মাঠে রেখেছি" (FR-M08.03-03).
        'field_store_name' => 'মাঠ',
        'store_name' => [2, 80],
        // Reason of a manual movement (FR-M09.02-09, MSG-M09.02-02) and of a reversal (FR-M09.02-10).
        'reason' => [5, 200],
        'reverse_reason' => [10, 250],
        // Lines on one opening stock entry (ledger.max_lines_per_entry).
        'max_opening_lines' => 50,
        // Number prefixes (§3.0.10) and the device code of the web panel.
        'prefixes' => ['opening' => 'OS', 'adjustment' => 'SA', 'harvest' => 'HV'],
        'web_device_code' => 'SRV0',
        // Business setting fallbacks (businesses.settings wins).
        'allow_negative_stock' => false,
        'crop_display_unit' => 'maund',
        // Stock account per chart template and item kind (BR-M13.07-03). Kinds:
        // produce (crop items, M08), input (item_type input), goods (item_type goods).
        'stock_accounts' => [
            'farm' => ['produce' => '1210', 'input' => '1200', 'goods' => '1220'],
            'shop' => ['produce' => '1220', 'input' => '1220', 'goods' => '1200'],
            'service' => ['produce' => '1200', 'input' => '1200', 'goods' => '1200'],
            'general' => ['produce' => '1200', 'input' => '1200', 'goods' => '1200'],
        ],
        // Other accounts (BR-M13.07-05).
        'accounts' => [
            'opening_equity' => '3030',
            'damage' => '5230',
            'count_difference' => '5910',
            'crop_cost_moved' => '5900',
        ],
        // Production-cost accounts of a crop cycle: expense/expense except these (BR-M13.07-06).
        'not_production_cost' => ['5175', '5230', '5240', '5910', '5920'],
        // Also count activities.cost_paisa that were never posted to the ledger (stand-in; off = SRS).
        'count_unposted_activity_costs' => false,
        // Harvest warning when the cycle's harvested total passes this % of planned (FR-M08.01-15).
        'over_plan_warning_pct' => 150,
        // Harvest photos and lines (M08.01).
        'harvest_reason' => [10, 250],
        // Rows of history on the item stock card (FR-M09.02-11).
        'card_per_page' => 50,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.stock.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** May this business's stock go below zero (business setting allow_negative_stock)? */
    public static function allowsNegative(Business $business): bool
    {
        // Batch 49 (M31.03): the owner's choice at /panel/modules, then what a business carried before.
        $own = ModuleSettings::chosen($business, 'M09', 'allow_negative_stock') ?? ($business->settings ?? [])['allow_negative_stock'] ?? null;

        return (bool) ($own ?? config('hisabdali.business.settings.allow_negative_stock') ?? self::get('allow_negative_stock'));
    }

    /** Unit key produce is shown in (business setting crop_display_unit, default মণ, BR-M09.01-04). */
    public static function cropDisplayUnit(Business $business): string
    {
        $own = ($business->settings ?? [])['crop_display_unit'] ?? null;

        return (string) ($own ?? config('hisabdali.business.settings.crop_display_unit') ?? self::get('crop_display_unit'));
    }
}
