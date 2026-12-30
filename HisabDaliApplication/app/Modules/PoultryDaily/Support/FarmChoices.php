<?php

namespace App\Modules\PoultryDaily\Support;

use App\Models\Business;
use App\Modules\PoultryDaily\Models\PoultryFarm;
use App\Modules\PoultryFlocks\Support\PoultrySettings;
use Illuminate\Support\Facades\DB;

/** M57.02 Kg in a bag of feed and the evening notice, as the farm says; else the values of the app. The only writer of poultry_farms. Added by hand (batch 35). */
final class FarmChoices
{
    /** @return array{bag_kg: float, notice: bool} */
    public static function of(Business $business): array
    {
        $row = PoultryFarm::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->first();

        return ['bag_kg' => (float) ($row?->bag_kg ?? PoultrySettings::get('bag_kg')), 'notice' => $row?->notice ?? (bool) PoultrySettings::get('notice_on')];
    }

    /** @param array{bag_kg: ?string, notice: bool} $data */
    public static function save(Business $business, array $data): void
    {
        DB::transaction(function () use ($business, $data) {
            DB::table('businesses')->where('id', $business->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
            $row = PoultryFarm::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->first() ?? new PoultryFarm;
            $row->forceFill(['business_id' => $business->getKey(), 'bag_kg' => filled($data['bag_kg'] ?? null) ? $data['bag_kg'] : null, 'notice' => (bool) $data['notice']])->save();
        });
    }
}
