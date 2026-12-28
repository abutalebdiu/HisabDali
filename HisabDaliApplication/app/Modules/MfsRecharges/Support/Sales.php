<?php

namespace App\Modules\MfsRecharges\Support;

use App\Models\Business;
use App\Modules\MfsCommissions\Models\MfsFloatRule;
use App\Modules\MfsCommissions\Support\RateBook;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\MfsFloats\Support\MfsSettings;
use Illuminate\Support\Collection;

/** M65.04 Out of which balances recharge is sold: every recharge balance, and the float of an agent where he said so. Added by hand (batch 39). */
final class Sales
{
    /** @return Collection<string, MfsFloat> by id, in the order he chose, recharge balances first */
    public static function floats(Business $business): Collection
    {
        $rules = RateBook::rules($business);

        return MfsFloat::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->inUse()->with('account')->get()
            ->filter(fn (MfsFloat $f) => $f->isRecharge() || ($rules[(string) $f->getKey()] ?? new MfsFloatRule)->sells_recharge)->sortBy(fn (MfsFloat $f) => $f->isRecharge() ? 0 : 1)->keyBy(fn (MfsFloat $f) => (string) $f->getKey());
    }

    /** Buttons with a sum, in whole taka. @return list<int> */
    public static function chips(): array
    {
        return array_map(intval(...), array_values((array) MfsSettings::get('recharge_chips')));
    }
}
