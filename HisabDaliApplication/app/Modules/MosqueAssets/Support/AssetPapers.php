<?php

namespace App\Modules\MosqueAssets\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\MosqueAssets\Models\MosqueAsset;
use App\Modules\Reports\Support\ModuleSwitch;

/**
 * M48.07 Who may see the papers (M34) of the land and buildings of a mosque:
 * only who may see its assets, whatever else he may see. Asked by
 * Documents\Support\DocumentOwners and DocumentVisibility. Elsewhere, and
 * for things, the rules of M34 stay as they are. Added by hand (batch 30).
 */
final class AssetPapers
{
    public const KEY = 'community.mosque.asset.view';

    /** @var array<string, Business> */
    private static array $found = [];

    /** Does this business keep its land with M48? */
    public static function on(string $businessId): bool
    {
        $business = self::$found[$businessId] ??= Business::query()->find($businessId) ?? new Business;

        return $business->exists && ModuleSwitch::on($business, 'M48');
    }

    public static function covers(Asset $asset): bool
    {
        return MosqueAsset::isPlace((string) $asset->asset_type) && self::on((string) $asset->business_id);
    }
}
