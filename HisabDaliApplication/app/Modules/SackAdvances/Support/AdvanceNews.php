<?php

namespace App\Modules\SackAdvances\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M61.04 One notice in the app the day before advances have to be paid back,
 * for all of that day together: how many only, no name and no sum. Never an
 * SMS. Added by hand (batch 37).
 */
final class AdvanceNews
{
    public const TYPE = 'sack_advance.due';

    /** @return int notices */
    public static function run(?string $today = null): int
    {
        $told = 0;
        $on = CarbonImmutable::parse($today ?? AdvanceSettings::today())->addDays(max(0, (int) AdvanceSettings::get('notice_days')))->toDateString();

        foreach (DB::table('sack_advances')->whereNull('undone_at')->whereNull('closed_on')->where('due_on', $on)->groupBy('business_id')->orderBy('business_id')->selectRaw('business_id, count(*) as n')->pluck('n', 'business_id') as $id => $n) {
            // One storage that fails does not hold up the others.
            try {
                $business = Business::query()->where('status', 'active')->find($id);
                $told += $business === null || ! ModuleSwitch::on($business, 'M61') ? 0 : (Notify::send($business, null, self::TYPE, self::words($on, (int) $n) + ['_dedupe' => $id.':'.$on], route('panel.sack_advances.index', absolute: false)) > 0 ? 1 : 0);
            } catch (Throwable $e) {
                report($e);
            }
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
                $texts['title'][$locale] = (string) __('sack_advances.notice.title');
                $texts['body'][$locale] = (string) __('sack_advances.notice.body', ['day' => Display::date(CarbonImmutable::parse($on)), 'n' => Display::number($n)]);
            }
        } finally {
            app()->setLocale($now);
        }

        return $texts;
    }
}
