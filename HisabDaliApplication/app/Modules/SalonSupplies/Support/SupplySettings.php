<?php

namespace App\Modules\SalonSupplies\Support;

use App\Models\Business;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Support\Access\Access;

/** M42.05 What a salon sets for its cosmetics (key "supplies" of SalonSettings) and the fixed limits. Added by hand (batch 26). */
final class SupplySettings
{
    /** by itself when a bill is written, ask first, not at all */
    public const MODES = ['ask', 'auto', 'off'];

    /** The cost of what is used on customers. */
    public const ACCOUNT = '5989';

    private const FIXED = [
        // Items a service can use up, and rows of the form at the start.
        'recipe_max' => 12,
        'recipe_rows' => 4,
        // Rows of a use written by hand.
        'hand_rows' => 3,
        'qty_max' => 100000,
        'items_max' => 300,
        'per_page' => 25,
        'export_max' => 5000,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.salon_supplies.'.$key) ?? self::FIXED[$key] ?? null;
    }

    public static function mode(Business $business): string
    {
        $mode = (string) (SalonSettings::of($business)['supplies'] ?? 'ask');

        return in_array($mode, self::MODES, true) && ModuleSwitch::on($business, 'M09') ? $mode : 'off';
    }

    /** What things cost is for those who may read the books. */
    public static function seesMoney(): bool
    {
        return Access::allows('core.ledger.ledger.view');
    }
}
