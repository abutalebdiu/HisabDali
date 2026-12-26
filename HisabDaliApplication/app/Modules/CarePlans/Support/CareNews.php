<?php

namespace App\Modules\CarePlans\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Audience;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M57.03 One notice a day in the app for a farm: what is to be given today,
 * what comes in the days he wants to know before, and once more on the day
 * after when it was not written. Many cows are one line. Never an SMS. Added
 * by hand (batch 35).
 */
final class CareNews
{
    /** @return int farms told */
    public static function run(?string $today = null): int
    {
        $today ??= CareSettings::today();
        $told = 0;
        $until = CareWords::after($today, (int) CareSettings::get('remind_days_max'), 'day');

        foreach (DB::table('care_tasks')->where('state', 'open')->where('rests', false)->whereBetween('due_on', [CareWords::after($today, -1, 'day'), $until])->distinct()->orderBy('business_id')->pluck('business_id') as $id) {
            // One farm that fails does not hold up the others.
            try {
                $told += self::tell((string) $id, $today, $until) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function tell(string $businessId, string $today, string $until): bool
    {
        $business = Business::query()->where('status', 'active')->find($businessId);

        if ($business === null || ! ModuleSwitch::on($business, 'agri.livestock')) {
            return false;
        }

        $rows = CareTasks::due($business, $until)->groupBy(function (object $r) use ($today) {
            $before = (int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($r->due_on), false);

            return match (true) {
                $before === 0 => 'today',
                $before === -1 => 'late',
                $before > 0 && $before === $r->first->remind_days => 'soon',
                default => '',
            };
        })->except(['']);

        if ($rows->isEmpty()) {
            return false;
        }

        // The page behind it is only for those who may see the plans.
        return Notify::send($business, Audience::holders($business, 'agri.livestock.plan.view'), 'livestock.care', self::words($rows) + ['_dedupe' => 'care:'.$businessId.':'.$today, '_push_dedupe' => $businessId.':livestock.care:plan:'.$today], route('panel.care_plans.index', absolute: false)) > 0;
    }

    /** Title and text in both languages. @param Collection<string, Collection<int, object>> $rows @return array{title: array<string, string>, body: array<string, string>} */
    private static function words(Collection $rows): array
    {
        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = (string) __('care_plans.news.title');
                $texts['body'][$locale] = mb_substr(collect(['today', 'soon', 'late'])->filter(fn (string $k) => isset($rows[$k]))->map(function (string $k) use ($rows) {
                    $named = $rows[$k]->take(3)->map(fn (object $r) => $r->first->name.' ('.($r->n === 1 ? $r->first->who() : __('care_plans.animals', ['n' => Display::number($r->n)])).')')->implode(', ');
                    $more = $rows[$k]->count() - 3;

                    return __('care_plans.news.'.$k, ['what' => $named.($more > 0 ? ' '.__('care_plans.news.more', ['n' => Display::number($more)]) : ''), 'day' => Display::date(CarbonImmutable::parse($rows[$k]->first()->due_on))]);
                })->implode(' '), 0, 400);
            }
        } finally {
            app()->setLocale($now);
        }

        return $texts;
    }
}
