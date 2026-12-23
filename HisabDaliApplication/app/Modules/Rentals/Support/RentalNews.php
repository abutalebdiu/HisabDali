<?php

namespace App\Modules\Rentals\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Rentals\Models\Rental;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/**
 * M39.01 Two notices in the app, never an SMS: in the evening the vehicles
 * that go out tomorrow, in one line for all of them; and a vehicle that is
 * not back in time, once, by day. The job looks every quarter of an hour.
 * Added by hand (batch 24).
 */
final class RentalNews
{
    /** @return array{tomorrow: int, late: int} businesses told of tomorrow, vehicles told as late */
    public static function run(): array
    {
        $sum = ['tomorrow' => 0, 'late' => 0];
        $now = CarbonImmutable::now('Asia/Dhaka');

        if ($now->hour < (int) RentalSettings::get('day_from') || $now->hour >= (int) RentalSettings::get('day_to')) {
            return $sum;
        }

        $late = Rental::query()->withoutGlobalScope('business')->where('state', Rental::ACTIVE)->whereNull('late_told_at')->where('to_at', '<=', $now->subMinutes((int) RentalSettings::get('late_minutes'))->utc());
        $tomorrow = $now->hour < (int) RentalSettings::get('news_hour') ? null : Rental::query()->withoutGlobalScope('business')->where('state', Rental::PLANNED)->whereNull('reminded_at')
            ->where('from_at', '>=', $now->addDay()->startOfDay()->utc())->where('from_at', '<', $now->addDays(2)->startOfDay()->utc());

        foreach (['late' => $late, 'tomorrow' => $tomorrow] as $kind => $query) {
            foreach ($query?->with(['asset', 'party', 'operation'])->orderBy('from_at')->limit(2000)->get()->groupBy('business_id') ?? [] as $businessId => $rentals) {
                // One business that fails does not hold up the others.
                try {
                    $sum[$kind] += self::tell((string) $businessId, $kind, $rentals);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        return $sum;
    }

    /** @param Collection<int, Rental> $rentals */
    private static function tell(string $businessId, string $kind, Collection $rentals): int
    {
        $business = Business::query()->where('status', 'active')->find($businessId);

        if ($business === null || (int) RentalSettings::of($business)['notice'] !== 1) {
            return 0;
        }

        // Marked first: a notice that is not sent is better than one that comes every quarter of an hour.
        Rental::query()->withoutGlobalScope('business')->whereKey($rentals->modelKeys())->update([$kind === 'late' ? 'late_told_at' : 'reminded_at' => now()]);

        if ($kind === 'tomorrow') {
            $day = CarbonImmutable::now('Asia/Dhaka')->addDay()->toDateString();
            Notify::send($business, null, 'rental.due', self::words(fn () => [
                (string) __('rentals.news.tomorrow_title', ['count' => Display::number($rentals->count())]),
                $rentals->take(3)->map(fn (Rental $r) => RentalWords::vehicle($r).' '.Display::digits($r->from_at->setTimezone('Asia/Dhaka')->format('H:i')))->implode(', ').($rentals->count() > 3 ? ' …' : ''),
            ]) + ['_dedupe' => $businessId.':out:'.$day], route('panel.rentals.index', absolute: false));

            return 1;
        }

        foreach ($rentals as $rental) {
            Notify::send($business, null, 'rental.due', self::words(fn () => [
                (string) __('rentals.news.late_title', ['vehicle' => RentalWords::vehicle($rental)]),
                (string) __('rentals.news.late', ['code' => Display::digits($rental->code()), 'time' => RentalWords::time($rental->to_at)]),
            ]) + ['_dedupe' => $rental->getKey().':late:'.$rental->to_at->format('YmdHi'), '_push_dedupe' => $businessId.':rental.late:'.RentalSettings::today()], route('panel.rentals.show', $rental, false));
        }

        return $rentals->count();
    }

    /** Title and text in both languages. @param \Closure(): array{0: string, 1: string} $make @return array{title: array<string, string>, body: array<string, string>} */
    private static function words(\Closure $make): array
    {
        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                [$texts['title'][$locale], $texts['body'][$locale]] = $make();
            }
        } finally {
            app()->setLocale($now);
        }

        return $texts;
    }
}
