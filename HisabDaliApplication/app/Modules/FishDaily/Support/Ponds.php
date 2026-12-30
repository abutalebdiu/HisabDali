<?php

namespace App\Modules\FishDaily\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\Livestock\Support\Records;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** M85.03 The ponds of a farm with the fish that are in them now, for the daily pages: one pond, several, or a sum shared by size. It only reads. Added by hand (batch 47). */
final class Ponds
{
    /** How something for several ponds is shared. */
    public const HOW = ['size', 'alike'];

    /**
     * Ponds in use, by name.
     *
     * @return Collection<string, object{id: string, unit: LivestockUnit, batch: ?LivestockBatch, name: string, area: ?float}> by unit; batch: the cycle that runs
     */
    public static function all(Business $business): Collection
    {
        $units = LivestockUnit::query()->withoutGlobalScope('business')->where('livestock_units.business_id', $business->getKey())->where('livestock_units.form', LivestockUnit::POND)->join('assets', 'assets.id', '=', 'livestock_units.asset_id')->where('assets.status', Asset::ACTIVE)
            ->orderBy('assets.name')->orderBy('livestock_units.id')->select('livestock_units.*')->with('asset')->get();
        $batches = self::batches($business)->whereIn('livestock_unit_id', $units->modelKeys())->running()->with('kinds')->get()->keyBy(fn (LivestockBatch $b) => (string) $b->livestock_unit_id);

        return $units->mapWithKeys(function (LivestockUnit $u) use ($batches) {
            $batch = ($batches[(string) $u->getKey()] ?? null)?->setRelation('unit', $u);
            $area = (float) ($u->asset->typeAttributes()['water_area'] ?? 0);

            return [(string) $u->getKey() => (object) ['id' => (string) $u->getKey(), 'unit' => $u, 'batch' => $batch, 'name' => (string) $u->asset->name, 'area' => $area > 0 ? $area : null]];
        });
    }

    /** Cycles that run and had begun by this day, by the name of the pond. @return Collection<int, LivestockBatch> with unit.asset, operation and kinds */
    public static function running(Business $business, ?string $day = null): Collection
    {
        return self::all($business)->map(fn (object $p) => $p->batch)->filter()->filter(fn (LivestockBatch $b) => $day === null || $b->operation->starts_on->toDateString() <= $day)->values();
    }

    /** Every cycle, running or over, the newest first. @return Collection<int, LivestockBatch> */
    public static function cycles(Business $business): Collection
    {
        return self::batches($business)->whereHas('unit', fn ($q) => $q->where('form', LivestockUnit::POND))->with(['unit.asset'])->get()->sortByDesc(fn (LivestockBatch $b) => $b->operation->starts_on->toDateString().$b->created_at)->values();
    }

    public static function cycle(Business $business, ?string $id): ?LivestockBatch
    {
        return Str::isUuid($id) ? self::batches($business)->whereHas('unit', fn ($q) => $q->where('form', LivestockUnit::POND))->with(['unit.asset', 'kinds'])->find($id) : null;
    }

    /** "বড় পুকুর: শীতের চক্র" */
    public static function name(LivestockBatch $batch): string
    {
        return $batch->unit->asset->name.': '.$batch->operation->title;
    }

    /**
     * The chosen ponds, all of this business and in use.
     *
     * @param  list<string>  $ids
     * @return Collection<string, object>
     *
     * @throws FishDailyException ponds
     */
    public static function pick(Business $business, array $ids): Collection
    {
        $ids = array_values(array_unique(array_map(strval(...), $ids)));
        $rows = self::all($business)->only($ids);

        return $rows->isEmpty() || $rows->count() !== count($ids) ? throw new FishDailyException('ponds', [], 'ponds') : $rows;
    }

    /** What a record or a cost of this day belongs to: the cycle when it had begun, else the pond itself. */
    public static function at(object $pond, string $day): LivestockUnit|LivestockBatch
    {
        return $pond->batch !== null && $pond->batch->operation->starts_on->toDateString() <= $day ? $pond->batch : $pond->unit;
    }

    /**
     * Weights to share by: hundredths of a decimal of water, or all alike.
     *
     * @param  Collection<string, object>  $ponds
     * @return array<string, int> by unit
     *
     * @throws FishDailyException no_size
     */
    public static function shares(Collection $ponds, string $how): array
    {
        if ($how !== 'size' || $ponds->count() < 2) {
            return $ponds->map(fn () => 1)->all();
        }

        $none = $ponds->filter(fn (object $p) => $p->area === null);
        $none->isEmpty() || throw new FishDailyException('no_size', ['who' => $none->map(fn (object $p) => $p->name)->implode(', ')], 'how');

        return $ponds->map(fn (object $p) => max(1, (int) round($p->area * 100)))->all();
    }

    /**
     * One record for one pond, or one for each of several with one voucher.
     *
     * @param  Collection<string, object>  $ponds
     * @param  array<string, mixed>  $data  as Records::write(), with kg for feed
     *
     * @throws FishDailyException and those of Records
     */
    public static function write(Collection $ponds, string $kind, array $data, string $how, string $userId): void
    {
        $day = (string) $data['done_on'];
        $of = $ponds->map(fn (object $p) => self::at($p, $day));

        if ($of->count() === 1) {
            $one = $of->first();
            Records::write($one instanceof LivestockBatch ? $one->unit : $one, $one instanceof LivestockBatch ? $one : null, $kind, $data, $userId);

            return;
        }
        // A thousandth of a kilo for each pond is the least that can be shared.
        if (filled($data['qty'] ?? null) && (float) $data['qty'] * 1000 < $of->count()) {
            throw new LivestockException('stock_line', [], 'qty');
        }

        Records::writeMany($of->values(), $kind, $data, self::shares($ponds, $how), $userId);
    }

    private static function batches(Business $business): Builder
    {
        return LivestockBatch::query()->withoutGlobalScope('business')->where('livestock_batches.business_id', $business->getKey())->with('operation');
    }
}
