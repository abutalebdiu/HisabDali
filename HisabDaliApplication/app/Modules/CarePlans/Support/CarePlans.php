<?php

namespace App\Modules\CarePlans\Support;

use App\Models\Business;
use App\Modules\CarePlans\Models\CarePlan;
use App\Modules\CarePlans\Models\CarePlanStep;
use App\Modules\CarePlans\Models\CareTask;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Heads;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M57.03, M58.04 Plans of vaccines and medicine of a farm, and putting one on
 * a flock or a cow. The only writer of care_plans and care_plan_steps; the
 * days themselves are CareTasks'. A changed plan holds for the flocks that
 * begin after it: days that stand already stay as they are.
 *
 *     CarePlans::start($batch, $planId, $userId);   // null: the usual plan of this kind, when the farm has set one; NONE: no plan
 *     CarePlans::options($business, 'broiler');     // id => name; 'flock' gives the plans of all birds
 *
 * Nothing here proposes a medicine or an amount: drafts (CareDrafts) carry
 * their source and are saved only by the farmer. Added by hand (batch 35).
 */
final class CarePlans
{
    /** "No plan", where the farmer has chosen so. */
    public const NONE = 'none';

    /** @return array<string, string> id => name, the usual one first */
    public static function options(Business $b, string $for): array
    {
        $flock = $for === 'flock';

        return CarePlan::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())
            ->when($flock, fn ($q) => $q->whereNotIn('used_for', CarePlan::ANIMAL), fn ($q) => $q->whereIn('used_for', in_array($for, CarePlan::ANIMAL, true) ? [$for] : [$for, 'other']))
            ->orderByRaw($flock ? 'used_for, is_usual desc, name' : 'is_usual desc, name')->get(['id', 'name', 'used_for'])
            ->mapWithKeys(fn (CarePlan $p) => [(string) $p->getKey() => $p->name.($flock ? ' ('.__('care_plans.options.used_for.'.$p->used_for).')' : '')])->all();
    }

    /** The plan a flock or animal of this kind gets when nobody chooses. */
    public static function usual(string $businessId, string $for): ?CarePlan
    {
        return CarePlan::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('used_for', $for)->where('is_usual', true)->first();
    }

    /** broiler, layer, ... of a flock; cow or calf of an animal. */
    public static function kindOf(LivestockUnit|LivestockBatch $of): string
    {
        if ($of instanceof LivestockBatch) {
            $use = Flocks::use($of->loadMissing(['unit', 'flock']));

            return in_array($use, CarePlan::FOR, true) ? $use : 'other';
        }

        return Cows::group($of->loadMissing(['asset', 'dairy'])) === 'calf' ? 'calf' : 'cow';
    }

    /**
     * Name, kind of flock, words, and the lines in their order.
     *
     * @param  array<string, mixed>  $data  name, used_for, is_usual, source, steps [kind, name, at_age, at_unit, every, every_unit, how, remind_days, note]
     *
     * @throws CareException plans_max, no_steps
     */
    public static function save(Business $b, ?CarePlan $plan, array $data, ?string $userId): CarePlan
    {
        return DB::transaction(function () use ($b, $plan, $data, $userId) {
            // One form after the other: the usual plan of a kind is only one.
            DB::table('businesses')->where('id', $b->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
            $steps = array_values(array_filter((array) ($data['steps'] ?? []), fn ($s) => filled($s['name'] ?? null)));

            if ($steps === []) {
                throw new CareException('no_steps', [], 'steps');
            }
            if ($plan === null && CarePlan::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->count() >= (int) CareSettings::get('plans_max')) {
                throw new CareException('plans_max', [], 'name');
            }

            $new = $plan === null;
            $plan ??= (new CarePlan)->forceFill(['business_id' => $b->getKey(), 'created_by' => $userId]);
            $usual = (bool) ($data['is_usual'] ?? false);
            $usual && CarePlan::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('used_for', $data['used_for'])->when(! $new, fn ($q) => $q->whereKeyNot($plan->getKey()))->update(['is_usual' => false]);
            $plan->forceFill(['name' => $data['name'], 'used_for' => $data['used_for'], 'is_usual' => $usual, 'source' => ($data['source'] ?? null) ?: null])->save();
            self::steps($plan, $steps);
            Audit::record($new ? 'agri.livestock.plan.created' : 'agri.livestock.plan.updated', $plan, summary: (string) __('care_plans.audit.'.($new ? 'created' : 'updated'), ['name' => $plan->name], 'bn'), meta: ['steps' => count($steps)], business: (string) $b->getKey());

            return $plan->load('steps');
        });
    }

    /** The plan goes; days that were made from it stay. */
    public static function remove(CarePlan $plan): void
    {
        DB::transaction(function () use ($plan) {
            Audit::record('agri.livestock.plan.deleted', $plan, summary: (string) __('care_plans.audit.deleted', ['name' => $plan->name], 'bn'), business: (string) $plan->business_id);
            $plan->delete();
        });
    }

    /**
     * Put a plan on a flock or an animal: a day for each line that is still to
     * come. Twice does nothing the second time.
     *
     * Of a flock: the day it came and its age. Of an animal: the last time the
     * same was given, else its birthday, else today, never a day that is over.
     *
     * @param  string|null  $from  the first day that is written; today when it is null (older ones are taken as given)
     * @param  array<string, ?string>|null  $days  line id => first day as the farmer said it; null leaves that line out
     *
     * @throws CareException plan
     */
    public static function start(LivestockUnit|LivestockBatch $of, ?string $planId, ?string $userId, ?string $from = null, ?array $days = null): void
    {
        if ($planId === self::NONE) {
            return;
        }

        $plan = blank($planId) ? self::usual((string) $of->business_id, self::kindOf($of)) : CarePlan::query()->withoutGlobalScope('business')->where('business_id', $of->business_id)->find(\Illuminate\Support\Str::isUuid($planId) ? $planId : null);

        if ($plan === null) {
            blank($planId) || throw new CareException('plan', [], 'plan');

            return;
        }

        DB::transaction(function () use ($of, $plan, $userId, $from, $days) {
            $batch = $of instanceof LivestockBatch ? $of : null;
            $unit = Heads::lock($batch?->unit ?? $of);
            $have = CareTask::query()->withoutGlobalScope('business')->where('livestock_unit_id', $unit->getKey())->where('livestock_batch_id', $batch?->getKey())->where('care_plan_id', $plan->getKey())->where('state', '!=', CareTask::DROPPED)->pluck('care_plan_step_id')->map(fn ($id) => (string) $id)->all();
            $first = self::firstDays($of, $plan, $from);

            foreach ($plan->steps as $step) {
                $id = (string) $step->getKey();
                $day = $days === null ? ($first[$id] ?? null) : ($days[$id] ?? null);

                if ($day === null || in_array($id, $have, true)) {
                    continue;
                }

                CareTasks::make($unit, $batch, [
                    'care_plan_id' => $plan->getKey(), 'care_plan_step_id' => $id, 'kind' => $step->kind, 'name' => $step->name, 'how' => $step->how, 'note' => $step->note, 'due_on' => $day, 'every' => $step->every, 'every_unit' => $step->every_unit, 'remind_days' => $step->remind_days,
                ], $userId);
            }

            Audit::record('agri.livestock.plan.started', $batch ?? $unit, summary: (string) __('care_plans.audit.started', ['name' => $plan->name, 'who' => ($batch?->loadMissing('operation') ?? $unit->loadMissing('asset'))->label()], 'bn'), business: (string) $of->business_id);
        });
    }

    /**
     * The first day of each line for this flock or animal, or null when it is
     * over (once only, at an age that is behind).
     *
     * @return array<string, ?string> line id => Y-m-d
     */
    public static function firstDays(LivestockUnit|LivestockBatch $of, CarePlan $plan, ?string $from = null): array
    {
        $today = CareSettings::today();
        $from ??= $today;
        $batch = $of instanceof LivestockBatch ? $of->loadMissing('operation') : null;
        $born = $batch !== null ? $batch->operation->starts_on->subDays(max(0, (int) ($batch->age_days ?? 1) - 1))->toDateString() : $of->born_on?->toDateString();
        $given = $batch !== null ? collect() : self::lastGiven($of);
        $out = [];

        foreach ($plan->steps as $step) {
            // Day 5 of life is four days after day 1; five weeks or months are counted full.
            $due = $step->at_age === null || $born === null ? null : CareWords::after($born, $step->at_unit === 'day' ? max(0, $step->at_age - 1) : $step->at_age, $step->at_unit);
            $last = $given[$step->kind.'|'.CareWords::key($step->name)] ?? null;

            if ($last !== null) {
                $due = $step->every === null ? null : CareWords::after($last, $step->every, $step->every_unit);
                $out[(string) $step->getKey()] = $due === null ? null : max($due, $from);

                continue;
            }
            if ($batch === null) {
                // Nobody knows when an animal had it last, so its line begins now, not never.
                $out[(string) $step->getKey()] = max($due ?? $from, $from);

                continue;
            }

            $due ??= $from;

            while ($due < $from && $step->every !== null) {
                $due = CareWords::after($due, $step->every, $step->every_unit);
            }

            $out[(string) $step->getKey()] = $due < $from ? null : $due;
        }

        return $out;
    }

    /** kind|name => the last day it was written for this animal. @return Collection<string, string> */
    private static function lastGiven(LivestockUnit $unit): Collection
    {
        $kinds = array_flip(CareWords::RECORDS);

        return LivestockRecord::query()->withoutGlobalScope('business')->standing()->where('livestock_unit_id', $unit->getKey())->whereIn('kind', ['vaccine', 'treatment', 'worming'])->orderBy('done_on')->get()
            ->mapWithKeys(fn (LivestockRecord $r) => [$kinds[$r->kind].'|'.CareWords::key((string) $r->detail('name', '')) => $r->done_on->toDateString()]);
    }

    /** @param list<array<string, mixed>> $rows */
    private static function steps(CarePlan $plan, array $rows): void
    {
        $keep = [];

        foreach (array_slice($rows, 0, (int) CareSettings::get('steps_max')) as $i => $row) {
            $step = filled($row['id'] ?? null) ? CarePlanStep::query()->withoutGlobalScope('business')->where('care_plan_id', $plan->getKey())->find($row['id']) : null;
            $step ??= (new CarePlanStep)->forceFill(['business_id' => $plan->business_id, 'care_plan_id' => $plan->getKey()]);
            $blank = fn (string $key) => filled($row[$key] ?? null) ? $row[$key] : null;
            $step->forceFill([
                'sort' => $i, 'kind' => $row['kind'], 'name' => trim((string) $row['name']), 'at_age' => $blank('at_age'), 'at_unit' => $row['at_unit'] ?? 'day', 'every' => $blank('every'), 'every_unit' => $row['every_unit'] ?? 'day',
                'how' => $blank('how'), 'remind_days' => $row['remind_days'] ?? CareSettings::get('remind_days'), 'note' => $blank('note'),
            ])->save();
            $keep[] = $step->getKey();
        }

        CarePlanStep::query()->withoutGlobalScope('business')->where('care_plan_id', $plan->getKey())->whereNotIn('id', $keep)->delete();
    }
}
