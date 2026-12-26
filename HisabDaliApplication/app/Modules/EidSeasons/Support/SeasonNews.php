<?php

namespace App\Modules\EidSeasons\Support;

use App\Models\Business;
use App\Modules\EidSeasons\Models\EidSeason;
use App\Modules\Notifications\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M62.05 One line in the app the day before a season begins, and one the day after it has ended: its discounts have stopped. In the app only; customers hear nothing. Once for a season and its days. Added by hand (batch 38). */
final class SeasonNews
{
    /** @return int seasons told of */
    public static function run(): int
    {
        [$from, $before] = (array) SeasonSettings::get('news_hours');
        $now = CarbonImmutable::now('Asia/Dhaka');

        if ($now->hour < $from || $now->hour >= $before) {
            return 0;
        }

        $told = 0;

        foreach (EidSeason::query()->withoutGlobalScope('business')->whereNull('off_at')->where(fn ($q) => $q->where('starts_on', $now->addDay()->toDateString())->orWhere('ends_on', $now->subDay()->toDateString()))->with('discounts')->get() as $season) {
            // One business that fails does not hold up the others.
            try {
                $business = Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereExists(fn ($q) => $q->select(DB::raw(1))->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M62')->where('enabled', true))->find($season->business_id);
                $told += $business !== null && self::tell($business, $season, $season->starts_on->toDateString() === $now->addDay()->toDateString() ? 'begins' : 'ended') ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function tell(Business $business, EidSeason $season, string $what): bool
    {
        $texts = [];
        $off = $season->discounts->contains(fn ($d) => $d->stopped_at === null);

        foreach (['bn', 'en'] as $locale) {
            $texts['title'][$locale] = (string) __('eid_seasons.news.'.$what, ['name' => $season->label()], $locale);
            $texts['body'][$locale] = (string) __('eid_seasons.news.'.$what.($off ? '_off' : '_plain'), [], $locale);
        }

        return Notify::send($business, null, 'tailor.season', $texts + ['_dedupe' => $season->getKey().':'.$what.':'.($what === 'begins' ? $season->starts_on : $season->ends_on)->toDateString()], route('panel.eid_seasons.show', $season->getKey(), absolute: false)) > 0;
    }
}
