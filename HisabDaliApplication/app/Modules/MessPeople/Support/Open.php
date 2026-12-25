<?php

namespace App\Modules\MessPeople\Support;

use App\Models\Business;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessException;
use App\Support\Display;
use Carbon\CarbonImmutable;

/**
 * M54.01 Who came, left or moved changes the parts of everybody from that day
 * on. A month that was closed (MessMoney\Support\Months) has its parts in the
 * books already, so such a day is refused. Added by hand (batch 33).
 */
final class Open
{
    /** Nothing changes in a closed month when something is different from this day on. $until = the last day that changes, today when empty. @throws MessException closed */
    public static function from(Business $business, string $day, ?string $until = null, string $field = 'day'): void
    {
        $months = \App\Modules\MessMoney\Support\Months::class;

        if (! class_exists($months)) {
            return;
        }

        $last = min($until ?? Mess::today(), Mess::today());

        for ($at = CarbonImmutable::parse($day)->startOfMonth(); $at->toDateString() <= $last; $at = $at->addMonth()) {
            if ($months::isClosed($business, $at->format('Y-m'))) {
                throw new MessException('mess_people.errors.closed', $field, ['month' => self::label($at->format('Y-m'))]);
            }
        }
    }

    /** "ডিসেম্বর ২০২৬" */
    public static function label(string $month): string
    {
        return __('mess.months.'.(int) substr($month, 5, 2)).' '.Display::number(substr($month, 0, 4));
    }
}
