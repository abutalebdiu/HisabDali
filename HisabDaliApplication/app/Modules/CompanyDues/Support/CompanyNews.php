<?php

namespace App\Modules\CompanyDues\Support;

use App\Models\Business;
use App\Modules\FeedGoods\Support\ShopWords;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M60.03 One notice in the app a day, for all companies together: in so many
 * days purchases come to their last day to pay. How many only: no name and no
 * sum. A day the job missed is made up for the next day. Never an SMS.
 * Added by hand (batch 36).
 */
final class CompanyNews
{
    public const TYPE = 'company.due';

    /** The same for a pharmacy (M83, batch 46): it goes to who may see the companies there. */
    public const MEDICINE = 'company.due_medicine';

    /** @return int notices */
    public static function run(?string $today = null): int
    {
        $told = 0;

        if (! CompanySettings::get('notice_on')) {
            return 0;
        }

        foreach (DB::table('company_terms')->whereNotNull('pays_in_days')->distinct()->orderBy('business_id')->pluck('business_id') as $id) {
            // One shop that fails does not hold up the others.
            try {
                $business = Business::query()->where('status', 'active')->find($id);
                $told += $business === null || ! (ModuleSwitch::on($business, 'M60') || ModuleSwitch::on($business, 'M83')) ? 0 : self::tell($business, $today ?? CompanySettings::today());
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    public static function tell(Business $business, string $today): int
    {
        $days = [];

        foreach (Companies::accounts($business, Companies::all($business), $today) as $account) {
            foreach ($account['open'] as $row) {
                $row['last_on'] === null || $days[$row['last_on']] = ($days[$row['last_on']] ?? 0) + 1;
            }
        }

        $lead = (int) CompanySettings::get('notice_days');
        $told = 0;

        foreach ([$lead - 1, $lead] as $ahead) {
            $on = CarbonImmutable::parse($today)->addDays($ahead)->toDateString();
            $ahead < 0 || ! isset($days[$on]) || $told += Notify::send($business, null, ShopWords::pharmacy($business) ? self::MEDICINE : self::TYPE, self::words($on, $days[$on]) + ['_dedupe' => $business->getKey().':'.$on], route('panel.company_dues.index', absolute: false)) > 0 ? 1 : 0;
        }

        return $told;
    }

    /** @return array{title: array<string, string>, body: array<string, string>} */
    private static function words(string $on, int $n): array
    {
        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = (string) __('company_dues.notice.title');
                $texts['body'][$locale] = (string) __('company_dues.notice.body', ['day' => Display::date(CarbonImmutable::parse($on)), 'n' => Display::number($n)]);
            }
        } finally {
            app()->setLocale($now);
        }

        return $texts;
    }
}
