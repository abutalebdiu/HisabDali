<?php

namespace App\Modules\BigListings\Support;

use App\Modules\BigListings\Models\BigListing;
use App\Modules\Sellers\Models\SellerStore;
use App\Support\Display;
use Illuminate\Support\Carbon;

/**
 * M15.14 The days and times a buyer can choose from to come and see a thing:
 * the seller's own days and hours (Dhaka time), not sooner and not later
 * than the admin's rules. Added by hand (batch 17).
 */
final class ViewingTimes
{
    /** @return array<string, string> Y-m-d => "শুক্রবার, ২৫-১২-২০২৬" */
    public static function days(BigListing $big): array
    {
        $day = Carbon::now('Asia/Dhaka')->startOfDay();
        $out = [];

        for ($i = 0; $i <= BigSettings::get('days_ahead'); $i++, $day->addDay()) {
            $open = self::openOn($big, $day) && collect(self::times($big))->keys()->contains(fn (string $time) => self::isLater(self::at($day->toDateString(), $time)));

            if ($open) {
                $out[$day->toDateString()] = __('seller_store.days.'.strtolower($day->format('D'))).', '.Display::digits($day->format('d-m-Y'));
            }
        }

        return $out;
    }

    /** @return array<string, string> "15:00" => "১৫:০০"; the last visit ends when the seller does */
    public static function times(BigListing $big): array
    {
        $minutes = fn (string $time) => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
        $slot = max(15, BigSettings::get('slot_minutes'));
        $from = $minutes($big->view_from);
        $until = $minutes($big->view_to);
        $out = [];

        // At least one, also when the seller's hours are shorter than a visit.
        for ($at = $from; $at + $slot <= $until || $at === $from; $at += $slot) {
            $time = sprintf('%02d:%02d', intdiv($at, 60), $at % 60);
            $out[$time] = Display::digits($time);
        }

        return $out;
    }

    /** The moment of a day and time from the two lists, or null when it is not one of them. */
    public static function pick(BigListing $big, string $day, string $time): ?Carbon
    {
        return isset(self::days($big)[$day], self::times($big)[$time]) && self::isLater($at = self::at($day, $time)) ? $at : null;
    }

    /** "প্রতিদিন" or the names of the days, and the hours. */
    public static function hoursText(BigListing $big): string
    {
        $days = array_values(array_intersect(SellerStore::DAYS, (array) $big->view_days));
        $names = $days === [] || count($days) === 7 ? __('seller_store.public.every_day') : collect($days)->map(fn ($d) => __('seller_store.days.'.$d))->join(', ');

        return $names.', '.Display::digits($big->view_from.' – '.$big->view_to);
    }

    private static function openOn(BigListing $big, Carbon $day): bool
    {
        return (array) $big->view_days === [] || in_array(strtolower($day->format('D')), (array) $big->view_days, true);
    }

    private static function at(string $day, string $time): Carbon
    {
        return Carbon::createFromFormat('Y-m-d H:i', $day.' '.$time, 'Asia/Dhaka')->utc();
    }

    private static function isLater(Carbon $at): bool
    {
        return $at->gte(now()->addHours(BigSettings::get('notice_hours')));
    }
}
