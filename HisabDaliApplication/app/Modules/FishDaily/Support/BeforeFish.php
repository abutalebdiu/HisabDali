<?php

namespace App\Modules\FishDaily\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\FishDaily\Models\FishBeforeLink;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\LivestockException;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M85.03 Lime, fertiliser and costs of a pond before the fish came stand on
 * the pond. When the farmer says they were for the cycle that followed, that
 * is kept here, for the account of the cycle (M85.06); the books stay as they
 * are. The same for what was written on the pond after the cycle was over (a
 * bill of electricity two weeks later): of() gives both. The only writer of
 * fish_before_links. Added by hand (batch 47; after the end: batch 48).
 */
final class BeforeFish
{
    /**
     * Work and costs that may have been for this cycle and are not said to be
     * for one: since the last cycle of the pond ended, up to the first day of
     * this one.
     *
     * @return array{records: Collection<int, LivestockRecord>, costs: Collection<int, object>}
     */
    public static function open(LivestockBatch $batch): array
    {
        [$from, $to] = self::time($batch);

        return [
            'records' => self::work($batch)->whereBetween('done_on', [$from, $to])->whereNotIn('id', FishBeforeLink::query()->withoutGlobalScope('business')->whereNotNull('livestock_record_id')->where('livestock_unit_id', $batch->livestock_unit_id)->select('livestock_record_id'))->orderBy('done_on')->orderBy('created_at')->get(),
            'costs' => self::costs($batch)->filter(fn (object $c) => $c->day >= $from && $c->day <= $to)->whereNotIn('voucher_id', FishBeforeLink::query()->withoutGlobalScope('business')->whereNotNull('voucher_id')->where('livestock_unit_id', $batch->livestock_unit_id)->pluck('voucher_id')->map(strval(...)))->values(),
        ];
    }

    /** All that was said to be for this cycle and still stands on the pond, from before the fish came AND from after it was over. None of it is on the operation of the cycle. For FishProfit (M85.06). @return array{records: Collection<int, LivestockRecord>, costs: Collection<int, object>} */
    public static function of(LivestockBatch $batch): array
    {
        $links = FishBeforeLink::query()->withoutGlobalScope('business')->where('livestock_batch_id', $batch->getKey())->get();

        return [
            'records' => $links->isEmpty() ? collect() : self::work($batch)->whereIn('id', $links->pluck('livestock_record_id')->filter())->orderBy('done_on')->orderBy('created_at')->get(),
            'costs' => $links->isEmpty() ? collect() : self::costs($batch)->whereIn('voucher_id', $links->pluck('voucher_id')->filter()->map(strval(...)))->values(),
        ];
    }

    /**
     * The same as of() for all cycles of a farm at once, with a few questions to the database however many cycles there are. Only cycles something was said to be for.
     *
     * @param  Collection<string, LivestockBatch>  $batches  by id, with unit
     * @return array<string, array{records: Collection<int, LivestockRecord>, costs: Collection<int, object>}> by id of the cycle
     */
    public static function ofAll(Business $business, Collection $batches): array
    {
        $links = FishBeforeLink::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->get()->filter(fn (FishBeforeLink $l) => isset($batches[(string) $l->livestock_batch_id]))->groupBy(fn (FishBeforeLink $l) => (string) $l->livestock_batch_id);

        if ($links->isEmpty()) {
            return [];
        }

        $said = $links->flatten(1);
        $records = LivestockRecord::query()->withoutGlobalScope('business')->standing()->whereNull('livestock_batch_id')->where('kind', 'water')->whereIn('id', $said->pluck('livestock_record_id')->filter())->orderBy('done_on')->orderBy('created_at')->get();
        $costs = PondCosts::parts($business, fn ($q) => $q->whereIn('v.id', $said->pluck('voucher_id')->filter()->unique())->whereRaw('coalesce(l.operation_id, v.operation_id) is null'));

        return $links->map(function (Collection $mine, string $id) use ($batches, $records, $costs) {
            $batch = $batches[$id];
            $vouchers = $mine->pluck('voucher_id')->filter()->map(strval(...))->all();

            return [
                'records' => $records->filter(fn (LivestockRecord $r) => (string) $r->livestock_unit_id === (string) $batch->livestock_unit_id && $mine->contains('livestock_record_id', $r->getKey()))->values(),
                'costs' => $costs->filter(fn (object $c) => (string) $c->asset_id === (string) $batch->unit->asset_id && in_array((string) $c->voucher_id, $vouchers, true))->values(),
            ];
        })->all();
    }

    /**
     * Said to be for this cycle, before its fish came or after it was over;
     * the cycle itself stays as it is, also a closed one. What is joined to a
     * cycle already keeps it. Only what stands on this pond without a cycle.
     *
     * @param  list<string>  $recordIds
     * @param  list<string>  $voucherIds
     * @return int how many were joined
     *
     * @throws FishDailyException of_cycle
     */
    public static function say(LivestockBatch $batch, array $recordIds, array $voucherIds, ?string $userId): int
    {
        return DB::transaction(function () use ($batch, $recordIds, $voucherIds, $userId) {
            Heads::lock($batch->unit);
            $batch->runsNow() || $batch->operation->status === 'completed' || throw new FishDailyException('of_cycle', [], 'of_cycle');
            $there = FishBeforeLink::query()->withoutGlobalScope('business')->where('livestock_unit_id', $batch->livestock_unit_id)->get(['livestock_record_id', 'voucher_id']);
            $records = $recordIds === [] ? collect() : self::work($batch)->whereIn('id', $recordIds)->whereNotIn('id', $there->pluck('livestock_record_id')->filter())->pluck('id');
            $costs = $voucherIds === [] ? collect() : self::costs($batch)->whereIn('voucher_id', $voucherIds)->pluck('voucher_id')->unique()->diff($there->pluck('voucher_id')->filter()->map(strval(...)));
            $n = self::link($batch, [...$records->map(fn ($id) => ['livestock_record_id' => $id]), ...$costs->map(fn ($id) => ['voucher_id' => $id])], $userId);
            $n === 0 || Audit::record('agri.livestock.unit.before_joined', $batch, summary: (string) __('fish_daily.audit.said', ['who' => $batch->label(), 'n' => $n], 'bn'), business: (string) $batch->business_id);

            return $n;
        });
    }

    /**
     * Work and costs on ponds that no cycle has, with the cycles they may
     * have been for: one that was over by then or came afterwards, at most
     * before_days away. For "এই খরচ কোন চক্রের?" (batch 48).
     *
     * @param  list<string>  $unitIds
     * @return array<string, array{records: Collection<int, LivestockRecord>, costs: Collection<int, object>, cycles: Collection<int, LivestockBatch>}> by unit, only ponds with something open
     */
    public static function loose(Business $business, array $unitIds): array
    {
        $days = (int) FishDailySettings::get('before_days');
        $units = LivestockUnit::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $unitIds)->pluck('id', 'asset_id');
        $since = CarbonImmutable::parse(FishDailySettings::today())->subDays($days)->toDateString();
        $links = FishBeforeLink::query()->withoutGlobalScope('business')->whereIn('livestock_unit_id', $units->values())->get(['livestock_unit_id', 'livestock_record_id', 'voucher_id']);
        $records = LivestockRecord::query()->withoutGlobalScope('business')->standing()->whereIn('livestock_unit_id', $units->values())->whereNull('livestock_batch_id')->where('kind', 'water')->where('done_on', '>=', $since)->whereNotIn('id', $links->pluck('livestock_record_id')->filter())->orderBy('done_on')->orderBy('created_at')->get()->groupBy('livestock_unit_id');
        $costs = PondCosts::parts($business, fn ($q) => $q->where('v.voucher_date', '>=', $since)->whereRaw('coalesce(l.operation_id, v.operation_id) is null')->whereIn(DB::raw('coalesce(l.asset_id, v.asset_id)'), $units->keys()))
            ->reject(fn (object $c) => $links->contains(fn (FishBeforeLink $l) => (string) $l->voucher_id === (string) $c->voucher_id && (string) $l->livestock_unit_id === (string) $units[$c->asset_id]))->groupBy(fn (object $c) => (string) $units[$c->asset_id]);
        $open = $records->keys()->merge($costs->keys())->unique();
        $cycles = $open->isEmpty() ? collect() : LivestockBatch::query()->withoutGlobalScope('business')->whereIn('livestock_unit_id', $open)->with(['operation', 'unit.asset'])->get()->filter(fn (LivestockBatch $b) => in_array($b->operation->status, ['active', 'completed'], true))->sortByDesc(fn (LivestockBatch $b) => $b->operation->starts_on->toDateString().$b->created_at)->groupBy('livestock_unit_id');
        $out = [];

        foreach ($open as $id) {
            $near = fn (LivestockBatch $b, string $day) => $b->operation->starts_on->toDateString() <= CarbonImmutable::parse($day)->addDays($days)->toDateString() && ($b->operation->ends_on === null || $b->operation->ends_on->toDateString() >= CarbonImmutable::parse($day)->subDays($days)->toDateString());
            $mine = $cycles[$id] ?? collect();
            $r = ($records[$id] ?? collect())->filter(fn (LivestockRecord $r) => $mine->contains(fn (LivestockBatch $b) => $near($b, $r->done_on->toDateString())))->values();
            $c = ($costs[$id] ?? collect())->filter(fn (object $c) => $mine->contains(fn (LivestockBatch $b) => $near($b, $c->day)))->values();
            $any = [...$r->map(fn (LivestockRecord $x) => $x->done_on->toDateString()), ...$c->pluck('day')];
            $any === [] || $out[(string) $id] = ['records' => $r, 'costs' => $c, 'cycles' => $mine->filter(fn (LivestockBatch $b) => collect($any)->contains(fn (string $day) => $near($b, $day)))->values()];
        }

        return $out;
    }

    /** Cycles of this pond that are over, with what was said to be for them; only those with something. @return list<array{batch: LivestockBatch, records: Collection<int, LivestockRecord>, costs: Collection<int, object>}> */
    public static function afterwards(LivestockUnit $unit): array
    {
        $ids = FishBeforeLink::query()->withoutGlobalScope('business')->where('livestock_unit_id', $unit->getKey())->distinct()->pluck('livestock_batch_id');

        return $ids->isEmpty() ? [] : Ponds::ended((string) $unit->business_id, [(string) $unit->getKey()], '1900-01-01')->whereIn('id', $ids)->take(5)->map(fn (LivestockBatch $b) => ['batch' => $b] + self::of($b))->filter(fn (array $s) => $s['records']->isNotEmpty() || $s['costs']->isNotEmpty())->values()->all();
    }

    /** All that open() shows was for this cycle. @return int how many were joined @throws LivestockException batch_closed */
    public static function join(LivestockBatch $batch, ?string $userId): int
    {
        return DB::transaction(function () use ($batch, $userId) {
            Heads::lock($batch->unit);
            $batch->runsNow() || throw new LivestockException('batch_closed', ['batch' => $batch->label()], 'form');
            $open = self::open($batch);
            $rows = [...$open['records']->map(fn (LivestockRecord $r) => ['livestock_record_id' => $r->getKey()]), ...$open['costs']->map(fn (object $c) => ['voucher_id' => $c->voucher_id])->unique('voucher_id')];
            self::link($batch, $rows, $userId);
            $rows === [] || Audit::record('agri.livestock.unit.before_joined', $batch, summary: (string) __('fish_daily.audit.joined', ['who' => $batch->label(), 'n' => count($rows)], 'bn'), business: (string) $batch->business_id);

            return count($rows);
        });
    }

    /** They stand on the pond alone again. */
    public static function part(LivestockBatch $batch): void
    {
        DB::transaction(function () use ($batch) {
            Heads::lock($batch->unit);
            $n = FishBeforeLink::query()->withoutGlobalScope('business')->where('livestock_batch_id', $batch->getKey())->delete();
            $n === 0 || Audit::record('agri.livestock.unit.before_parted', $batch, summary: (string) __('fish_daily.audit.parted', ['who' => $batch->label(), 'n' => $n], 'bn'), business: (string) $batch->business_id);
        });
    }

    /** A cost was put right on the common page: its new paper is for the same cycles. Called by Vouchers::correct(). */
    public static function follow(Voucher $old, Voucher $new): void
    {
        $old->voucher_type !== 'expense' || $old->metaValue('fish_cost') === null || FishBeforeLink::query()->withoutGlobalScope('business')->where('voucher_id', $old->getKey())->update(['voucher_id' => $new->getKey()]);
    }

    // ------------------------------------------------------------------ steps

    /** @param list<array<string, mixed>> $rows */
    private static function link(LivestockBatch $batch, array $rows, ?string $userId): int
    {
        foreach ($rows as $row) {
            (new FishBeforeLink)->forceFill($row + ['business_id' => $batch->business_id, 'livestock_batch_id' => $batch->getKey(), 'livestock_unit_id' => $batch->livestock_unit_id, 'created_by' => $userId])->save();
        }

        return count($rows);
    }

    /** @return array{0: string, 1: string} */
    private static function time(LivestockBatch $batch): array
    {
        $start = $batch->operation->starts_on->toDateString();
        $last = LivestockBatch::query()->withoutGlobalScope('business')->where('livestock_unit_id', $batch->livestock_unit_id)->whereKeyNot($batch->getKey())->join('operations as o', 'o.id', '=', 'livestock_batches.operation_id')->where('o.starts_on', '<=', $start)->where('o.status', '!=', 'cancelled')->max('o.ends_on');

        return [max(CarbonImmutable::parse($start)->subDays((int) FishDailySettings::get('before_days'))->toDateString(), substr((string) $last, 0, 10)), $start];
    }

    /** @return \Illuminate\Database\Eloquent\Builder<LivestockRecord> */
    private static function work(LivestockBatch $batch): \Illuminate\Database\Eloquent\Builder
    {
        return LivestockRecord::query()->withoutGlobalScope('business')->standing()->where('livestock_unit_id', $batch->livestock_unit_id)->whereNull('livestock_batch_id')->where('kind', 'water');
    }

    /** @return Collection<int, object> of PondCosts::parts() */
    private static function costs(LivestockBatch $batch): Collection
    {
        return PondCosts::parts(Business::query()->findOrFail($batch->business_id), fn ($q) => $q->where(fn ($w) => $w->where('l.asset_id', $batch->unit->asset_id)->orWhere(fn ($h) => $h->whereNull('l.asset_id')->whereNull('l.operation_id')->where('v.asset_id', $batch->unit->asset_id)))->whereRaw('coalesce(l.operation_id, v.operation_id) is null'));
    }
}
