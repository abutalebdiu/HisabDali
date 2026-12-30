<?php

namespace App\Modules\GarageJobs\Support;

use App\Modules\GarageJobs\Events\GarageReady;
use App\Modules\GarageJobs\Models\GarageJob as J;
use App\Modules\GarageJobs\Models\GarageJobLine as L;
use App\Modules\GarageJobs\Models\GarageJobMove;
use App\Modules\GarageJobs\Models\GarageJobProblem as P;
use App\Modules\Operations\Support\Operations;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M84.02 The way of a vehicle through the garage: taken in, being looked at,
 * waiting for the customer's yes, being worked on, waiting for parts, ready,
 * handed back. One press moves it on, one press takes the last step back with
 * all it did. The state of the operation follows here and nowhere else.
 * "Ready" says that all that stands on the card is done; what was not done is
 * said before. "He does not want it" is ready too (outcome refused).
 * Added by hand (batch 47).
 */
final class Steps
{
    /** Columns of the job that one press back restores. */
    private const KEPT = ['outcome', 'out_reason', 'ready_at', 'wait_words', 'delivered_on', 'taken_by'];

    /** What the next press makes of it; null when there is none, or the customer has to be asked, or it is time for the bill. */
    public static function next(J $job, bool $asks): ?string
    {
        return match ($job->step) {
            J::TAKEN => J::LOOKING,
            J::LOOKING => $asks ? J::WAITING_YES : J::WORKING,
            J::WAITING_YES => $asks ? null : J::WORKING,
            J::WAITING_PARTS => J::WORKING,
            J::WORKING => J::READY,
            default => null,
        };
    }

    /** One step on. $seen is the step on the page: when somebody else was quicker it is not moved twice. @throws GarageJobException moved, yes_first, state */
    public static function step(J $job, string $seen, string $userId): J
    {
        return self::within($job, function (J $row) use ($seen, $userId) {
            $row->step === $seen || throw new GarageJobException('moved');
            $asks = in_array($row->step, [J::LOOKING, J::WAITING_YES], true) && Consents::missing($row);
            $to = self::next($row, $asks) ?? throw new GarageJobException($asks ? 'yes_first' : 'moved');
            $to === J::READY ? self::ready($row, $userId) : self::put($row, $to, $userId, $row->step === J::WAITING_PARTS ? ['wait_words' => null] : []);
        });
    }

    /** The work stands still until a part comes. @throws GarageJobException moved, wait_words, state */
    public static function waitForParts(J $job, ?string $words, string $userId): J
    {
        $words = Jobs::text($words, 200);

        return self::within($job, function (J $row) use ($words, $userId) {
            $row->step === J::WORKING || throw new GarageJobException('moved');
            $words === null && throw new GarageJobException('wait_words', [], 'wait_words');
            self::put($row, J::WAITING_PARTS, $userId, ['wait_words' => $words]);
        });
    }

    /** He does not want the work: the vehicle goes back as it is. All lines are dropped; with a fee for looking there is one line for it. Only before any work: later single lines are dropped instead. @throws GarageJobException moved, fee, state */
    public static function refuse(J $job, ?string $why, ?int $feePaisa, string $userId): J
    {
        return self::within($job, function (J $row) use ($why, $feePaisa, $userId) {
            in_array($row->step, [J::TAKEN, J::LOOKING, J::WAITING_YES], true) || throw new GarageJobException('moved');

            if ($feePaisa !== null && ($feePaisa < 0 || $feePaisa > 100 * (int) Settings::get('price_max_taka'))) {
                throw new GarageJobException('price', [], 'fee');
            }

            $stood = Lines::of($row)->modelKeys();
            $open = $row->problems()->where('state', P::OPEN)->pluck('id')->all();
            L::query()->withoutGlobalScope('business')->whereIn('id', $stood)->update(['state' => L::DROPPED]);
            P::query()->withoutGlobalScope('business')->whereIn('id', $open)->update(['state' => P::NOT_DONE]);
            $fee = [];

            if ((int) $feePaisa > 0) {
                $fee = [(string) Lines::add($row, ['kind' => L::LABOUR, 'name' => Settings::lookWords($row->business()->firstOrFail()), 'price_paisa' => $feePaisa], $userId)->getKey()];
            }

            self::put($row, J::READY, $userId, ['outcome' => J::REFUSED, 'out_reason' => Jobs::text($why, 200), 'ready_at' => now()], ['lines_back' => $stood, 'lines_gone' => $fee, 'problems_open' => $open]);
            Audit::record('service.garage.job.refused', $row->operation, summary: __('garage_jobs.audit.refused', ['code' => $row->code()], 'bn'), business: $row->business_id);
            self::told($row);
        });
    }

    /** The last step was pressed by mistake. A vehicle that was handed back: Jobs::undeliver(). @throws GarageJobException nothing_back, billed, state */
    public static function back(J $job): J
    {
        return self::within($job, function (J $row) {
            $row->step === J::READY && Jobs::unbilled($row);
            self::undo($row);
        });
    }

    /** Takes the last step back, with all it did. Inside a transaction that has the job. @throws GarageJobException nothing_back */
    public static function undo(J $row): void
    {
        $last = GarageJobMove::query()->withoutGlobalScope('business')->where('job_id', $row->getKey())->whereNull('undone_at')->orderByDesc('made_at')->orderByDesc('id')->first();

        if ($last === null || $last->to_step !== $row->step) {
            throw new GarageJobException('nothing_back');
        }

        $before = (array) $last->before;
        $lines = fn (string $key) => L::query()->withoutGlobalScope('business')->where('job_id', $row->getKey())->whereIn('id', (array) ($before[$key] ?? []));
        $lines('lines_back')->update(['state' => L::STANDS]);
        $lines('lines_gone')->update(['state' => L::DROPPED]);
        $lines('lines_open')->update(['done_at' => null, 'done_by' => null]);
        P::query()->withoutGlobalScope('business')->where('job_id', $row->getKey())->whereIn('id', (array) ($before['problems_open'] ?? []))->update(['state' => P::OPEN]);
        $last->forceFill(['undone_at' => now()])->save();
        $row->forceFill(['step' => $last->from_step] + array_intersect_key($before, array_flip(self::KEPT)))->save();
        self::follow($row);
    }

    /** A new step with its trace; the state of the operation follows. Inside a transaction that has the job. @param array<string, mixed> $more of KEPT @param array<string, list<string>> $did what undo() takes back besides: lines_back, lines_gone, lines_open, problems_open */
    public static function put(J $row, string $to, string $userId, array $more = [], array $did = []): void
    {
        $before = [];

        foreach (array_keys($more) as $key) {
            $value = $row->getAttribute($key);
            $before[$key] = $value instanceof \DateTimeInterface ? ($key === 'delivered_on' ? $value->format('Y-m-d') : $value->format('Y-m-d H:i:sP')) : $value;
        }

        (new GarageJobMove)->forceFill(['business_id' => $row->business_id, 'job_id' => $row->getKey(), 'from_step' => $row->step, 'to_step' => $to, 'before' => (object) ($before + array_filter($did)), 'made_by' => $userId !== '' ? $userId : null, 'made_at' => now()])->save();
        $row->forceFill(['step' => $to] + $more)->save();
        self::follow($row);
    }

    // --------------------------------------------------------------- inside

    /** All that stands is done with this press. */
    private static function ready(J $row, string $userId): void
    {
        $lines = Lines::of($row)->reject(fn (L $l) => $l->isDone())->modelKeys();
        $open = $row->problems()->where('state', P::OPEN)->pluck('id')->all();
        L::query()->withoutGlobalScope('business')->whereIn('id', $lines)->update(['done_at' => now(), 'done_by' => $userId]);
        P::query()->withoutGlobalScope('business')->whereIn('id', $open)->update(['state' => P::DONE]);
        self::put($row, J::READY, $userId, ['outcome' => J::DONE, 'out_reason' => null, 'ready_at' => now()], ['lines_open' => $lines, 'problems_open' => $open]);
        self::told($row);
    }

    private static function told(J $row): void
    {
        [$id, $business] = [(string) $row->getKey(), (string) $row->business_id];
        DB::afterCommit(fn () => GarageReady::dispatch($id, $business));
    }

    /** The state of the operation after the step changed. */
    private static function follow(J $row): void
    {
        $to = match ($row->step) {
            J::TAKEN, J::LOOKING, J::WAITING_YES => J::PLANNED,
            J::WORKING, J::WAITING_PARTS => J::ACTIVE,
            default => $row->step,
        };

        if ($row->state !== $to) {
            Operations::transition($row->operation, $to, max($row->takenOn(), $row->delivered_on?->toDateString() ?? Jobs::today()), null, true);
            $row->forceFill(['state' => $to])->save();
        }
    }

    /** @param \Closure(J): mixed $do @throws GarageJobException state */
    private static function within(J $job, \Closure $do): J
    {
        return DB::transaction(function () use ($job, $do) {
            $row = Jobs::lock($job);
            Jobs::assertOpen($row);
            $do($row);

            return $job->setRawAttributes($row->getAttributes(), true);
        });
    }
}
