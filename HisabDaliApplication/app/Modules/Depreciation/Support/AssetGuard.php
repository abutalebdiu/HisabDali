<?php

namespace App\Modules\Depreciation\Support;

use App\Models\Asset;
use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\Depreciation\Models\AssetBook;
use Illuminate\Validation\ValidationException;

/**
 * M33.05 Asked by AssetRegister: an asset whose cost stands in the books is
 * sold or given up on the page of depreciation, where its cost goes out with
 * it, comes back there too, and stays the business's own meanwhile. Added by
 * hand (batch 25).
 */
final class AssetGuard
{
    /** @throws AssetRuleException */
    public static function leaving(Asset $asset, string $status): void
    {
        if (in_array($status, [Asset::SOLD, Asset::RETIRED], true) && self::has($asset, AssetBook::ACTIVE)) {
            throw new AssetRuleException(__('depreciation.errors.sell_there', ['name' => $asset->name]));
        }
    }

    /** @throws AssetRuleException */
    public static function returning(Asset $asset): void
    {
        if (self::has($asset, AssetBook::GONE)) {
            throw new AssetRuleException(__('depreciation.errors.back_there', ['name' => $asset->name]));
        }
    }

    /** It stays the business's own while its cost is in the books. Asked before an asset is saved. */
    public static function holding(Asset $asset): void
    {
        if ($asset->isDirty('ownership') && ! $asset->isOwn() && self::has($asset, AssetBook::ACTIVE)) {
            throw ValidationException::withMessages(['ownership' => __('depreciation.errors.stays_own', ['name' => $asset->name])]);
        }
    }

    private static function has(Asset $asset, string $state): bool
    {
        return AssetBook::query()->withoutGlobalScope('business')->where('asset_id', $asset->getKey())->where('state', $state)->exists();
    }
}
