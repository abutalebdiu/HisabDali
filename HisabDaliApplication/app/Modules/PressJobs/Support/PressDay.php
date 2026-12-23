<?php

namespace App\Modules\PressJobs\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressProofs\Models\PressProof;
use App\Modules\PressRates\Support\PressSettings;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M46.01 One line in the morning, in the app only, for whoever moves the jobs
 * of a press: how many are to be handed over today and how many are late. No
 * names; no word on a day without either; never an SMS. Batch 29 (M46.03): in
 * the same line, proofs without an answer and finished jobs that nobody took,
 * once they are late by the settings of the press. The job looks every
 * hour of the morning, a day is told once. Added by hand (batch 28).
 */
final class PressDay
{
    /** @return int businesses told */
    public static function run(): int
    {
        [$from, $before] = (array) PressSettings::get('news_hours');
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;

        if ($hour < $from || $hour >= $before) {
            return 0;
        }

        $today = PressSettings::today();
        $told = 0;
        // Ready ones still have to go out today, but are not late work.
        $rows = DB::table('press_jobs')->where('due_on', '<=', $today)->whereIn('state', [PressJob::PLANNED, PressJob::ACTIVE, PressJob::READY])
            ->groupBy('business_id')->selectRaw('business_id, count(*) filter (where due_on = ?) as today, count(*) filter (where due_on < ? and state <> ?) as late', [$today, $today, PressJob::READY])->get();

        $rows = $rows->keyBy('business_id');

        foreach ($rows->keys()->merge(self::waiting()->distinct()->pluck('press_proofs.business_id'))->unique() as $id) {
            // One business that fails does not hold up the others.
            try {
                $business = Business::query()->whereNotIn('status', ['suspended', 'closed'])->find($id);

                if ($business === null || ! in_array('M46', $business->enabledModules(), true) || ! ($set = PressSettings::of($business))['day_notice']) {
                    continue;
                }

                $before = fn (int $days) => CarbonImmutable::parse($today)->subDays($days)->toDateString();
                $more = array_filter([
                    'proofs' => self::waiting()->where('press_proofs.business_id', $id)->where('shown_on', '<=', $before((int) $set['proof_late_days']))->count(),
                    'shelf' => Jobs::query($business)->where('state', PressJob::READY)->where('due_on', '<=', $before((int) $set['delivery_late_days']))->count(),
                ]);
                [$due, $late] = [(int) ($rows->get($id)->today ?? 0), (int) ($rows->get($id)->late ?? 0)];
                $told += $due + $late + array_sum($more) > 0 && self::tell($business, $due, $late, $today, $more) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    /** Proofs without an answer, of jobs that are still to be made. */
    private static function waiting(): Builder
    {
        return DB::table('press_proofs')->join('press_jobs', 'press_jobs.id', '=', 'press_proofs.job_id')->where('press_proofs.state', PressProof::WAITING)->whereIn('press_jobs.state', PressJob::TO_DO);
    }

    /** @param array<string, int> $more proofs and shelf, those above zero */
    private static function tell(Business $business, int $today, int $late, string $day, array $more): bool
    {
        $texts = [];
        $now = app()->getLocale();
        $key = match (true) {
            $today + $late === 0 => null, $late === 0 => 'today', $today === 0 => 'late', default => 'both'
        };

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = (string) __('press_jobs.news.title');
                $words = $key === null ? [] : [(string) __('press_jobs.news.'.$key, ['today' => Display::number($today), 'late' => Display::number($late)])];
                foreach ($more as $what => $n) {
                    $words[] = (string) __('press_jobs.news.'.$what, ['n' => Display::number($n)]);
                }
                $texts['body'][$locale] = implode(' ', $words);
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'press.day', $texts + ['_dedupe' => $business->getKey().':'.$day, '_push_dedupe' => $business->getKey().':press.day:'.$day], route('panel.press_jobs.index', absolute: false)) > 0;
    }
}
