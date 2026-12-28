<?php

namespace App\Modules\MfsDays\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\MfsFloats\Support\MfsSettings;
use App\Modules\Notifications\Support\Notify;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M65.02 In the evening: there are entries of today and the day is not matched yet. One notice in the app for each agent, no sums. Added by hand (batch 39). */
final class DayNews
{
    /** How many businesses were told. */
    public static function run(): int
    {
        if ((int) MfsSettings::get('remind') !== 1) {
            return 0;
        }

        $today = LedgerReport::today();
        $told = 0;
        $ids = DB::table('mfs_entries as e')->where('e.day', $today)->whereNull('e.undone_at')->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('mfs_days as d')->whereColumn('d.business_id', 'e.business_id')->where('d.day', $today)->where('d.state', 'closed'))->distinct()->pluck('e.business_id');

        foreach (Business::query()->whereIn('id', $ids)->whereNotIn('status', ['suspended', 'closed'])->orderBy('id')->cursor() as $business) {
            try {
                $texts = ['_dedupe' => $business->getKey().':'.$today];
                foreach (['bn', 'en'] as $locale) {
                    $texts['title'][$locale] = __('mfs_days.notice.title', [], $locale);
                    $texts['body'][$locale] = __('mfs_days.notice.body', [], $locale);
                }
                $told += Notify::send($business, null, 'mfs.day', $texts, route('panel.mfs_days.show', $today, absolute: false)) > 0 ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }
}
