<?php

namespace App\Modules\GarageReminders\Support;

use App\Models\Business;
use App\Modules\GarageReminders\Models\GarageReminder;
use App\Modules\Notifications\Support\Audience;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Display;
use Throwable;

/** M84.05 One notice a day in the app for a garage: how many next services are due today, and how many days have passed. Never a name or a number of a vehicle. Added by hand (batch 47). */
final class ServiceNews
{
    /** @return int garages told */
    public static function run(?string $today = null): int
    {
        $today ??= Reminders::today();
        $told = 0;

        foreach (GarageReminder::query()->withoutGlobalScope('business')->where('state', GarageReminder::OPEN)->where('look_on', $today)->toBase()->distinct()->orderBy('business_id')->pluck('business_id') as $id) {
            // One garage that fails does not hold up the others.
            try {
                $business = Business::query()->where('status', 'active')->find($id);
                $told += $business !== null && ModuleSwitch::on($business, 'M84') && self::tell($business, $today) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function tell(Business $business, string $today): bool
    {
        $n = Reminders::counts($business, $today);

        if ($n['today'] === 0) {
            return false;
        }

        $was = app()->getLocale();
        $texts = [];

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = (string) __('garage_reminders.news.title');
                $texts['body'][$locale] = __('garage_reminders.news.today', ['n' => Display::number($n['today'])]).($n['over'] > 0 ? ' '.__('garage_reminders.news.over', ['n' => Display::number($n['over'])]) : '');
            }
        } finally {
            app()->setLocale($was);
        }

        return Notify::send($business, Audience::holders($business, 'service.garage.reminder.view'), 'garage.service', $texts + ['_dedupe' => 'garage_service:'.$business->getKey().':'.$today], route('panel.garage_reminders.index', absolute: false)) > 0;
    }
}
