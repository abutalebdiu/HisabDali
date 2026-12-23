<?php

namespace App\Modules\Depreciation\Support\Types;

use App\Modules\Depreciation\Support\DepreciationSettings;

/**
 * AC · asset_cost (asset_cost.v1, M33.05): the cost of an asset put in the
 * books with its name. Dr the fixed asset account (asset) / Cr the money or
 * 2010 (bought now), 3030 (bought before HisabDali), or the same account
 * without a name (it stood there already); what it had lost before: Cr 1490
 * (asset), out of 3030. [To confirm with the accountant.] Added by hand
 * (batch 25).
 */
final class AssetCostType extends AssetPaper
{
    public function key(): string
    {
        return 'asset_cost';
    }

    protected function codes(): array
    {
        return [DepreciationSettings::ACCUMULATED, DepreciationSettings::OPENING, DepreciationSettings::PAYABLE];
    }
}
