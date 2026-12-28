<?php

namespace App\Modules\MfsFloats\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;

/** M65.01, M65.05 Dashboard card: every float and the drawer with what is in it now; those below their limit first and red. Not shown before the first float. Reads only. Added by hand (batch 39). */
final class FloatsCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        if (! Floats::started($b)) {
            return ['rows' => [], 'empty' => true];
        }

        $rows = collect(FloatBook::rows($b))->sortBy(fn (array $r) => $r['is_low'] ? 0 : 1)->values();

        return [
            'rows' => $rows->map(fn (array $r) => ['label' => $r['name'], 'amount' => $money ? Money::signed($r['balance']) : null, 'sub' => $r['is_low'] ? __('mfs_floats.is_low') : null, 'tone' => $r['is_low'] || $r['balance'] < 0 ? 'bad' : null, 'url' => route('panel.mfs_floats.index')])->all(),
            'empty' => false,
            'note' => __('mfs_floats.only_books'),
        ];
    }
}
