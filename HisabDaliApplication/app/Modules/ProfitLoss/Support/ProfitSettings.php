<?php

namespace App\Modules\ProfitLoss\Support;

/**
 * M13.06 / M33.02 Settings of the profit and loss report. Added by hand.
 * Values come from config('hisabdali.profit_loss.*') when set there (block
 * reported to the integrator), else from DEFAULTS.
 */
final class ProfitSettings
{
    public const DEFAULTS = [
        // FR-M13.06-09 presets; "life" is added for one crop cycle and "all" for one asset.
        'presets' => ['today', 'this_week', 'this_month', 'this_season', 'this_fy', 'custom'],
        'default_preset' => 'this_fy',
        'combined_presets' => ['this_month', 'this_season', 'this_fy', 'custom'],
        // report.profit_max_years (MSG-M13.06-12).
        'max_years' => 5,
        // Splits (FR-M13.06-04); "branch" stays hidden in R1 (FR-M13.06-15).
        'group_by' => ['none', 'operation', 'plot', 'machine', 'store'],
        // Asset key of a line (BR-M33.02-01): asset types per key.
        'asset_groups' => [
            'plot' => ['land', 'pond'],
            'machine' => ['machine', 'vehicle', 'equipment'],
            'store' => ['building'],
        ],
        // Operation type that counts as a crop cycle (loans and দাদন never do).
        'cycle_type' => 'crop_cycle',
        // FR-M13.06-05 sections by account code.
        'sections' => [
            'cogs' => ['5010'],
            'moved_to_stock' => ['5900', '5901'],
            'share_loss_count' => ['5175', '5230', '5240', '5910'],
        ],
        // Largest running costs on the simple view.
        'top_costs' => 5,
        // report.export_max_rows.
        'export_max_rows' => 5000,
        // Rows per page of a split.
        'split_rows' => 200,
        // Inter-business account (BR-M13.06-07).
        'inter_business_account' => '3040',
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.profit_loss.'.$key, data_get(self::DEFAULTS, $key, $default));
    }

    /** @return list<string> */
    public static function assetTypes(string $group): array
    {
        return array_values((array) self::get('asset_groups.'.$group, []));
    }

    /** Which key an asset type gives a line: plot, machine, store or null. */
    public static function groupOf(string $assetType): ?string
    {
        foreach (['plot', 'machine', 'store'] as $group) {
            if (in_array($assetType, self::assetTypes($group), true)) {
                return $group;
            }
        }

        return null;
    }
}
