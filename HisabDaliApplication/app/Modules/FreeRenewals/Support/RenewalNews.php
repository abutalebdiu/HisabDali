<?php

namespace App\Modules\FreeRenewals\Support;

use App\Models\Business;
use App\Modules\Documents\Support\ExpiryMath;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeRenewals\Models\FreeRenewal;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Notifications\Support\Render;
use App\Modules\Reports\Support\ModuleSwitch;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * M47.05 One notice a day at most in the app for an agency: what ends in 30,
 * 7 or 1 days (as it chose) or has ended. Each last day is told once for
 * each step (told_for, told_step); a day the job did not run is caught up.
 * Neither prices nor clients stand in it. Added by hand (batch 29).
 */
final class RenewalNews
{
    /** Named in one notice; the others are only counted. */
    private const NAMED = 3;

    /** @return int agencies told */
    public static function run(): int
    {
        $today = FreeSettings::today();
        $ids = self::near($today)->distinct()->orderBy('business_id')->pluck('business_id');
        $told = 0;

        foreach ($ids as $id) {
            // One agency that fails does not hold up the others.
            try {
                $told += self::tell((string) $id, $today) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function tell(string $businessId, string $today): bool
    {
        $business = Business::query()->where('status', 'active')->find($businessId);

        if ($business === null || ! ModuleSwitch::on($business, 'service.freelance') || ! RenewalSettings::notice($business) || ($days = RenewalSettings::days($business)) === []) {
            return false;
        }

        $due = [];

        foreach (self::near($today)->where('business_id', $businessId)->orderBy('ends_on')->orderBy('name')->get() as $row) {
            $left = $row->daysLeft($today);
            $step = ExpiryMath::step($left, $days);
            $before = $row->told_for !== null && $row->told_for->equalTo($row->ends_on) ? $row->told_step : null;

            if ($step !== null && ($before === null || $step < $before)) {
                $due[] = ['row' => $row, 'left' => $left, 'step' => $step];
            }
        }

        if ($due === []) {
            return false;
        }

        $sent = Notify::send($business, null, 'freelance.renewal', self::words($due) + ['_dedupe' => $businessId.':'.$today, '_push_dedupe' => $businessId.':freelance.renewal:'.$today], route('panel.free_renewals.index', absolute: false)) > 0;

        // Nobody could be told (no member may see renewals): asked again tomorrow.
        $sent && Renewals::told(array_map(fn (array $d) => [$d['row'], $d['step']], $due));

        return $sent;
    }

    /** What runs and ends within the longest time, or ended not long ago. @return \Illuminate\Database\Eloquent\Builder<FreeRenewal> */
    private static function near(string $today): \Illuminate\Database\Eloquent\Builder
    {
        $day = CarbonImmutable::parse($today);

        return FreeRenewal::query()->withoutGlobalScope('business')->active()->whereBetween('ends_on', [$day->subDays((int) RenewalSettings::get('ended_catch_up_days'))->toDateString(), $day->addDays((int) RenewalSettings::get('max_days'))->toDateString()]);
    }

    /** Title and text in both languages. @param list<array{row: FreeRenewal, left: int, step: int}> $due @return array{title: array<string, string>, body: array<string, string>} */
    private static function words(array $due): array
    {
        $texts = [];

        foreach (['bn', 'en'] as $lang) {
            $lines = array_map(fn (array $d) => (string) __('free_renewals.news.'.match (true) {
                $d['left'] < 0 => 'ended', $d['left'] === 0 => 'today', default => 'ends',
            }, ['name' => $d['row']->name, 'kind' => $d['row']->kindLabel($lang), 'date' => Render::digits($d['row']->ends_on->format('d-m-Y'), $lang), 'days' => Render::digits((string) $d['left'], $lang)], $lang), array_slice($due, 0, self::NAMED));
            count($due) > self::NAMED && $lines[] = (string) __('free_renewals.news.more', ['n' => Render::digits((string) (count($due) - self::NAMED), $lang)], $lang);
            $texts['title'][$lang] = (string) __('free_renewals.news.title', [], $lang);
            // Render::fill reads {word} as a placeholder; typed braces must not become one.
            $texts['body'][$lang] = strtr(implode(' ', $lines), '{}', '()');
        }

        return $texts;
    }
}
