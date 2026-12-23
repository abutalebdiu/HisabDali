<?php

namespace App\Modules\PressSteps\Support;

use App\Models\Business;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\JobAdvance;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressSteps\Models\PressJobStep;
use App\Modules\PressSteps\Models\PressStep;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M46.03 The steps of one job; the only writer of press_job_steps.
 *
 *  - A job gets its steps from the list when it begins (Jobs::move calls
 *    follow()), or before that from the page of the job. While the list is
 *    empty, and for jobs from before, a job goes on without steps.
 *  - The step in hand is the first one that is not done. Done with the last
 *    one, the job is ready. The state itself is only written by Jobs::move.
 *  - A step that needs the customer's yes to the proof asks for a reason
 *    without it, or is refused (setting proof_check).
 *  - Locks: the job first (Jobs::lock).
 *
 * Added by hand (batch 29).
 */
final class JobSteps
{
    /** @return Collection<int, PressJobStep> */
    public static function of(PressJob $job): Collection
    {
        return PressJobStep::query()->withoutGlobalScope('business')->where('job_id', $job->getKey())->orderBy('sort')->get();
    }

    /** The step in hand, or the first to come. @param Collection<int, PressJobStep> $rows */
    public static function current(Collection $rows): ?PressJobStep
    {
        return $rows->first(fn (PressJobStep $s) => $s->done_at === null);
    }

    /** The one after the step in hand. @param Collection<int, PressJobStep> $rows */
    public static function next(Collection $rows): ?PressJobStep
    {
        return $rows->filter(fn (PressJobStep $s) => $s->done_at === null)->values()->get(1);
    }

    /**
     * Work begins: with the first step where there is a list, else only the state changes.
     *
     * @param  array{no_proof?: ?string, no_advance?: bool}  $answers
     *
     * @throws PressException
     */
    public static function begin(PressJob $given, array $answers = []): PressJob
    {
        return DB::transaction(function () use ($given, $answers) {
            $row = Jobs::lock($given);

            // Pressed twice, or by two people.
            if ($row->state === PressJob::ACTIVE) {
                return $row;
            }

            $row->state === PressJob::PLANNED || throw new PressException('state', ['state' => $row->stateLabel()]);
            self::gate($row, PressJob::ACTIVE, $answers);

            return Jobs::move($row, PressJob::ACTIVE);
        });
    }

    /**
     * The step in hand is done and the next one begins; after the last one the job is ready.
     *
     * @param  array{no_proof?: ?string}  $answers
     *
     * @throws PressException
     */
    public static function done(PressJob $given, string $stepId, string $userId, array $answers = []): PressJob
    {
        return DB::transaction(function () use ($given, $stepId, $userId, $answers) {
            $row = Jobs::lock($given);
            $rows = self::of($row);
            $step = $rows->firstWhere('id', $stepId) ?? throw new PressException('step_other');

            // Pressed twice, or by two people: done is done.
            if ($step->done_at !== null) {
                return $row;
            }

            $row->state === PressJob::ACTIVE || throw new PressException('state', ['state' => $row->stateLabel()]);
            self::current($rows)?->is($step) || throw new PressException('step_other');
            $next = self::next($rows);
            $next !== null && self::proof($row, self::asks($row, PressJob::ACTIVE, $rows), $answers);
            $step->forceFill(['started_at' => $step->started_at ?? now(), 'done_at' => now(), 'done_by' => $userId])->save();

            if ($next === null) {
                return Jobs::move($row, PressJob::READY);
            }

            $next->forceFill(['started_at' => now()])->save();

            return $row;
        });
    }

    /**
     * One step back: from ready to the last step, else to the step before; before the first one it has not begun.
     *
     * @param  ?string  $stepId  the step the person saw in hand; null for a ready job
     *
     * @throws PressException
     */
    public static function back(PressJob $given, ?string $stepId): PressJob
    {
        return DB::transaction(function () use ($given, $stepId) {
            $row = Jobs::lock($given);
            $rows = self::of($row);
            $rows->isEmpty() && throw new PressException('step_other');

            if ($row->state === PressJob::READY && $stepId === null) {
                $row = Jobs::move($row, PressJob::ACTIVE);
            } else {
                $row->state === PressJob::ACTIVE || throw new PressException('state', ['state' => $row->stateLabel()]);
                $step = self::current($rows);
                $step !== null && (string) $step->getKey() === (string) $stepId || throw new PressException('step_other');
                $before = $rows->filter(fn (PressJobStep $s) => $s->done_at !== null)->last();

                if ($before === null) {
                    return Jobs::move($row, PressJob::PLANNED);
                }

                $step->forceFill(['started_at' => null])->save();
                $before->forceFill(['done_at' => null, 'done_by' => null])->save();
            }

            Audit::record('service.press.step.back', $row->operation, summary: __('press_steps.audit.back', ['code' => $row->code(), 'step' => self::current(self::of($row))?->name ?? ''], 'bn'), business: Business::query()->find($row->business_id));

            return $row;
        });
    }

    /**
     * The steps of this job alone: leave one out, add one, another order. Done and begun ones stay as they are, at the top.
     *
     * @param  list<array{id: ?string, name: string, order: ?int, keep: bool, needs_proof: bool, step_id?: ?string}>  $given
     *
     * @throws PressException
     */
    public static function arrange(PressJob $job, array $given): PressJob
    {
        return DB::transaction(function () use ($job, $given) {
            $row = Jobs::lock($job);
            in_array($row->state, PressJob::TO_DO, true) || throw new PressException('state', ['state' => $row->stateLabel()]);
            $rows = self::of($row)->keyBy('id');
            $fixed = $rows->filter(fn (PressJobStep $s) => $s->isFixed())->values();
            $own = PressStep::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->pluck('id')->map(fn ($id) => (string) $id)->all();
            $wanted = [];

            foreach (array_values($given) as $i => $line) {
                $name = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $line['name'])), 0, 60);
                $there = $line['id'] === null ? null : $rows->get($line['id']);

                if (! $line['keep'] || $name === '' || $there?->isFixed()) {
                    continue;
                }

                $wanted[] = [$line['order'] ?? 1000 + $i, $i, $there, ['name' => $name, 'needs_proof' => $line['needs_proof'], 'step_id' => $there?->step_id ?? (in_array($line['step_id'] ?? null, $own, true) ? $line['step_id'] : null)]];
            }

            usort($wanted, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            $wanted === [] && $fixed->isEmpty() && throw new PressException('steps_none', [], 'steps');
            $most = (int) PressSettings::get('job_steps_max');
            count($wanted) + $fixed->count() > $most && throw new PressException('steps_many', ['n' => Display::number($most)], 'steps');
            $keep = [...$fixed->map(fn (PressJobStep $s) => $s->getKey())->all(), ...array_filter(array_map(fn ($w) => $w[2]?->getKey(), $wanted))];
            PressJobStep::query()->withoutGlobalScope('business')->where('job_id', $row->getKey())->whereNotIn('id', $keep)->delete();
            $n = 0;

            foreach ($fixed as $s) {
                $s->forceFill(['sort' => ++$n])->save();
            }
            foreach ($wanted as [, , $there, $values]) {
                ($there ?? new PressJobStep)->forceFill(['business_id' => $row->business_id, 'job_id' => $row->getKey(), 'sort' => ++$n] + $values)->save();
            }

            $row->state === PressJob::ACTIVE && self::start($row);

            return $row;
        });
    }

    /** What the page has to ask before the job goes on. @return array{proof: bool, refused: bool, advance: bool} */
    public static function asks(PressJob $job, string $to, ?Collection $rows = null): array
    {
        $rows ??= self::of($job);
        $business = Business::query()->findOrFail($job->business_id);
        $set = PressSettings::of($business);
        $ahead = self::ahead($business, $job, $to, $rows);
        $proof = $set['proof_check'] !== 'off' && ! $job->consented() && $ahead->contains(fn ($s) => $s->needs_proof && blank($s->start_note ?? null));

        return ['proof' => $proof, 'refused' => $proof && $set['proof_check'] === 'refuse', 'advance' => $job->state === PressJob::PLANNED && $to !== PressJob::CANCELLED && JobAdvance::warns($business, $job)];
    }

    /**
     * Before a change of the state that somebody presses: is the consent there, is the advance there?
     *
     * @param  array{no_proof?: ?string, no_advance?: bool}  $answers
     *
     * @throws PressException proof_refused, proof_ask, advance_ask
     */
    public static function gate(PressJob $job, string $to, array $answers): void
    {
        if (! in_array($to, [PressJob::ACTIVE, PressJob::READY], true) || ! in_array($job->state, PressJob::TO_DO, true)) {
            return;
        }

        $asks = self::asks($job, $to);
        self::proof($job, $asks, $answers);
        $asks['advance'] && empty($answers['no_advance']) && throw new PressException('advance_ask', [], 'no_advance');
    }

    /** Keeps the steps in line with the state. Called by Jobs::move only, with the job locked. */
    public static function follow(PressJob $row, string $from, string $to): void
    {
        if ($to === PressJob::ACTIVE) {
            $rows = self::of($row);
            $from === PressJob::PLANNED && $rows->isEmpty() && self::copy($row);
            $from === PressJob::READY && $rows->isNotEmpty() && self::current($rows) === null && $rows->last()->forceFill(['done_at' => null, 'done_by' => null])->save();
            self::start($row);
        }

        if ($to === PressJob::PLANNED && $from === PressJob::ACTIVE) {
            PressJobStep::query()->withoutGlobalScope('business')->where('job_id', $row->getKey())->update(['started_at' => null, 'start_note' => null, 'done_at' => null, 'done_by' => null]);
        }
    }

    /** The steps that begin (or are passed over) when the job goes there. */
    private static function ahead(Business $business, PressJob $job, string $to, Collection $rows): Collection
    {
        $open = $rows->isEmpty() && $job->state === PressJob::PLANNED && $to === PressJob::ACTIVE
            ? Steps::forKind($business, $job->kind)
            : $rows->filter(fn (PressJobStep $s) => $s->done_at === null)->values();

        return match (true) {
            $to === PressJob::READY => $open,
            // From planned the first one begins, from a step in hand the one after it.
            $job->state === PressJob::PLANNED => $open->take(1),
            default => $open->slice(1, 1),
        };
    }

    /** Without the customer's yes: refused, or a reason that is kept with the step. */
    private static function proof(PressJob $job, array $asks, array $answers): void
    {
        if (! $asks['proof']) {
            return;
        }

        $asks['refused'] && throw new PressException('proof_refused', [], 'no_proof');
        $why = mb_substr(trim((string) ($answers['no_proof'] ?? '')), 0, 200);
        $why === '' && throw new PressException('proof_ask', [], 'no_proof');
        self::of($job)->isEmpty() && self::copy($job);
        // The reason holds for all steps of this job that need it: nobody is asked for plates and again for the printing.
        PressJobStep::query()->withoutGlobalScope('business')->where('job_id', $job->getKey())->whereNull('done_at')->where('needs_proof', true)->whereNull('start_note')->update(['start_note' => $why]);
        Audit::record('service.press.step.no_proof', $job->operation, summary: __('press_steps.audit.no_proof', ['code' => $job->code()], 'bn'), meta: ['reason' => $why], business: Business::query()->find($job->business_id));
    }

    private static function copy(PressJob $row): void
    {
        foreach (Steps::forKind(Business::query()->findOrFail($row->business_id), $row->kind) as $i => $step) {
            (new PressJobStep)->forceFill(['business_id' => $row->business_id, 'job_id' => $row->getKey(), 'step_id' => $step->getKey(), 'name' => $step->name, 'needs_proof' => $step->needs_proof, 'sort' => $i + 1])->save();
        }
    }

    private static function start(PressJob $row): void
    {
        $step = self::current(self::of($row));
        $step !== null && $step->started_at === null && $step->forceFill(['started_at' => now()])->save();
    }
}
