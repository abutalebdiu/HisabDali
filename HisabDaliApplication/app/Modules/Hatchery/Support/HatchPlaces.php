<?php

namespace App\Modules\Hatchery\Support;

use App\Models\Business;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M85.05 The own ponds and tanks something of the hatchery can stand in (form pond of Livestock, which FishPonds dresses). Reads only. Added by hand (batch 47). */
final class HatchPlaces
{
    /** @return array<string, string> unit id => name; brood ponds and tanks, then nurseries, then the rest */
    public static function options(Business $business): array
    {
        $uses = DB::table('fish_ponds')->where('business_id', $business->getKey())->pluck('use', 'livestock_unit_id')->all();
        $rank = fn (LivestockUnit $u) => ['tank' => 0, 'brood' => 0, 'nursery' => 1][$uses[(string) $u->getKey()] ?? 'grow'] ?? 2;

        return LivestockUnit::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form', LivestockUnit::POND)->with('asset')->limit((int) HatchSettings::get('list_max'))->get()
            ->filter(fn (LivestockUnit $u) => $u->asset !== null)->sortBy(fn (LivestockUnit $u) => $rank($u).$u->asset->name)->mapWithKeys(fn (LivestockUnit $u) => [(string) $u->getKey() => $u->asset->name])->all();
    }

    /** One of this farm, or null when nothing was picked. @throws HatchException pond */
    public static function need(Business $business, mixed $id): ?LivestockUnit
    {
        if (blank($id)) {
            return null;
        }

        return (Str::isUuid($id) ? LivestockUnit::query()->withoutGlobalScope('business')->with('asset')->where('business_id', $business->getKey())->where('form', LivestockUnit::POND)->find($id) : null) ?? throw new HatchException('pond', [], 'livestock_unit_id');
    }

    /** @param array<string, mixed> $data @return array{livestock_unit_id: ?string, place: ?string} */
    public static function of(Business $business, array $data): array
    {
        $unit = self::need($business, $data['livestock_unit_id'] ?? null);

        return ['livestock_unit_id' => $unit?->getKey(), 'place' => $unit !== null ? null : self::words($data['place'] ?? null, 80)];
    }

    public static function words(mixed $words, int $most): ?string
    {
        $words = trim((string) $words);

        return $words === '' ? null : mb_substr($words, 0, $most);
    }
}
