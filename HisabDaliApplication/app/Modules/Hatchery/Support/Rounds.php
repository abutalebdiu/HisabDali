<?php

namespace App\Modules\Hatchery\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\Hatchery\Models\HatchBrood;
use App\Modules\Hatchery\Models\HatchRun;
use App\Modules\Operations\Support\Operations;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M85.05 The only writer of hatch_runs: a round of breeding from the day of
 * the pairing or the injection. No expected figures anywhere: how much came
 * out is written when it is there.
 *
 *  - Finished means that the work of the round is over, also with nothing;
 *    spawn and fry that are left stay on the list and can still be sold.
 *  - A round is called off only when no cost and no spawn stands on it.
 *  - Lock order: the business, then the round.
 *
 * Added by hand (batch 47).
 */
final class Rounds
{
    /**
     * $data: form_key, species, day, hatch_brood_id, females, males, brood_kg,
     * injection, by_whom, livestock_unit_id, place, hours, eggs_gram, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws HatchException species, brood, brood_few, day_ahead, day_before, pond
     */
    public static function open(Business $business, array $data, ?string $userId): HatchRun
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $again = self::query($business)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $brood = self::brood($business, $data);
            $species = HatchPlaces::words($data['species'] ?? null, 80) ?? $brood?->species ?? throw new HatchException('species', [], 'species');
            $day = HatchSettings::day((string) $data['day'], $brood?->since->toDateString());
            $operation = Operations::create($business, Operation::HATCH_RUN, ['title' => mb_substr((string) __('hatchery.round_title', ['species' => $species], 'bn'), 0, 100), 'planned_start_on' => $day], $userId);
            Operations::transition($operation, 'active', $day, system: true);
            $run = new HatchRun;
            $run->forceFill([
                'business_id' => $business->getKey(), 'operation_id' => $operation->getKey(), 'species' => $species, 'day' => $day, 'hatch_brood_id' => $brood?->getKey(), 'females' => ((int) ($data['females'] ?? 0)) ?: null, 'males' => ((int) ($data['males'] ?? 0)) ?: null,
                'form_key' => $data['form_key'], 'created_by' => $userId,
            ] + self::words($business, $data))->save();
            $run->setRelation('operation', $operation);
            Audit::record('agri.fishery.hatchery.round.opened', $run, summary: (string) __('hatchery.audit.round', ['code' => $operation->code, 'species' => $species], 'bn'), business: $business);

            return $run;
        });
    }

    /** What became known later: injection, by whom, tank, hours, eggs, weight, note. @param array<string, mixed> $data @throws HatchException run_gone, pond */
    public static function update(HatchRun $given, array $data): void
    {
        DB::transaction(function () use ($given, $data) {
            $run = self::lock($given);
            $run->state === HatchRun::CANCELLED && throw new HatchException('run_gone');
            $run->forceFill(self::words(Business::query()->findOrFail($run->business_id), $data))->save();
            Audit::record('agri.fishery.hatchery.round.updated', $run, summary: (string) __('hatchery.audit.round_updated', ['code' => $run->operation->code], 'bn'), business: (string) $run->business_id);
        });
    }

    /** The work of this round is over. @throws HatchException run_not_running, finish_note, day_ahead, day_before */
    public static function finish(HatchRun $given, string $day, ?string $note, ?string $userId): void
    {
        DB::transaction(function () use ($given, $day, $note) {
            $run = self::lock($given);
            $run->isRunning() || throw new HatchException('run_not_running');
            HatchSettings::day($day, $run->day->toDateString());
            $note = HatchPlaces::words($note, 200);
            // A round that gave nothing ends with a word why, so that it is not taken for one somebody forgot to write.
            $note === null && ! DB::table('hatch_lots')->where('hatch_run_id', $run->getKey())->whereNull('undone_at')->exists() && throw new HatchException('finish_note', [], 'finish_note');
            $run->forceFill(['state' => HatchRun::DONE, 'finished_on' => $day, 'finish_note' => $note])->save();
            Operations::transition($run->operation, 'completed', $day, system: true);
            Audit::record('agri.fishery.hatchery.round.finished', $run, summary: (string) __('hatchery.audit.round_finished', ['code' => $run->operation->code], 'bn'), business: (string) $run->business_id);
            $given->setRawAttributes($run->getAttributes(), true);
        });
    }

    /** Finished too early. @throws HatchException run_not_done */
    public static function reopen(HatchRun $given): void
    {
        DB::transaction(function () use ($given) {
            $run = self::lock($given);
            $run->state === HatchRun::DONE || throw new HatchException('run_not_done');
            $run->forceFill(['state' => HatchRun::RUNNING, 'finished_on' => null, 'finish_note' => null])->save();
            Operations::transition($run->operation, 'active', reason: (string) __('hatchery.reopened', [], 'bn'), system: true);
            Audit::record('agri.fishery.hatchery.round.reopened', $run, summary: (string) __('hatchery.audit.round_reopened', ['code' => $run->operation->code], 'bn'), business: (string) $run->business_id);
            $given->setRawAttributes($run->getAttributes(), true);
        });
    }

    /** Written by mistake: it never was. @throws HatchException run_gone, run_not_running, run_used */
    public static function cancel(HatchRun $given, string $reason): void
    {
        DB::transaction(function () use ($given, $reason) {
            $run = self::lock($given);
            $run->state === HatchRun::CANCELLED && throw new HatchException('run_gone', [], 'reason');
            $run->isRunning() || throw new HatchException('run_not_running', [], 'reason');
            $used = DB::table('hatch_lots')->where('hatch_run_id', $run->getKey())->whereNull('undone_at')->exists() || DB::table('hatch_costs')->where('hatch_run_id', $run->getKey())->whereNull('undone_at')->exists();
            $used && throw new HatchException('run_used', [], 'reason');
            $run->forceFill(['state' => HatchRun::CANCELLED, 'finished_on' => HatchSettings::today(), 'finish_note' => mb_substr($reason, 0, 200)])->save();
            Operations::transition($run->operation, 'cancelled', reason: mb_substr($reason, 0, 200), system: true);
            Audit::record('agri.fishery.hatchery.round.cancelled', $run, summary: (string) __('hatchery.audit.round_cancelled', ['code' => $run->operation->code, 'reason' => $reason], 'bn'), business: (string) $run->business_id);
            $given->setRawAttributes($run->getAttributes(), true);
        });
    }

    public static function lock(HatchRun $run): HatchRun
    {
        Business::query()->whereKey($run->business_id)->lockForUpdate()->first();

        return HatchRun::query()->withoutGlobalScope('business')->with('operation')->whereKey($run->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @return Builder<HatchRun> */
    public static function query(Business $business): Builder
    {
        return HatchRun::query()->withoutGlobalScope('business')->where('hatch_runs.business_id', $business->getKey());
    }

    /** One of this farm, or 404. */
    public static function find(Business $business, mixed $id): HatchRun
    {
        abort_unless(is_string($id) && Str::isUuid($id), 404);

        return self::query($business)->with(['operation', 'brood', 'pond.asset', 'creator:id,name'])->findOrFail($id);
    }

    /** Species he wrote before, and those of his brood fish. @return list<string> */
    public static function species(Business $business): array
    {
        return DB::table('hatch_runs')->where('business_id', $business->getKey())->select('species')->union(DB::table('hatch_broods')->where('business_id', $business->getKey())->select('species'))->orderBy('species')->limit(50)->pluck('species')->all();
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @throws HatchException brood, brood_few */
    private static function brood(Business $business, array $data): ?HatchBrood
    {
        if (blank($data['hatch_brood_id'] ?? null)) {
            return null;
        }

        $brood = (Str::isUuid($data['hatch_brood_id']) ? Broods::query($business)->where('state', HatchBrood::HERE)->find($data['hatch_brood_id']) : null) ?? throw new HatchException('brood', [], 'hatch_brood_id');
        $have = Broods::heads($brood);

        foreach (['females', 'males'] as $sex) {
            (int) ($data[$sex] ?? 0) > $have[$sex] && throw new HatchException('brood_few', ['have' => HatchWords::heads($have)], $sex);
        }

        return $brood;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(Business $business, array $data): array
    {
        return [
            'brood_kg' => ($data['brood_kg'] ?? null) ?: null, 'injection' => HatchPlaces::words($data['injection'] ?? null, 200), 'by_whom' => HatchPlaces::words($data['by_whom'] ?? null, 100), 'hours' => ($data['hours'] ?? null) ?: null,
            'eggs_gram' => ((int) ($data['eggs_gram'] ?? 0)) ?: null, 'note' => HatchPlaces::words($data['note'] ?? null, 300),
        ] + HatchPlaces::of($business, $data);
    }
}
