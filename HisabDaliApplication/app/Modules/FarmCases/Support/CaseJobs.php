<?php

namespace App\Modules\FarmCases\Support;

use App\Modules\FarmCases\Models\FarmCase;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M27.04 What happens by itself, every hour: a question of an expert who is
 * no expert any more goes back to those that wait; one that waits too long
 * is told once; one without a word from the farmer ends; some days after the
 * end the farmer is asked once what came of it; months after it the pictures
 * go. Each case is locked and looked at again. Added by hand (batch 25).
 */
final class CaseJobs
{
    /** @return array<string, int> what was done, how often */
    public static function run(): array
    {
        $experts = array_keys(CaseNotices::who());

        return [
            'freed' => self::each(fn (Builder $q) => $q->whereNotNull('expert_id')->whereNotIn('expert_id', $experts)->whereNotIn('state', FarmCase::ENDED), function (FarmCase $case) {
                $case->forceFill(['expert_id' => null] + ($case->state === FarmCase::TAKEN ? ['state' => FarmCase::SENT] : []))->save();
                DB::afterCommit(fn () => $case->state === FarmCase::SENT && CaseNotices::experts($case, 'sent'));
            }),
            'late' => self::each(fn (Builder $q) => $q->whereIn('state', [FarmCase::SENT, FarmCase::TAKEN])->where('due_at', '<', now())->whereNull('late_told_at'), function (FarmCase $case) {
                $case->forceFill(['late_told_at' => now()])->save();
                DB::afterCommit(fn () => CaseNotices::experts($case, 'late'));
            }),
            'ended' => self::each(fn (Builder $q) => $q->whereIn('state', [FarmCase::ANSWERED, FarmCase::ASKED_BACK])->where('last_at', '<', now()->subDays((int) CaseSettings::get('quiet_days'))), function (FarmCase $case) {
                $case->forceFill(['state' => FarmCase::CLOSED, 'closed_at' => now(), 'closed_by' => 'system', 'due_at' => null])->save();
                Cases::log('agri', 'ended', $case);
                DB::afterCommit(fn () => CaseNotices::farm($case, 'ended'));
            }),
            'asked' => self::each(fn (Builder $q) => $q->where('state', FarmCase::CLOSED)->whereNotNull('answered_at')->whereNull('outcome')->whereNull('outcome_asked_at')->where('closed_at', '<', now()->subDays((int) CaseSettings::get('outcome_days'))), function (FarmCase $case) {
                $case->forceFill(['outcome_asked_at' => now()])->save();
                DB::afterCommit(fn () => CaseNotices::farm($case, 'outcome'));
            }),
            'photos' => self::each(fn (Builder $q) => \App\Support\Privacy\Retention::free($q, 'messages', 'business_id', ['user_id', 'expert_id'])->whereIn('state', FarmCase::ENDED)->whereNull('photos_gone_at')->where('closed_at', '<', \App\Support\Privacy\Retention::before('messages', now()->subMonthsNoOverflow((int) CaseSettings::get('keep_photo_months')))), function (FarmCase $case) {
                Cases::dropPhotos($case);
                $case->forceFill(['photos_gone_at' => now()])->save();
            }),
        ];
    }

    /** @param Closure(Builder): Builder $which @param Closure(FarmCase): void $do */
    private static function each(Closure $which, Closure $do): int
    {
        $done = 0;

        foreach ($which(FarmCase::everywhere())->orderBy('id')->limit((int) CaseSettings::get('batch'))->get() as $case) {
            try {
                Cases::under($case, function (FarmCase $row) use ($which, $do, &$done) {
                    if ($which(FarmCase::everywhere()->whereKey($row->getKey()))->exists()) {
                        $do($row);
                        $done++;
                    }
                });
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $done;
    }
}
