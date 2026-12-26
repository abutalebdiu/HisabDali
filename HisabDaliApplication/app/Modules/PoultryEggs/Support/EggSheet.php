<?php

namespace App\Modules\PoultryEggs\Support;

use App\Models\Business;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\Livestock\Support\Records;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M57.04 Eggs picked up on one day, flock by flock, in the morning and in the
 * evening (who picks up once writes one of the two). Every number is one
 * record 'eggs' of the engine (Livestock\Support\Records); nothing is kept
 * here.
 *
 *  - save() writes only what was changed: the old record is cancelled and a
 *    new one written in one transaction, so eggs are never added up twice.
 *  - The page tells which record it showed (seen). When somebody else wrote
 *    in between, only fields the person did not touch are let be.
 *  - Lock order: the units of the flocks in the order of their ids.
 *
 * Added by hand (batch 35).
 */
final class EggSheet
{
    public const TIMES = Records::EGG_TIMES;

    /**
     * Flocks that may lay and were there on that day, and those with eggs written on it.
     *
     * @return Collection<string, object{batch: LivestockBatch, name: string, times: array<string, ?LivestockRecord>, others: Collection<int, LivestockRecord>, good: int, broken: int, birds: int, share: ?string, line: list<array{day: string, good: ?int, share: ?float}>, wait: ?string, open: bool}>
     */
    public static function rows(Business $business, string $day): Collection
    {
        $first = CarbonImmutable::parse($day)->subDays((int) EggSettings::get('line_days') - 1)->toDateString();
        $flocks = Flocks::all($business)->keyBy(fn (LivestockBatch $b) => (string) $b->getKey());
        $records = self::records($business, $first, $day)->groupBy('livestock_batch_id');
        $layers = Flocks::layers($business)->map(fn (LivestockBatch $b) => (string) $b->getKey())->all();
        $shown = $flocks->filter(fn (LivestockBatch $b, string $id) => (in_array($id, $layers, true) && $b->operation->starts_on->toDateString() <= $day) || ($records[$id] ?? collect())->contains(fn (LivestockRecord $r) => $r->done_on->toDateString() === $day))
            ->sortBy(fn (LivestockBatch $b) => $b->operation->starts_on->toDateString().$b->created_at);
        $birds = HeadDays::of($shown->keys()->all(), $first, $day);
        $waits = Records::waitingMany($shown->map(fn (LivestockBatch $b) => (string) $b->livestock_unit_id)->unique()->values()->all(), $day);

        return $shown->map(function (LivestockBatch $batch, string $id) use ($records, $birds, $waits, $day) {
            $mine = $records[$id] ?? collect();
            $today = $mine->filter(fn (LivestockRecord $r) => $r->done_on->toDateString() === $day);
            $of = fn (string $time) => $today->last(fn (LivestockRecord $r) => $r->detail('time') === $time);
            [$good, $broken] = [(int) $today->sum('qty'), (int) $today->sum(fn (LivestockRecord $r) => (int) $r->detail('broken', 0))];

            return (object) [
                'batch' => $batch, 'name' => Flocks::name($batch), 'times' => array_combine(self::TIMES, array_map($of, self::TIMES)), 'others' => $today->filter(fn (LivestockRecord $r) => $r->detail('time') === null)->values(),
                'good' => $good, 'broken' => $broken, 'birds' => $birds[$id][$day] ?? 0, 'share' => $today->isEmpty() ? null : EggWords::share($good + $broken, $birds[$id][$day] ?? 0),
                'line' => self::line($mine, $birds[$id] ?? []), 'wait' => $waits['b-'.$id]['eggs']['until'] ?? null, 'open' => $batch->isRunning(),
            ];
        });
    }

    /**
     * The last days of one flock; null where nothing was written.
     *
     * @param  Collection<int, LivestockRecord>  $records
     * @param  array<string, int>  $birds  by day
     * @return list<array{day: string, good: ?int, share: ?float}>
     */
    public static function line(Collection $records, array $birds): array
    {
        $byDay = $records->groupBy(fn (LivestockRecord $r) => $r->done_on->toDateString());
        $out = [];

        foreach ($birds as $day => $n) {
            $mine = $byDay[$day] ?? null;
            $laid = $mine === null ? 0 : (int) $mine->sum('qty') + (int) $mine->sum(fn (LivestockRecord $r) => (int) $r->detail('broken', 0));
            $out[] = ['day' => $day, 'good' => $mine === null ? null : (int) $mine->sum('qty'), 'share' => $mine === null || $n < 1 ? null : round($laid * 100 / $n, 1)];
        }

        return $out;
    }

    /** Standing records of eggs of these days, in the order they were written. @return Collection<int, LivestockRecord> */
    public static function records(Business $business, string $from, string $to, ?string $batchId = null): Collection
    {
        return LivestockRecord::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->standing()->where('kind', 'eggs')->whereNotNull('livestock_batch_id')->whereBetween('done_on', [$from, $to])
            ->when($batchId !== null, fn ($q) => $q->where('livestock_batch_id', $batchId))->orderBy('done_on')->orderBy('created_at')->get();
    }

    /**
     * $rows: batch id => morning|evening => good (null: left empty), broken, small, seen (id of the record the page showed, or '').
     *
     * @param  array<string, array<string, array{good: ?int, broken: int, small: int, seen: string}>>  $rows
     * @param  bool  $all  may change what others wrote (agri.livestock.record.cancel)
     * @return int how many numbers were written, changed or taken away
     *
     * @throws PoultryException day, changed, not_yours, small
     * @throws LivestockException
     */
    public static function save(Business $business, string $day, array $rows, ?string $userId, bool $all = true): int
    {
        if ($day > EggSettings::today() || $day < self::firstDay()) {
            throw new PoultryException('poultry_eggs.errors.day', [], 'day');
        }

        return DB::transaction(function () use ($business, $day, $rows, $userId, $all) {
            $flocks = collect(array_keys($rows))->map(fn (string $id) => Flocks::find($business, $id))->sortBy(fn (LivestockBatch $b) => $b->livestock_unit_id.$b->getKey());
            $flocks->each(fn (LivestockBatch $b) => Heads::lock($b->unit));
            $now = self::records($business, $day, $day)->filter(fn (LivestockRecord $r) => $r->detail('time') !== null)->keyBy(fn (LivestockRecord $r) => $r->livestock_batch_id.'|'.$r->detail('time'));
            $n = 0;

            foreach ($flocks as $flock) {
                $id = (string) $flock->getKey();

                foreach (array_intersect_key($rows[$id], array_flip(self::TIMES)) as $time => $row) {
                    $n += self::one($flock, $day, $time, $row, $now[$id.'|'.$time] ?? null, $userId, $all) ? 1 : 0;
                }
            }

            return $n;
        });
    }

    /** The oldest day the sheet still writes. */
    public static function firstDay(): string
    {
        return CarbonImmutable::parse(EggSettings::today())->subDays((int) EggSettings::get('back_days'))->toDateString();
    }

    // ------------------------------------------------------------------ steps

    /** @param array{good: ?int, broken: int, small: int, seen: string} $row */
    private static function one(LivestockBatch $flock, string $day, string $time, array $row, ?LivestockRecord $there, ?string $userId, bool $all): bool
    {
        $typed = $row['good'] === null && $row['broken'] === 0 && $row['small'] === 0 ? null : [(int) $row['good'], $row['broken'], $row['small']];

        if ($typed === self::said($there)) {
            return false;
        }

        if ($row['seen'] !== (string) $there?->getKey()) {
            // Somebody else wrote in between. What this person did not touch stays as it is now.
            $shown = $row['seen'] === '' ? null : LivestockRecord::query()->withoutGlobalScope('business')->where('livestock_batch_id', $flock->getKey())->find($row['seen']);

            if ($typed === self::said($shown)) {
                return false;
            }

            throw new PoultryException('poultry_eggs.errors.changed', ['name' => Flocks::name($flock)], 'rows.'.$flock->getKey().'.'.$time.'.loose');
        }

        if ($typed !== null && $typed[2] > $typed[0]) {
            throw new PoultryException('poultry_eggs.errors.small', [], 'rows.'.$flock->getKey().'.'.$time.'.small');
        }

        if ($there !== null && ! $all && (string) $there->created_by !== (string) $userId) {
            throw new PoultryException('poultry_eggs.errors.not_yours', ['name' => Flocks::name($flock), 'n' => Display::number((int) $there->qty)], 'rows.'.$flock->getKey().'.'.$time.'.loose');
        }
        if ($there !== null) {
            Records::cancel($there, (string) __('poultry_eggs.fixed_here', [], 'bn'), $userId);
        }
        if ($typed !== null) {
            Records::write($flock->unit, $flock, 'eggs', ['form_key' => (string) Str::uuid(), 'done_on' => $day, 'qty' => $typed[0], 'broken' => $typed[1], 'small' => $typed[2], 'time' => $time], $userId);
        }

        return true;
    }

    /** @return array{0: int, 1: int, 2: int}|null */
    private static function said(?LivestockRecord $record): ?array
    {
        return $record === null ? null : [(int) $record->qty, (int) $record->detail('broken', 0), (int) $record->detail('small', 0)];
    }
}
