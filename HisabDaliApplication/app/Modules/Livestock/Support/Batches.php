<?php

namespace App\Modules\Livestock\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Operations\Support\Operations;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * M30.02 Batches of a group (operation flock) and cycles of a pond
 * (operation fish_cycle): the only writer of livestock_batches. Added by
 * hand (batch 25).
 */
final class Batches
{
    /**
     * $data: form_key, title, starts_on, breed, age_days, source, why
     * (bought|had|born), rows (list of name (kind of fish, may be empty for
     * birds), heads, kg), note, owner (as Heads::take: the rows are then taken
     * back only from the page that made them).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws LivestockException animal, pond_running, day_future, kind_twice, and those of Heads::put
     */
    public static function open(LivestockUnit $unit, array $data, ?string $userId): LivestockBatch
    {
        return DB::transaction(function () use ($unit, $data, $userId) {
            $row = Heads::lock($unit)->load('asset');
            $again = LivestockBatch::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again->load(['operation', 'unit.asset']);
            }
            if ($row->isAnimal() || ! $row->asset->isActive()) {
                throw new LivestockException('animal', [], 'title');
            }
            if ($data['starts_on'] > LivestockSettings::today()) {
                throw new LivestockException('day_future', [], 'starts_on');
            }
            if ($row->isPond() && self::ranLater($row, (string) $data['starts_on'])) {
                throw new LivestockException('pond_running', [], 'starts_on');
            }

            $rows = array_values((array) $data['rows']);
            $names = array_map(fn (array $r) => Heads::nameKey((string) ($r['name'] ?? '')), $rows);

            if (count($names) !== count(array_unique($names))) {
                throw new LivestockException('kind_twice', [], 'rows');
            }

            $operation = Operations::create(Business::query()->findOrFail($row->business_id), $row->isPond() ? Operation::FISH_CYCLE : Operation::FLOCK, ['title' => $data['title'], 'starts_on' => $data['starts_on'], 'asset_id' => $row->asset_id], $userId);
            $batch = new LivestockBatch;

            try {
                DB::transaction(fn () => $batch->forceFill(['business_id' => $row->business_id, 'livestock_unit_id' => $row->getKey(), 'operation_id' => $operation->getKey(), 'form_key' => $data['form_key'], 'breed' => ($data['breed'] ?? null) ?: null,
                    'age_days' => $data['age_days'] ?? null, 'source' => ($data['source'] ?? null) ?: null, 'running_pond_id' => $row->isPond() ? $row->getKey() : null, 'created_by' => $userId])->save());
            } catch (UniqueConstraintViolationException) {
                throw new LivestockException('pond_running', [], 'title');
            }

            $batch->setRelation('unit', $row)->setRelation('operation', $operation);
            Audit::record('agri.livestock.unit.batch_opened', $batch, summary: self::said('batch_opened', $batch), business: (string) $row->business_id);

            foreach ($rows as $r) {
                Heads::put($batch, (int) $r['heads'], (string) $data['why'], (string) $data['starts_on'], $userId, ['kind_name' => $r['name'] ?? null, 'kg' => $r['kg'] ?? null, 'owner' => $data['owner'] ?? null, 'note' => $data['note'] ?? null]);
            }

            return $batch;
        });
    }

    /** Title and what is known of the birds or fish. @param array<string, mixed> $data title, breed, age_days, source */
    public static function update(LivestockBatch $batch, array $data): void
    {
        DB::transaction(function () use ($batch, $data) {
            Heads::lock($batch->unit);
            $batch->operation->forceFill(['title' => $data['title']])->save();
            $batch->forceFill(['breed' => ($data['breed'] ?? null) ?: null, 'age_days' => $data['age_days'] ?? null, 'source' => ($data['source'] ?? null) ?: null])->save();
            $changes = Audit::diff($batch->operation) + Audit::diff($batch);
            $changes === [] || Audit::record('agri.livestock.unit.batch_updated', $batch, summary: self::said('batch_updated', $batch), changes: $changes, business: (string) $batch->business_id);
        });
    }

    /**
     * The batch or cycle is over. Heads that are still there have to be said
     * away first (sold, dead) or are written off here with a reason (of fish:
     * those that were never caught).
     *
     * @throws LivestockException batch_closed, still_there, day_future, day_before
     */
    public static function finish(LivestockBatch $batch, string $on, ?string $leftReason, ?string $userId): void
    {
        DB::transaction(function () use ($batch, $on, $leftReason, $userId) {
            $unit = Heads::lock($batch->unit);
            Heads::checkDay($unit, $batch, $on);
            $last = LivestockRecord::query()->withoutGlobalScope('business')->standing()->where('livestock_batch_id', $batch->getKey())->max('done_on');

            if ($last !== null && substr((string) $last, 0, 10) > $on) {
                throw new LivestockException('later_records', ['day' => Display::date(\Carbon\CarbonImmutable::parse($last))], 'on');
            }

            $heads = Heads::of($batch);

            if ($heads->alive > 0 && blank($leftReason)) {
                throw new LivestockException('still_there', ['n' => Display::number($heads->alive)], 'left_reason');
            }

            if ($heads->alive > 0) {
                // Rows with a kind first; what is left without one last.
                foreach (collect($heads->kinds)->sortKeysDesc()->all() as $kindId => $n) {
                    $n > 0 && self::writeOff($batch, $n, $on, $kindId === '' ? null : (string) $kindId, (string) $leftReason, $userId);
                }
            }

            $batch->forceFill(['running_pond_id' => null])->save();
            Operations::transition($batch->operation, 'completed', $on);
            Care::close($batch);
        });
    }

    /**
     * It was not over after all: what finish() wrote off comes back.
     *
     * @throws LivestockException pond_running
     */
    public static function reopen(LivestockBatch $batch, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($batch, $reason, $userId) {
            $unit = Heads::lock($batch->unit);

            if ($batch->runsNow()) {
                return;
            }

            if ($unit->isPond()) {
                $busy = LivestockBatch::query()->withoutGlobalScope('business')->where('running_pond_id', $unit->getKey())->exists();

                if ($busy) {
                    throw new LivestockException('pond_running', [], 'reason');
                }

                $batch->forceFill(['running_pond_id' => $unit->getKey()])->save();
            }

            Operations::transition($batch->operation, 'active', null, $reason);
            LivestockRecord::query()->withoutGlobalScope('business')->standing()->where('livestock_batch_id', $batch->getKey())->where('kind', LivestockRecord::OUT)->where('details->finish', true)->get()
                ->each(fn (LivestockRecord $r) => Heads::undo($r, $reason, $userId));
            Care::open($batch);
        });
    }

    /**
     * Opened by mistake (batch 47, FishCycles): only when nothing written for
     * it stands any more. It then counts nowhere, and a pond is free again.
     *
     * @throws LivestockException has_records, batch_closed
     */
    public static function cancel(LivestockBatch $batch, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($batch, $reason) {
            Heads::lock($batch->unit);

            if (! $batch->runsNow()) {
                throw new LivestockException('batch_closed', ['batch' => $batch->label()], 'reason');
            }
            if (LivestockRecord::query()->withoutGlobalScope('business')->standing()->where('livestock_batch_id', $batch->getKey())->exists()) {
                throw new LivestockException('has_records', [], 'reason');
            }

            $batch->forceFill(['running_pond_id' => null])->save();
            Operations::transition($batch->operation, 'cancelled', null, $reason);
            Care::close($batch);
            Audit::record('agri.livestock.unit.batch_cancelled', $batch, summary: self::said('batch_cancelled', $batch), meta: ['reason' => $reason], business: (string) $batch->business_id);
        });
    }

    // ------------------------------------------------------------------ steps

    private static function writeOff(LivestockBatch $batch, int $n, string $on, ?string $kindId, string $reason, ?string $userId): void
    {
        // The sum of all may be smaller than the sum of the kinds (fish that died without a kind said).
        $n = min($n, Heads::of($batch)->alive);
        $n < 1 || Heads::move($batch, LivestockRecord::OUT, 'other', -$n, $on, $userId, ['kind_id' => $kindId, 'note' => mb_substr($reason, 0, 200), 'details' => ['finish' => true]]);
    }

    /** Did a cycle of this pond run on this day or start after it? */
    private static function ranLater(LivestockUnit $unit, string $day): bool
    {
        return LivestockBatch::query()->withoutGlobalScope('business')->where('livestock_unit_id', $unit->getKey())->whereHas('operation', fn ($q) => $q->withoutGlobalScope('business')->where('status', '!=', 'cancelled')->where(fn ($w) => $w->whereNull('ends_on')->orWhere('ends_on', '>', $day)))->exists();
    }

    private static function said(string $what, LivestockBatch $batch): string
    {
        return (string) __('livestock.audit.'.$what, ['who' => $batch->label()], 'bn');
    }
}
