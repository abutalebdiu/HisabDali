<?php

namespace App\Modules\PressProofs\Support;

use App\Models\Business;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressProofs\Models\PressProof;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressRates\Support\PressSettings;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M46.03 The only writer of press_proofs. The customer's yes to a job stands
 * when the last answer was a yes and nothing is waiting: proof_on and proof_by
 * of the job say so. A proof that was changed or taken back stays in the list.
 * Nothing is sent from here. Added by hand (batch 29).
 */
final class Proofs
{
    /**
     * @param  array<string, mixed>  $data  form_key, shown_on, way, what, file_place
     *
     * @throws PressException
     */
    public static function give(PressJob $job, array $data, string $userId): PressProof
    {
        return DB::transaction(function () use ($job, $data, $userId) {
            $row = Jobs::lock($job);
            $all = PressProof::query()->withoutGlobalScope('business')->where('business_id', $row->business_id);

            if (($before = (clone $all)->where('form_key', $data['form_key'])->first()) !== null) {
                return $before;
            }

            $row->isOpen() || throw new PressException('state', ['state' => $row->stateLabel()]);
            self::day((string) $data['shown_on'], null, 'shown_on');
            $proof = (new PressProof)->forceFill(['business_id' => $row->business_id, 'job_id' => $row->getKey(), 'no' => 1 + (int) (clone $all)->where('job_id', $row->getKey())->max('no'), 'state' => PressProof::WAITING, 'created_by' => $userId]
                + array_intersect_key($data, ['form_key' => 1, 'shown_on' => 1, 'way' => 1, 'what' => 1, 'file_place' => 1]));
            $proof->save();
            self::settle($row);

            return $proof;
        });
    }

    /**
     * What the customer said: agreed (who, day), or what has to be changed.
     *
     * @param  array<string, mixed>  $data  answered_on, answer_by, answer
     *
     * @throws PressException
     */
    public static function answer(PressProof $given, string $state, array $data, string $userId): PressProof
    {
        return DB::transaction(function () use ($given, $state, $data, $userId) {
            [$row, $proof] = self::lock($given);

            if ($proof->state === $state) {
                return $proof;
            }

            $proof->state === PressProof::WAITING || throw new PressException('proof_answered', ['n' => $proof->label()]);
            $row->isOpen() || throw new PressException('state', ['state' => $row->stateLabel()]);
            $by = self::text($data['answer_by'] ?? null, 100);
            $words = self::text($data['answer'] ?? null, 500);
            $state === PressProof::AGREED && $by === null && throw new PressException('proof_who', [], 'answer_by');
            $state === PressProof::CHANGE && $words === null && throw new PressException('proof_what', [], 'answer');
            self::day((string) $data['answered_on'], $proof->shown_on->toDateString(), 'answered_on');
            $proof->forceFill(['state' => $state, 'answered_on' => $data['answered_on'], 'answer_by' => $by, 'answer' => $words, 'answered_user_id' => $userId])->save();
            self::settle($row);
            Audit::record('service.press.proof.'.$state, $row->operation, summary: __('press_proofs.audit.'.$state, ['code' => $row->code(), 'n' => $proof->label()], 'bn'), business: Business::query()->find($row->business_id));

            return $proof;
        });
    }

    /** Shown by mistake, or the answer was written wrongly: it counts for nothing any more. @throws PressException */
    public static function withdraw(PressProof $given, ?string $words, string $userId): PressProof
    {
        return DB::transaction(function () use ($given, $words, $userId) {
            [$row, $proof] = self::lock($given);

            if ($proof->state === PressProof::WITHDRAWN) {
                return $proof;
            }

            $row->isOpen() || throw new PressException('state', ['state' => $row->stateLabel()]);
            $words = self::text($words, 500) ?? throw new PressException('reason', [], 'withdraw_reason');
            $proof->forceFill(['state' => PressProof::WITHDRAWN, 'answered_on' => PressSettings::today(), 'answer' => $words, 'answered_user_id' => $userId])->save();
            self::settle($row);
            Audit::record('service.press.proof.withdrawn', $row->operation, summary: __('press_proofs.audit.withdrawn', ['code' => $row->code(), 'n' => $proof->label()], 'bn'), meta: ['reason' => $words], business: Business::query()->find($row->business_id));

            return $proof;
        });
    }

    /** @return Collection<int, PressProof> newest first */
    public static function of(PressJob $job): Collection
    {
        return PressProof::query()->withoutGlobalScope('business')->where('job_id', $job->getKey())->with('creator:id,name')->orderByDesc('no')->get();
    }

    /** Of the jobs that are still to be made or handed over, the oldest first. @return Builder<PressProof> */
    public static function open(Business $business, string $state): Builder
    {
        return PressProof::query()->withoutGlobalScope('business')->where('press_proofs.business_id', $business->getKey())->where('press_proofs.state', $state)
            ->whereHas('job', fn ($q) => $q->whereIn('state', [PressJob::PLANNED, PressJob::ACTIVE, PressJob::READY]))->orderBy('shown_on')->orderBy('created_at');
    }

    /** Words the press can send to the customer itself. */
    public static function message(PressProof $proof, PressJob $job, string $business): string
    {
        return (string) __('press_proofs.message.text', ['business' => $business, 'job' => $job->name, 'n' => Display::number($proof->no), 'date' => Display::date($proof->shown_on), 'how' => __('press_proofs.message.ways.'.$proof->way), 'what' => $proof->what ? ' ('.$proof->what.')' : '']);
    }

    /** What all its proofs come to, for the job. */
    private static function settle(PressJob $row): void
    {
        $rows = PressProof::query()->withoutGlobalScope('business')->where('job_id', $row->getKey())->where('state', '<>', PressProof::WITHDRAWN)->orderBy('no')->get();
        $last = $rows->last();
        $stands = $last?->state === PressProof::AGREED && ! $rows->contains(fn (PressProof $p) => $p->state === PressProof::WAITING);
        Jobs::consent($row, $stands ? $last->answered_on->toDateString() : null, $stands ? $last->answer_by : null);
    }

    /** @return array{PressJob, PressProof} */
    private static function lock(PressProof $given): array
    {
        $row = Jobs::lock((new PressJob)->forceFill(['id' => $given->job_id]));

        return [$row, PressProof::query()->withoutGlobalScope('business')->whereKey($given->getKey())->lockForUpdate()->firstOrFail()];
    }

    private static function text(mixed $value, int $most): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : mb_substr($text, 0, $most);
    }

    private static function day(string $day, ?string $from, string $field): void
    {
        $day > PressSettings::today() && throw new PressException('day_future', [], $field);
        $from !== null && $day < $from && throw new PressException('answer_early', [], $field);
    }
}
