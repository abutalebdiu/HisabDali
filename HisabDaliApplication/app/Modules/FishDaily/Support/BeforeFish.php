<?php

namespace App\Modules\FishDaily\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\FishDaily\Models\FishBeforeLink;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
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
 * are. The only writer of fish_before_links. Added by hand (batch 47).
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

    /** What was said to be for this cycle and still stands. @return array{records: Collection<int, LivestockRecord>, costs: Collection<int, object>} */
    public static function of(LivestockBatch $batch): array
    {
        $links = FishBeforeLink::query()->withoutGlobalScope('business')->where('livestock_batch_id', $batch->getKey())->get();

        return [
            'records' => $links->isEmpty() ? collect() : self::work($batch)->whereIn('id', $links->pluck('livestock_record_id')->filter())->orderBy('done_on')->orderBy('created_at')->get(),
            'costs' => $links->isEmpty() ? collect() : self::costs($batch)->whereIn('voucher_id', $links->pluck('voucher_id')->filter()->map(strval(...)))->values(),
        ];
    }

    /** All that open() shows was for this cycle. @return int how many were joined @throws LivestockException batch_closed */
    public static function join(LivestockBatch $batch, ?string $userId): int
    {
        return DB::transaction(function () use ($batch, $userId) {
            Heads::lock($batch->unit);
            $batch->runsNow() || throw new LivestockException('batch_closed', ['batch' => $batch->label()], 'form');
            $open = self::open($batch);
            $rows = [...$open['records']->map(fn (LivestockRecord $r) => ['livestock_record_id' => $r->getKey()]), ...$open['costs']->map(fn (object $c) => ['voucher_id' => $c->voucher_id])->unique('voucher_id')];

            foreach ($rows as $row) {
                (new FishBeforeLink)->forceFill($row + ['business_id' => $batch->business_id, 'livestock_batch_id' => $batch->getKey(), 'livestock_unit_id' => $batch->livestock_unit_id, 'created_by' => $userId])->save();
            }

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
        return PondCosts::parts(Business::query()->findOrFail($batch->business_id), fn ($q) => $q->where(fn ($w) => $w->where('l.asset_id', $batch->unit->asset_id)->orWhere(fn ($h) => $h->whereNull('l.asset_id')->whereNull('l.operation_id')->where('v.asset_id', $batch->unit->asset_id)))->whereNull('l.operation_id'));
    }
}
