<?php

namespace App\Modules\FishCycles\Support;

use App\Models\Business;
use App\Modules\FishCycles\Models\FishMoveRow;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockBatchKind;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\HeadCount;
use App\Modules\Livestock\Support\Heads;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M85.02 The numbers of cycles for lists and for the page of one, for all of them in a few queries. It only reads. Added by hand (batch 47). */
final class CycleCards
{
    /** What of a day counts as "today is written". */
    public const DAILY = ['feed', 'death', 'weight', 'note'];

    /** The class that says what was caught and sold (M85.04). */
    private const CAUGHT = 'App\\Modules\\FishSales\\Support\\Caught';

    /**
     * @param  Collection<int, LivestockBatch>  $batches  with operation, kinds and cycle
     * @return array<string, array{heads: HeadCount, day: int, kinds: list<array{id: string, name: string, alive: int, weight: ?array{kg: float, day: string}, water: ?float}>, water: ?float, partly: bool, weighed_on: ?string, written: bool}> by id of the batch
     */
    public static function of(Collection $batches): array
    {
        $ids = $batches->map(fn (LivestockBatch $b) => (string) $b->getKey())->all();

        if ($ids === []) {
            return [];
        }

        $heads = Heads::many('livestock_batch_id', $ids);
        $weights = Cycles::lastWeights($ids);
        $written = LivestockRecord::query()->withoutGlobalScope('business')->standing()->whereIn('livestock_batch_id', $ids)->where('done_on', CycleSettings::today())->whereIn('kind', self::DAILY)->distinct()->pluck('livestock_batch_id')->flip();
        $out = [];

        foreach ($batches as $b) {
            $id = (string) $b->getKey();
            $h = $heads[$id] ?? new HeadCount(estimated: true);
            $w = $weights[$id] ?? [];
            $water = Cycles::water($b, $h->kinds, $w);
            $known = array_filter($water, fn (?float $kg) => $kg !== null);
            $one = $b->kinds->count() <= 1;
            $out[$id] = [
                'heads' => $h, 'day' => Cycles::day($b), 'water' => $known === [] ? null : round(array_sum($known), 1), 'partly' => $known !== [] && count($known) < count($water), 'weighed_on' => $w['any']['day'] ?? null, 'written' => isset($written[$id]),
                'kinds' => $b->kinds->map(fn (LivestockBatchKind $k) => ['id' => (string) $k->getKey(), 'name' => $k->name, 'alive' => max(0, $h->kinds[(string) $k->getKey()] ?? 0), 'weight' => $one ? ($w['any'] ?? null) : ($w[(string) $k->getKey()] ?? $w[''] ?? null), 'water' => $water[(string) $k->getKey()] ?? null])->values()->all(),
            ];
        }

        return $out;
    }

    /** Kilos of feed so far; "some" when bags of an older page could not be turned into kilos. @return array{kg: float, some: bool} */
    public static function feed(LivestockBatch $batch, ?string $day = null): array
    {
        $sum = DB::table('livestock_records')->where('livestock_batch_id', $batch->getKey())->whereNull('cancelled_at')->where('kind', 'feed')->when($day !== null, fn ($q) => $q->where('done_on', $day))
            ->selectRaw("coalesce(sum(coalesce((details->>'kg')::numeric, case when unit = 'kg' then qty end)), 0) as kg, count(*) filter (where details->>'kg' is null and qty is not null and unit <> 'kg') as others")->first();

        return ['kg' => (float) $sum->kg, 'some' => (int) $sum->others > 0];
    }

    /** What was caught of each cycle (FishSales\Support\Caught), or nothing while that part is not there. @param list<string> $ids @return array<string, array<string, mixed>> */
    public static function caught(Business $business, array $ids): array
    {
        return class_exists(self::CAUGHT) ? self::CAUGHT::of($business, $ids) : [];
    }

    /** Moved out to other ponds, and in from others. @return array{out: int, in: int} */
    public static function moved(LivestockBatch $batch): array
    {
        $sum = fn (string $side) => (int) FishMoveRow::query()->withoutGlobalScope('business')->whereHas('move', fn ($q) => $q->withoutGlobalScope('business')->whereNull('undone_at')->where($side, $batch->getKey()))->sum('heads');

        return ['out' => $sum('from_batch_id'), 'in' => $sum('to_batch_id')];
    }

    /**
     * What happened, day by day, the newest first: records of the cycle with the number of days shown.
     *
     * @return Collection<string, Collection<int, LivestockRecord>> by day
     */
    public static function days(LivestockBatch $batch): Collection
    {
        $days = LivestockRecord::query()->withoutGlobalScope('business')->standing()->where('livestock_batch_id', $batch->getKey())->distinct()->orderByDesc('done_on')->limit((int) CycleSettings::get('days_shown'))->pluck('done_on')->map(fn ($d) => $d->toDateString());

        return $days->isEmpty() ? collect() : LivestockRecord::query()->withoutGlobalScope('business')->standing()->where('livestock_batch_id', $batch->getKey())->where('done_on', '>=', $days->min())->with(['batchKind', 'voucher'])->orderByDesc('done_on')->orderBy('created_at')->get()->groupBy(fn (LivestockRecord $r) => $r->done_on->toDateString());
    }
}
