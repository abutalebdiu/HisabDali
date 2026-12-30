<?php

namespace App\Modules\FishDaily\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Operation;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\Livestock\Support\Records;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M85.03 The ponds of a farm with the fish that are in them now, for the daily pages: one pond, several, or a sum shared by size. It only reads. Added by hand (batch 47). */
final class Ponds
{
    /** How something for several ponds is shared. */
    public const HOW = ['size', 'alike'];

    /** Said on a form: for no cycle, the pond alone. */
    public const ALONE = 'pond';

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

    /** The cycle that was in this pond on this day and is over; the later one when a new one began on the last day. */
    public static function over(LivestockUnit $unit, string $day): ?LivestockBatch
    {
        return self::ended((string) $unit->business_id, [(string) $unit->getKey()], $day)->first(fn (LivestockBatch $b) => $b->operation->starts_on->toDateString() <= $day);
    }

    /**
     * Cycles that are over and ended on this day or later, the newest first.
     *
     * @param  list<string>  $unitIds
     * @return Collection<int, LivestockBatch> with unit.asset and operation
     */
    public static function ended(string $businessId, array $unitIds, string $since): Collection
    {
        return LivestockBatch::query()->withoutGlobalScope('business')->where('livestock_batches.business_id', $businessId)->whereIn('livestock_unit_id', $unitIds)
            ->whereIn('operation_id', Operation::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('status', 'completed')->where('ends_on', '>=', $since)->select('id'))
            ->with(['operation', 'unit.asset'])->get()->sortByDesc(fn (LivestockBatch $b) => $b->operation->starts_on->toDateString().$b->created_at)->values();
    }

    /** For "এই খরচ কোন চক্রের?" on the forms: cycles of these ponds that ended not long ago. @param Collection<string, object> $ponds @return array<string, string> id => name with its days */
    public static function endedOptions(Collection $ponds): array
    {
        $since = CarbonImmutable::parse(FishDailySettings::today())->subDays((int) FishDailySettings::get('before_days'))->toDateString();

        return $ponds->isEmpty() ? [] : self::ended((string) $ponds->first()->unit->business_id, $ponds->keys()->map(strval(...))->all(), $since)->mapWithKeys(fn (LivestockBatch $b) => [(string) $b->getKey() => self::dated($b)])->all();
    }

    /** "বড় পুকুর: শীতের চক্র (১ ডিসেম্বর থেকে ১৫ ডিসেম্বর)" */
    public static function dated(LivestockBatch $batch): string
    {
        $op = $batch->operation;

        return self::name($batch).' ('.__('fish_daily.of_cycle.'.($op->ends_on === null ? 'since' : 'days'), ['from' => Display::date($op->starts_on), 'to' => $op->ends_on === null ? '' : Display::date($op->ends_on)]).')';
    }

    /** The words after saving when something went to a cycle that is over, else ''. @param array<string, mixed> $data ponds, done_on, of_cycle, source */
    public static function overText(Business $business, array $data): string
    {
        $names = self::targets(self::pick($business, (array) $data['ponds']), (string) $data['done_on'], ($data['of_cycle'] ?? null) ?: null, ($data['source'] ?? null) === 'stock')->map(fn (object $t) => $t->late ? $t->of : $t->for)->filter()->map(fn (LivestockBatch $b) => self::name($b));

        return $names->isEmpty() ? '' : ' '.__('fish_daily.of_cycle.went', ['who' => $names->implode(', ')]);
    }

    /**
     * What something of this day, for this pond, is written on (batch 48).
     * Without a choice the day says it: the cycle that runs, else the one
     * that was in the pond then and is over, else the pond. $choice is
     * ALONE (the pond, no cycle) or the id of a cycle that is over: on one of
     * its days it goes on that cycle; before or after them it stands on the
     * pond and is said to be for it (BeforeFish). What comes out of the stock
     * never goes on a cycle that is over.
     *
     * @return object{of: LivestockUnit|LivestockBatch, late: bool, for: ?LivestockBatch}
     */
    public static function target(object $pond, string $day, ?string $choice = null, bool $stock = false): object
    {
        $to = fn (LivestockUnit|LivestockBatch $of, bool $late = false, ?LivestockBatch $for = null) => (object) ['of' => $of, 'late' => $late, 'for' => $for];

        if ($choice === self::ALONE) {
            return $to($pond->unit);
        }

        $chosen = Str::isUuid($choice) ? self::ended((string) $pond->unit->business_id, [$pond->id], '1900-01-01')->firstWhere('id', $choice) : null;
        $now = self::at($pond, $day);

        if ($chosen === null && $now instanceof LivestockBatch) {
            return $to($now);
        }

        $over = $chosen ?? self::over($pond->unit, $day);

        if ($over === null) {
            return $to($pond->unit);
        }

        $within = $over->operation->starts_on->toDateString() <= $day && $day <= $over->operation->ends_on->toDateString();

        return $within && ! $stock ? $to($over, true) : $to($pond->unit, false, $over);
    }

    /** What several ponds are written on; a chosen cycle has to be of one of them. @param Collection<string, object> $ponds @return Collection<string, object> of target() @throws FishDailyException of_cycle */
    public static function targets(Collection $ponds, string $day, ?string $choice, bool $stock = false): Collection
    {
        if (filled($choice) && $choice !== self::ALONE && ! self::ended((string) $ponds->first()->unit->business_id, $ponds->keys()->map(strval(...))->all(), '1900-01-01')->contains('id', $choice)) {
            throw new FishDailyException('of_cycle', [], 'of_cycle');
        }

        return $ponds->map(fn (object $p) => self::target($p, $day, $choice, $stock));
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
     * @param  array<string, mixed>  $data  as Records::write(), with kg for feed; of_cycle: as $choice of target()
     *
     * @throws FishDailyException of_cycle, over_stock, over_day, no_size, and those of Records
     */
    public static function write(Collection $ponds, string $kind, array $data, string $how, string $userId): void
    {
        $to = self::targets($ponds, (string) $data['done_on'], ($data['of_cycle'] ?? null) ?: null, ($data['source'] ?? null) === 'stock');

        if ($kind === 'feed' && ($gone = $to->first(fn (object $t) => $t->for !== null)) !== null) {
            // Fish ate it on a day of the cycle, and the stock of a cycle that is over stays as it is.
            throw new FishDailyException($gone->for->operation->starts_on->toDateString() <= $data['done_on'] && $data['done_on'] <= $gone->for->operation->ends_on->toDateString() ? 'over_stock' : 'over_day', ['who' => self::name($gone->for), 'from' => Display::date($gone->for->operation->starts_on), 'to' => Display::date($gone->for->operation->ends_on)], $data['source'] === 'stock' ? 'from' : 'done_on');
        }

        $data += $to->contains(fn (object $t) => $t->late) ? ['late' => true] : [];
        DB::transaction(function () use ($ponds, $to, $kind, $data, $how, $userId) {
            $written = self::records($ponds, $to->map(fn (object $t) => $t->of), $kind, $data, $how, $userId);

            foreach ($to->filter(fn (object $t) => $t->for !== null) as $unitId => $t) {
                BeforeFish::say($t->for, $written->where('livestock_unit_id', $unitId)->modelKeys(), [], $userId);
            }
        });
    }

    /** @param Collection<string, object> $ponds @param Collection<string, LivestockUnit|LivestockBatch> $of @param array<string, mixed> $data @return EloquentCollection<int, LivestockRecord> */
    private static function records(Collection $ponds, Collection $of, string $kind, array $data, string $how, string $userId): EloquentCollection
    {
        if ($of->count() === 1) {
            $one = $of->first();

            return new EloquentCollection([Records::write($one instanceof LivestockBatch ? $one->unit : $one, $one instanceof LivestockBatch ? $one : null, $kind, $data, $userId)]);
        }
        // A thousandth of a kilo for each pond is the least that can be shared.
        if (filled($data['qty'] ?? null) && (float) $data['qty'] * 1000 < $of->count()) {
            throw new LivestockException('stock_line', [], 'qty');
        }

        return new EloquentCollection(Records::writeMany($of->values(), $kind, $data, self::shares($ponds, $how), $userId)->all());
    }

    private static function batches(Business $business): Builder
    {
        return LivestockBatch::query()->withoutGlobalScope('business')->where('livestock_batches.business_id', $business->getKey())->with('operation');
    }
}
