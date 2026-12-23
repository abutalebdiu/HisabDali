<?php

namespace App\Modules\CityBus\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\CityBus\Models\BusSheet;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\Drivers\Support\Duties;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Trips\Models\Trip;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/**
 * M40.03 What is said about a bus on a day, never refused: the driver has a
 * fixed deposit (M38) on the same day, or a paper is over. And the one notice
 * a day when a running bus has no sheet for yesterday: in the app only. Added
 * by hand (batch 26).
 */
final class BusWatch
{
    /** Buses with a sheet and a daily deposit on one day. @return array<string, string> asset id => its name */
    public static function both(string $businessId, string $day): array
    {
        return Asset::query()->withoutGlobalScope('business')->where('assets.business_id', $businessId)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('bus_sheets as s')->whereColumn('s.asset_id', 'assets.id')->where('s.day', $day)->where('s.state', '!=', BusSheet::STOOD))
            ->whereIn('assets.id', self::deposits($businessId, $day))->orderBy('assets.code')->get()->mapWithKeys(fn (Asset $a) => [(string) $a->getKey() => Vehicles::label($a)])->all();
    }

    /** Vehicles that have a sum to bring, or brought one, on that day. @return list<string> */
    public static function deposits(string $businessId, string $day): array
    {
        return DailyDay::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('day', $day)->whereNotIn('state', [DailyDay::DROPPED, DailyDay::STOOD])
            ->where(fn ($q) => $q->whereIn('mode', [DailyDay::FIXED, DailyDay::VARIABLE])->orWhereHas('deposits'))->pluck('asset_id')->map(fn ($id) => (string) $id)->unique()->values()->all();
    }

    /** @return list<string> */
    public static function of(BusSheet $sheet): array
    {
        if ($sheet->state === BusSheet::STOOD) {
            return [];
        }

        $day = $sheet->day->toDateString();

        return [...(in_array((string) $sheet->asset_id, self::deposits((string) $sheet->business_id, $day), true) ? [(string) __('city_bus.watch.deposit')] : []), ...($sheet->isDraft() ? Duties::warnings($sheet->asset, $sheet->driver, $day) : [])];
    }

    /** Running buses without any sheet on that day, and without a deposit, a trip or a rental that explains it. @return Collection<int, Asset> */
    public static function missing(Business $business, string $day): Collection
    {
        $id = (string) $business->getKey();
        $since = CarbonImmutable::parse($day)->subDays((int) BusSettings::get('running_days'))->toDateString();
        $start = CarbonImmutable::parse($day, 'Asia/Dhaka')->utc();

        return Vehicles::query($business)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('bus_sheets as s')->whereColumn('s.asset_id', 'assets.id')->where('s.day', '>=', $since)->where('s.day', '<', $day))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bus_sheets as s')->whereColumn('s.asset_id', 'assets.id')->where('s.day', $day))
            ->whereNotIn('assets.id', self::deposits($id, $day))
            ->whereNotIn('assets.id', Trip::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('state', [Trip::ACTIVE, Trip::COMPLETED])->where('from_on', '<=', $day)->whereRaw("(state = 'active' or to_on >= ?)", [$day])->select('asset_id'))
            ->whereNotIn('assets.id', Rental::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('state', [Rental::ACTIVE, Rental::RETURNED, Rental::COMPLETED])->where('from_at', '<', $start->addDay())->where('to_at', '>', $start)->select('asset_id'))
            ->orderBy('assets.code')->get();
    }

    /** @return int businesses told */
    public static function run(): int
    {
        $told = 0;
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;

        Business::query()->whereNotIn('status', ['suspended', 'closed'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M40')->where('enabled', true))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('bus_sheets')->whereColumn('bus_sheets.business_id', 'businesses.id'))
            ->orderBy('id')->chunkById(100, function ($businesses) use (&$told, $hour) {
                foreach ($businesses as $business) {
                    $set = BusSettings::of($business);

                    if ($set['notice'] !== 1 || $hour < $set['notice_hour']) {
                        continue;
                    }

                    try {
                        $told += self::tell($business) ? 1 : 0;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $told;
    }

    public static function tell(Business $business): bool
    {
        $day = CarbonImmutable::parse(BusSettings::today())->subDay()->toDateString();
        $lock = BusSettings::lockDate($business);
        $buses = $lock !== null && $day <= $lock ? collect() : self::missing($business, $day);

        if ($buses->isEmpty()) {
            return false;
        }

        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = __('city_bus.notice.title');
                $texts['body'][$locale] = trans_choice('city_bus.notice.body', $buses->count(), ['count' => Display::number($buses->count()), 'buses' => $buses->take(3)->map(fn (Asset $a) => Vehicles::label($a))->implode(', ')]);
            }
        } finally {
            app()->setLocale($now);
        }

        return Notify::send($business, null, 'bus.sheet_missing', $texts + ['_dedupe' => $business->getKey().':'.$day], route('panel.bus_sheets.index', ['day' => $day], absolute: false)) > 0;
    }
}
