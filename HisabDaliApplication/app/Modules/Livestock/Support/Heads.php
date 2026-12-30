<?php

namespace App\Modules\Livestock\Support;

use App\Models\Asset;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockBatchKind;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M30.02 How many are alive, and every change of it. The number is always
 * the sum of the rows of livestock_records that stand, and it is not below
 * zero on any day. An animal is one head on its own; in a group or pond the
 * heads are in a batch (or cycle). Every change holds the row of the unit,
 * so two people cannot take the same bird. When an animal is gone its asset
 * is closed (sold, or given up), and opened again when that is taken back.
 *
 * For the pages of buying and selling (LivestockBooks): write the voucher
 * first (an animal that is gone takes no voucher any more), then
 *
 *     $id = Heads::take($unitOrBatch, 12, 'sold', '2026-12-30', $userId, ['kg' => 24.5, 'owner' => 'livestock_books']);
 *     $id = Heads::put($batch, 500, 'bought', '2026-12-30', $userId, ['kind_name' => 'রুই', 'kg' => 10, 'owner' => 'livestock_books']);
 *     Heads::giveBack($id, $reason, $userId);     // of take and of put
 *     Heads::of($unitOrBatch)->alive;
 *
 * Added by hand (batch 25).
 */
final class Heads
{
    public const IN = ['bought', 'had', 'born'];

    public const OUT = ['sold', 'given', 'home', 'other'];

    /** Fish taken from one pond to another (batch 47): out of one cycle, into the other; only FishCycles\Support\Moves writes it. */
    public const MOVED = 'moved';

    public static function of(LivestockUnit|LivestockBatch $of): HeadCount
    {
        $unit = $of instanceof LivestockUnit ? $of : null;

        return self::many($unit !== null ? 'livestock_unit_id' : 'livestock_batch_id', [(string) $of->getKey()])[(string) $of->getKey()] ?? new HeadCount;
    }

    /**
     * The numbers of many units or batches in one query.
     *
     * @param  'livestock_unit_id'|'livestock_batch_id'  $by
     * @param  list<string>  $ids
     * @return array<string, HeadCount> only those with rows
     */
    public static function many(string $by, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $out = [];
        $rows = DB::table('livestock_records as r')->join('livestock_units as u', 'u.id', '=', 'r.livestock_unit_id')->whereIn('r.'.$by, $ids)->whereNull('r.cancelled_at')->whereIn('r.kind', ['in', 'out', 'death', 'birth', 'count'])
            ->groupBy('r.'.$by, 'r.livestock_batch_kind_id', 'r.kind', 'r.why', 'u.form')->selectRaw('r.'.$by.' as id, r.livestock_batch_kind_id as kind_id, r.kind, r.why, u.form, sum(r.heads)::bigint as heads')->get();

        foreach ($rows->groupBy('id') as $id => $mine) {
            $sum = fn (string $kind, ?string $why = null) => (int) $mine->where('kind', $kind)->when($why !== null, fn ($c) => $c->where('why', $why))->sum('heads');
            $out[(string) $id] = new HeadCount(
                alive: (int) $mine->sum('heads'), in: $sum('in') + $sum('birth'), dead: -$sum('death'), sold: -$sum('out', 'sold'), given: -$sum('out', 'given'), home: -$sum('out', 'home'), other: -$sum('out', 'other'),
                counted: $sum('count'), estimated: $mine->first()->form === LivestockUnit::POND, kinds: $mine->groupBy(fn ($r) => (string) $r->kind_id)->map(fn ($c) => (int) $c->sum('heads'))->all(),
            );
        }

        return $out;
    }

    /**
     * Heads go: sold, given (a gift), home (eaten), other. $more: kind_id or
     * kind_name (the kind of fish), kg (together), note, owner (the module
     * whose page made it: then only that page takes it back), form_key.
     * Of fish nobody counted, 0 heads with kg is fine.
     *
     * @param  array{kind_id?: ?string, kind_name?: ?string, kg?: string|float|null, note?: ?string, owner?: ?string, form_key?: ?string, line_no?: int}  $more
     * @return string id of the row, for giveBack()
     *
     * @throws LivestockException batch_needed, batch_closed, day_future, day_before, too_many, gone, heads, kind
     */
    public static function take(LivestockUnit|LivestockBatch $from, int $heads, string $why, string $day, ?string $userId, array $more = []): string
    {
        in_array($why, [...self::OUT, self::MOVED], true) || throw new \InvalidArgumentException("No such reason: {$why}");

        return (string) self::move($from, LivestockRecord::OUT, $why, -$heads, $day, $userId, $more)->getKey();
    }

    /**
     * Heads come: bought, had (there from before), born. Same $more as take();
     * a kind_name not there yet is added to the batch.
     *
     * @param  array<string, mixed>  $more
     * @return string id of the row, for giveBack()
     *
     * @throws LivestockException as take(), and animal_one
     */
    public static function put(LivestockUnit|LivestockBatch $to, int $heads, string $why, string $day, ?string $userId, array $more = []): string
    {
        in_array($why, [...self::IN, self::MOVED], true) || throw new \InvalidArgumentException("No such reason: {$why}");

        return (string) self::move($to, LivestockRecord::IN, $why, $heads, $day, $userId, $more)->getKey();
    }

    /**
     * Take back a take() or a put() (the sale or the purchase was wrong). Twice is once.
     *
     * @throws LivestockException batch_closed, too_many
     */
    public static function giveBack(string $recordId, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($recordId, $reason, $userId) {
            $row = LivestockRecord::query()->withoutGlobalScope('business')->whereIn('kind', [LivestockRecord::IN, LivestockRecord::OUT])->findOrFail($recordId);
            self::undo($row, $reason, $userId);
        });
    }

    /** They were counted: the difference is written, up or down. Nothing is written when the number was right. */
    public static function recount(LivestockBatch $batch, int $found, string $day, ?string $userId, array $more = []): ?LivestockRecord
    {
        return DB::transaction(function () use ($batch, $found, $day, $userId, $more) {
            self::lock($batch->unit);
            $kind = self::kind($batch, $more);
            $now = self::of($batch);
            $diff = $found - ($kind === null ? $now->alive : ($now->kinds[$kind] ?? 0));

            return $diff === 0 ? null : self::move($batch, LivestockRecord::COUNT, null, $diff, $day, $userId, ['kind_id' => $kind] + $more + ['details' => ['found' => $found]]);
        });
    }

    /** Rows with which the animal or batch began and that stand, oldest first. @return list<string> ids for giveBack() */
    public static function startOf(LivestockUnit|LivestockBatch $of): array
    {
        return LivestockRecord::query()->withoutGlobalScope('business')->standing()->where($of instanceof LivestockUnit ? 'livestock_unit_id' : 'livestock_batch_id', $of->getKey())->where('kind', LivestockRecord::IN)
            ->orderBy('created_at')->orderBy('line_no')->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    /**
     * Hold the unit; every change of its heads and records goes through here
     * first. The business before it (batch 35): every voucher takes that row
     * for its number, and so do the pages that sell eggs or take a flock in,
     * so two people at once wait for each other and never block each other.
     */
    public static function lock(LivestockUnit $unit): LivestockUnit
    {
        DB::table('businesses')->where('id', $unit->business_id)->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->value('id');

        return LivestockUnit::query()->withoutGlobalScope('business')->whereKey($unit->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * One row that changes the number. For Records (death, birth) and the methods above.
     *
     * @internal
     *
     * @param  array<string, mixed>  $more  as take(), and details
     */
    public static function move(LivestockUnit|LivestockBatch $of, string $kind, ?string $why, int $heads, string $day, ?string $userId, array $more = []): LivestockRecord
    {
        return DB::transaction(function () use ($of, $kind, $why, $heads, $day, $userId, $more) {
            $batch = $of instanceof LivestockBatch ? $of : null;
            $unit = self::lock($batch?->unit ?? $of);
            $kg = $more['kg'] ?? null;

            if (filled($more['form_key'] ?? null)) {
                $again = LivestockRecord::query()->withoutGlobalScope('business')->where('business_id', $unit->business_id)->where('form_key', $more['form_key'])->where('line_no', (int) ($more['line_no'] ?? 0))->first();

                if ($again !== null) {
                    return $again;
                }
            }
            if ($unit->isAnimal() ? $batch !== null : $batch === null) {
                throw new LivestockException('batch_needed', [], 'batch');
            }

            self::checkDay($unit, $batch, $day);

            if (abs($heads) > (int) LivestockSettings::get('heads_max') || ($heads === 0 && ! ($unit->isPond() && (float) $kg > 0) && $kind !== 'birth')) {
                throw new LivestockException('heads', [], 'heads');
            }

            if ($unit->isAnimal()) {
                $alive = self::of($unit)->alive;

                if ($heads < 0 && $alive < 1) {
                    throw new LivestockException('gone', [], 'heads');
                }
                if (abs($heads) > 1 || ($heads > 0 && $alive > 0)) {
                    throw new LivestockException('animal_one', [], 'heads');
                }
            }

            $kindId = $batch === null ? null : self::kind($batch, $more, $kind === LivestockRecord::IN);

            if ($heads < 0) {
                self::enough($unit, $batch, $kindId, $heads, $day);
            }

            $row = new LivestockRecord;
            $row->forceFill([
                'business_id' => $unit->business_id, 'livestock_unit_id' => $unit->getKey(), 'livestock_batch_id' => $batch?->getKey(), 'livestock_batch_kind_id' => $kindId, 'kind' => $kind, 'why' => $why, 'done_on' => $day, 'heads' => $heads,
                'qty' => filled($kg) && (float) $kg > 0 ? $kg : null, 'unit' => filled($kg) && (float) $kg > 0 ? 'kg' : null,
                'details' => array_filter(($more['details'] ?? []) + ['note' => ($more['note'] ?? '') ?: null, 'owner' => $more['owner'] ?? null], fn ($v) => $v !== null),
                'form_key' => ($more['form_key'] ?? null) ?: (string) Str::uuid(), 'line_no' => (int) ($more['line_no'] ?? 0), 'created_by' => $userId,
            ])->save();
            $row->setRelation('unitRow', $unit)->setRelation('batch', $batch);

            if ($unit->isAnimal()) {
                $heads < 0 ? self::gone($unit, $why, $day) : self::back($unit);
            }

            Audit::record('agri.livestock.unit.heads', $row, summary: self::said($kind.($why !== null ? '_'.$why : ''), $unit, $batch, abs($heads)), meta: array_filter(['day' => $day, 'heads' => $heads, 'why' => $why]), business: (string) $unit->business_id);

            return $row;
        });
    }

    /** Cancel a row that carries heads. @internal */
    public static function undo(LivestockRecord $record, string $reason, ?string $userId): LivestockRecord
    {
        return DB::transaction(function () use ($record, $reason, $userId) {
            $unit = self::lock($record->unitRow);
            $row = LivestockRecord::query()->withoutGlobalScope('business')->whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if ($row->isCancelled()) {
                return $row;
            }

            $batch = $row->batch;

            if ($batch !== null && ! $batch->runsNow()) {
                throw new LivestockException('batch_closed', ['batch' => $batch->label()], 'reason');
            }
            if ($row->heads > 0) {
                self::enough($unit, $batch, $row->livestock_batch_kind_id, -$row->heads, $row->done_on->toDateString());
            }
            if ($row->heads < 0 && $unit->isAnimal() && self::of($unit)->alive > 0) {
                throw new LivestockException('animal_one', [], 'reason');
            }

            $row->forceFill(['cancelled_at' => now(), 'cancelled_by' => $userId, 'cancel_reason' => mb_substr($reason, 0, 200)])->save();

            if ($unit->isAnimal() && $row->heads !== 0) {
                $row->heads > 0 ? self::gone($unit, null, LivestockSettings::today()) : self::back($unit);
            }

            Audit::record('agri.livestock.unit.heads_back', $row, summary: self::said('back', $unit, $batch, abs($row->heads)), meta: ['reason' => $reason, 'heads' => -$row->heads], business: (string) $unit->business_id);
            $record->setRawAttributes($row->getAttributes(), true);

            return $row;
        });
    }

    /** @throws LivestockException day_future, day_before, batch_closed */
    public static function checkDay(LivestockUnit $unit, ?LivestockBatch $batch, string $day): void
    {
        if ($day > LivestockSettings::today()) {
            throw new LivestockException('day_future', [], 'done_on');
        }

        if ($batch !== null && ! $batch->runsNow()) {
            throw new LivestockException('batch_closed', ['batch' => $batch->label()], 'batch');
        }

        // A pond may be made ready before its first fish.
        $from = $batch !== null ? $batch->operation->starts_on->toDateString() : ($unit->isAnimal() ? $unit->got_on->toDateString() : null);

        if ($from !== null && $day < $from) {
            throw new LivestockException('day_before', ['day' => Display::date(\Carbon\CarbonImmutable::parse($from))], 'done_on');
        }
    }

    /** One spelling of the name of a kind. */
    public static function nameKey(string $name): string
    {
        return mb_substr(preg_replace('/\s+/u', '', mb_strtolower((string) BanglaInput::text($name))) ?? '', 0, 60);
    }

    // ------------------------------------------------------------------ steps

    /** The kind of fish of $more, by id or by name. @param array<string, mixed> $more */
    private static function kind(LivestockBatch $batch, array $more, bool $add = false): ?string
    {
        $kinds = LivestockBatchKind::query()->withoutGlobalScope('business')->where('livestock_batch_id', $batch->getKey())->get();

        if (filled($more['kind_id'] ?? null)) {
            return (string) ($kinds->firstWhere('id', $more['kind_id']) ?? throw new LivestockException('kind', [], 'kind_id'))->getKey();
        }

        $name = trim((string) ($more['kind_name'] ?? ''));

        if ($name === '') {
            // With one kind only there is nothing to ask.
            return $kinds->count() === 1 ? (string) $kinds->first()->getKey() : null;
        }

        $kind = $kinds->firstWhere('name_key', self::nameKey($name));

        if ($kind === null && ! $add) {
            throw new LivestockException('kind', [], 'kind_id');
        }
        if ($kind === null) {
            $kind = new LivestockBatchKind;
            $kind->forceFill(['business_id' => $batch->business_id, 'livestock_batch_id' => $batch->getKey(), 'name' => mb_substr($name, 0, 60), 'name_key' => self::nameKey($name), 'sort' => $kinds->count()])->save();
        }

        return (string) $kind->getKey();
    }

    /** Would the number fall below zero on this day or on any later one? */
    private static function enough(LivestockUnit $unit, ?LivestockBatch $batch, ?string $kindId, int $change, string $day): void
    {
        $there = function (?string $kindId) use ($unit, $batch, $day): int {
            $days = DB::table('livestock_records')->whereNull('cancelled_at')->where('heads', '!=', 0)->where('livestock_unit_id', $unit->getKey())->when($batch !== null, fn ($q) => $q->where('livestock_batch_id', $batch->getKey()))
                ->when($kindId !== null, fn ($q) => $q->where('livestock_batch_kind_id', $kindId))->groupBy('done_on')->orderBy('done_on')->selectRaw('done_on, sum(heads)::bigint as heads')->get();
            $sum = 0;
            $least = null;

            foreach ($days as $d) {
                if (substr((string) $d->done_on, 0, 10) > $day) {
                    $least = min($least ?? $sum, $sum);
                }

                $sum += (int) $d->heads;
            }

            return min($least ?? $sum, $sum);
        };

        foreach ($kindId === null ? [null] : [null, $kindId] as $of) {
            $have = $there($of);

            if ($have + $change < 0) {
                throw new LivestockException($unit->isPond() ? 'too_many_fish' : 'too_many', ['n' => Display::number(max(0, $have))], 'heads');
            }
        }
    }

    /** The animal is not there any more: no reminders, and its asset is closed. */
    private static function gone(LivestockUnit $unit, ?string $why, string $day): void
    {
        Care::close($unit);
        $asset = Asset::query()->withoutGlobalScope('business')->findOrFail($unit->asset_id);

        if (! $asset->isActive()) {
            return;
        }

        [$status, $words] = match ($why) {
            'sold' => [Asset::SOLD, 'sold'],
            null => [Asset::ARCHIVED, 'wrong'],
            default => [Asset::RETIRED, $why],
        };

        self::register(fn () => AssetRegister::changeStatus($asset, $status, (string) __('livestock.closed.'.$words, [], 'bn'), $day));
    }

    private static function back(LivestockUnit $unit): void
    {
        $asset = Asset::query()->withoutGlobalScope('business')->findOrFail($unit->asset_id);
        self::register(fn () => AssetRegister::restore($asset));
        Care::open($unit);
    }

    private static function register(\Closure $do): void
    {
        try {
            $do();
        } catch (AssetRuleException $e) {
            throw new LivestockException('asset', ['why' => $e->getMessage()], 'reason');
        }
    }

    private static function said(string $what, LivestockUnit $unit, ?LivestockBatch $batch, int $n): string
    {
        return (string) __('livestock.audit.'.$what, ['who' => ($batch ?? $unit)->label(), 'n' => $n], 'bn');
    }
}
