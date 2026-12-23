<?php

namespace App\Modules\ServiceWarranty\Support;

use App\Modules\ServiceBookings\Models\ServiceBooking;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * M81.13 Until when the work of a booking is covered. The days stand in the
 * booking since it was made (Catalog::warranty). They cover the labour and
 * the parts of the bill made through HisabDali, nothing else.
 *
 * After a free visit it runs for what was left on the day the buyer asked,
 * or after_visit_days when that is longer, from the end of that visit; that
 * number stands in the visit's own warranty_days (Claims::accept). A visit
 * and its first booking have one warranty together. Reads only. Added by hand
 * (batch 24).
 */
final class Warranty
{
    /** The first booking of a job: itself, or the one a free visit belongs to. */
    public static function root(ServiceBooking $booking): ServiceBooking
    {
        return $booking->parent_id === null ? $booking : ServiceBooking::query()->findOrFail($booking->parent_id);
    }

    /** The last moment; null while the work is not done, when nothing was done, and where there is no warranty. */
    public static function until(ServiceBooking $booking): ?CarbonImmutable
    {
        $root = self::root($booking);

        if ($root->state !== ServiceBooking::DONE || $root->done_at === null || $root->result === 'visit_only' || $root->warranty_days < 1) {
            return null;
        }

        $end = CarbonImmutable::instance($root->done_at)->addDays($root->warranty_days);

        foreach (ServiceBooking::query()->where('parent_id', $root->getKey())->where('state', ServiceBooking::DONE)->whereNotNull('done_at')->get(['id', 'done_at', 'warranty_days']) as $visit) {
            $end = $end->max(CarbonImmutable::instance($visit->done_at)->addDays($visit->warranty_days));
        }

        return $end;
    }

    public static function isOn(ServiceBooking $booking): bool
    {
        return self::until($booking)?->isFuture() === true;
    }

    /** What the repaired job gets, when the buyer asked at that moment. */
    public static function daysAfterVisit(ServiceBooking $booking, CarbonInterface $asked): int
    {
        $until = self::until($booking);
        $left = $until === null || $until->lte($asked) ? 0 : (int) ceil($asked->diffInSeconds($until) / 86400);

        return max(WarrantyRules::get('after_visit_days'), $left);
    }
}
