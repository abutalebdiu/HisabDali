<?php

namespace App\Modules\FishDaily\Support;

use App\Models\Business;
use App\Modules\FishDaily\Models\FishChoice;
use Illuminate\Support\Facades\DB;

/** M85.03 Kilos in a bag of feed (nothing until he says it) and the word in the evening. The only writer of fish_choices. Added by hand (batch 47). */
final class FarmChoices
{
    /** @return array{bag_kg: ?float, notice: bool} */
    public static function of(Business $business): array
    {
        $row = self::row($business);

        return ['bag_kg' => $row?->bag_kg, 'notice' => $row?->notice ?? (bool) FishDailySettings::get('notice_on')];
    }

    /** @param array{bag_kg?: string|float|null, notice?: bool} $data what is not named stays */
    public static function save(Business $business, array $data): void
    {
        DB::transaction(function () use ($business, $data) {
            DB::table('businesses')->where('id', $business->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
            $row = self::row($business) ?? new FishChoice;
            $row->forceFill(['business_id' => $business->getKey()] + (array_key_exists('bag_kg', $data) ? ['bag_kg' => filled($data['bag_kg']) ? $data['bag_kg'] : null] : []) + (array_key_exists('notice', $data) ? ['notice' => (bool) $data['notice']] : []))->save();
        });
    }

    private static function row(Business $business): ?FishChoice
    {
        return FishChoice::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->first();
    }
}
