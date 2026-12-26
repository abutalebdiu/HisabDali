<?php

namespace App\Modules\DairyBreeding\Support;

use App\Models\Business;
use App\Modules\DairyBreeding\Models\DairyBreeding;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M58.03 One notice in the app for each day of a cow that comes: watch for
 * heat, the check, stopping the milk, and the calving 15 and 3 days before.
 * Each only once; a day the job missed is made up for the next day. Never an
 * SMS. Added by hand (batch 35).
 */
final class BreedingNews
{
    /** @return int notices */
    public static function run(?string $today = null): int
    {
        $today ??= BreedingSettings::today();
        $told = 0;

        foreach (DB::table('dairy_breedings')->whereIn('result', [DairyBreeding::OPEN, DairyBreeding::PREGNANT])->distinct()->orderBy('business_id')->pluck('business_id') as $id) {
            // One farm that fails does not hold up the others.
            try {
                $business = Business::query()->where('status', 'active')->find($id);
                $told += $business === null || ! ModuleSwitch::on($business, 'M58') ? 0 : self::tell($business, $today);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function tell(Business $business, string $today): int
    {
        $n = 0;

        foreach (Breeding::latestOf($business) as $row) {
            if ($row->cow->asset->status !== \App\Models\Asset::ACTIVE) {
                continue;
            }

            foreach (Breeding::days($row, $row->cow) as $d) {
                foreach ($d['leads'] as $lead) {
                    $late = BreedingSettings::between(BreedingSettings::after($d['on'], -$lead), $today);
                    $late < 0 || $late > 1 || $n += Notify::send($business, null, 'livestock.care', self::words($row->cow, $d['step'], $d['on']) + [
                        '_dedupe' => 'breeding:'.$row->getKey().':'.$d['step'].':'.$d['on'].':'.$lead, '_push_dedupe' => $business->getKey().':livestock.care:breeding:'.$today,
                    ], route('panel.dairy_breeding.show', $row->livestock_unit_id, false)) > 0 ? 1 : 0;
                }
            }
        }

        return $n;
    }

    /** @return array{title: array<string, string>, body: array<string, string>} */
    private static function words(LivestockUnit $cow, string $step, string $on): array
    {
        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $day = fn (int $more) => Display::date(CarbonImmutable::parse($on)->addDays($more));
                $texts['title'][$locale] = (string) __('dairy_breeding.news.'.$step.'_title', ['cow' => $cow->asset->name]);
                $texts['body'][$locale] = (string) __('dairy_breeding.news.'.$step, ['day' => $day(0), 'from' => $day((int) BreedingSettings::get('heat_from') - (int) BreedingSettings::get('heat_days')), 'to' => $day((int) BreedingSettings::get('heat_to') - (int) BreedingSettings::get('heat_days'))]);
            }
        } finally {
            app()->setLocale($now);
        }

        return $texts;
    }
}
