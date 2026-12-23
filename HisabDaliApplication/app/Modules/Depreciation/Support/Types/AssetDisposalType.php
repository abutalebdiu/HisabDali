<?php

namespace App\Modules\Depreciation\Support\Types;

use App\Modules\Depreciation\Support\DepreciationSettings;

/**
 * AX · asset_disposal (asset_disposal.v1, M33.05): an asset sold, given up
 * or lost. First its last days: Dr 5970 / Cr 1490. Then it goes out: Dr 1490
 * all it had lost, Dr the money and 1100 (buyer) / Cr its cost; the
 * difference Cr 4980 (more than what was left) or Dr 5975 (less). All with
 * the asset. [To confirm with the accountant.] Added by hand (batch 25).
 */
final class AssetDisposalType extends AssetPaper
{
    public function key(): string
    {
        return 'asset_disposal';
    }

    protected function codes(): array
    {
        return [DepreciationSettings::EXPENSE, DepreciationSettings::ACCUMULATED, DepreciationSettings::RECEIVABLE, DepreciationSettings::GAIN, DepreciationSettings::LOSS];
    }
}
