<?php

namespace App\Modules\ColdLots\Support;

use App\Models\Business;
use App\Modules\ColdRooms\Support\ColdSettings;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Reports\Support\ModuleSwitch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M61.03 So many days before the last day of a season, and on the day after it: one notice in the app while sacks are still here, for all farmers together, with no name and no sum. Added by hand (batch 37). */
final class SeasonNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        $today = CarbonImmutable::parse(ColdLots::today());
        [$least, $most] = ColdSettings::RANGE['notice_days'];
        $rows = DB::table('cold_seasons as s')->join('cold_lots as l', 'l.season_id', '=', 's.id')->join('cold_places as p', 'p.lot_id', '=', 'l.id')
            ->where(fn ($q) => $q->where('s.ends_on', $today->subDay()->toDateString())->orWhereBetween('s.ends_on', [$today->addDays($least)->toDateString(), $today->addDays($most)->toDateString()]))
            ->groupBy('s.id', 's.business_id', 's.ends_on')->havingRaw('sum(p.sacks) > 0')->get(['s.id', 's.business_id', 's.ends_on', DB::raw('sum(p.sacks) as n')]);
        $shops = Business::query()->whereIn('id', $rows->pluck('business_id')->unique())->whereNotIn('status', ['suspended', 'closed'])->get()->keyBy(fn (Business $b) => (string) $b->getKey());
        $told = 0;

        foreach ($rows as $row) {
            $b = $shops->get((string) $row->business_id);
            $days = (int) $today->diffInDays(CarbonImmutable::parse($row->ends_on), false);
            $rules = $b === null ? null : ColdSettings::of($b);

            if ($rules === null || $rules['notice'] !== 1 || ($days > 0 && $days !== $rules['notice_days']) || ! ModuleSwitch::on($b, 'M61')) {
                continue;
            }

            try {
                $kind = $days > 0 ? 'soon' : 'over';
                $texts = [];

                foreach (['bn', 'en'] as $locale) {
                    $say = fn (int $n) => $locale === 'bn' ? strtr((string) $n, array_combine(range(0, 9), mb_str_split('০১২৩৪৫৬৭৮৯'))) : (string) $n;
                    $texts['title'][$locale] = (string) __('cold_seasons.notice.'.$kind.'_title', [], $locale);
                    $texts['body'][$locale] = (string) __('cold_seasons.notice.'.$kind.'_body', ['d' => $say($days), 'n' => $say((int) $row->n)], $locale);
                }

                $told += Notify::send($b, null, 'cold.season', $texts + ['_dedupe' => $row->id.':'.$kind.':'.$row->ends_on], route('panel.cold_lots.index', absolute: false)) > 0 ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }
}
