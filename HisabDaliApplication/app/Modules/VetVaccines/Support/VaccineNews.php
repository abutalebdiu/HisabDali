<?php

namespace App\Modules\VetVaccines\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Audience;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M78.03 One notice a day in the app for a vet clinic: how many vaccines are due today, and how many days have passed without a word. Never a name. Added by hand (batch 45). */
final class VaccineNews
{
    /** @return int clinics told */
    public static function run(?string $today = null): int
    {
        $today ??= Vaccines::today();
        $told = 0;

        foreach (DB::table('vet_vaccines')->where('state', 'planned')->where('due_on', $today)->distinct()->orderBy('business_id')->pluck('business_id') as $id) {
            // One clinic that fails does not hold up the others.
            try {
                $business = Business::query()->where('status', 'active')->find($id);
                $told += $business !== null && ModuleSwitch::on($business, 'M78') && self::tell($business, $today) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function tell(Business $business, string $today): bool
    {
        $n = Vaccines::counts($business, $today);

        if ($n['today'] === 0) {
            return false;
        }

        $was = app()->getLocale();
        $texts = [];

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = (string) __('vet_vaccines.news.title');
                $texts['body'][$locale] = __('vet_vaccines.news.today', ['n' => Display::number($n['today'])]).($n['over'] > 0 ? ' '.__('vet_vaccines.news.over', ['n' => Display::number($n['over'])]) : '');
            }
        } finally {
            app()->setLocale($was);
        }

        return Notify::send($business, Audience::holders($business, 'health.vet.vaccine.view'), 'vet.vaccine_day', $texts + ['_dedupe' => 'vet_vaccine:'.$business->getKey().':'.$today], route('panel.vet_vaccines.index', absolute: false)) > 0;
    }
}
