<?php

namespace App\Modules\FatCosts\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatWeights\Support\Weights;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M59.02, M59.05 The animals of a fattening farm as the pages of cost and
 * profit need them: every one that ever was there, so that the sums are those
 * of the books; its lot; when and how it left. Reads only. Added by hand (batch 36).
 */
final class FatFarm
{
    /** Every animal of the farm, there or gone, by name; none is left out. @return Collection<int, LivestockUnit> with asset */
    public static function units(Business $b): Collection
    {
        return LivestockUnit::query()->withoutGlobalScope('business')->where('livestock_units.business_id', $b->getKey())->where('livestock_units.form', LivestockUnit::ANIMAL)
            ->join('assets', 'assets.id', '=', 'livestock_units.asset_id')->select('livestock_units.*')->orderBy('assets.name')->orderBy('livestock_units.id')->with('asset')->get();
    }

    /** @return array<string, string> lot id => name */
    public static function lots(Business $b): array
    {
        return FatCattle::lots($b);
    }

    /** @return array<string, string> unit id => lot id; one without a lot is not there */
    public static function lotOf(Business $b): array
    {
        return DB::table('fat_animals as f')->join('livestock_units as u', 'u.id', '=', 'f.livestock_unit_id')->where('u.business_id', $b->getKey())->whereNotNull('f.fat_lot_id')->pluck('f.fat_lot_id', 'f.livestock_unit_id')->map(fn ($id) => (string) $id)->all();
    }

    public static function there(LivestockUnit $u): bool
    {
        return $u->asset->status === Asset::ACTIVE;
    }

    /**
     * How the animals left, from what was written.
     *
     * @param  list<string>  $ids
     * @return array<string, object{why: string, on: string}> why: sold, home, given, other or died
     */
    public static function left(array $ids): array
    {
        return DB::table('livestock_records')->whereIn('livestock_unit_id', $ids)->whereNull('cancelled_at')->whereNull('livestock_batch_id')->whereIn('kind', ['out', 'death'])->orderBy('done_on')->orderBy('created_at')->get(['livestock_unit_id', 'kind', 'why', 'done_on'])
            ->mapWithKeys(fn (object $r) => [(string) $r->livestock_unit_id => (object) ['why' => $r->kind === 'death' ? 'died' : (in_array($r->why, ['sold', 'home', 'given'], true) ? $r->why : 'other'), 'on' => substr((string) $r->done_on, 0, 10)]])->all();
    }

    /**
     * Animals written by mistake (a purchase that was taken back as a whole):
     * the row with which they came is cancelled, so they were never here.
     *
     * @param  list<string>  $ids
     * @return array<string, true> by unit id
     */
    public static function mistaken(array $ids): array
    {
        $came = DB::table('livestock_records')->whereIn('livestock_unit_id', $ids)->whereNull('cancelled_at')->where('heads', '>', 0)->distinct()->pluck('livestock_unit_id')->all();

        return array_fill_keys(array_diff($ids, $came), true);
    }

    /** First day on the farm. */
    public static function since(LivestockUnit $u): string
    {
        return $u->got_on?->toDateString() ?? $u->created_at->timezone('Asia/Dhaka')->toDateString();
    }

    /** Weights as FatWeights tells them. @param list<string> $ids @return array<string, array<string, mixed>> */
    public static function weights(Business $b, array $ids): array
    {
        return $ids === [] || ! class_exists(Weights::class) ? [] : Weights::many($b, $ids);
    }
}
