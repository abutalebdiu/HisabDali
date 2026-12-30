<?php

namespace App\Modules\MessPeople\Support;

use App\Models\Business;
use App\Modules\Mess\Models\MessSeat;
use App\Modules\Mess\Models\MessSeatRent;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessException;
use App\Modules\MessMoney\Support\Months;
use Carbon\CarbonImmutable;

/**
 * M54.05 A new rent of a seat has a first month. Months before it keep the old
 * one, so a month that is still open does not follow the new rent. The only
 * writer of mess_seat_rents; mess_seats.rent_paisa is the newest rent. Runs
 * inside the lock and the transaction of Rooms. Added by hand (batch 51).
 */
final class SeatRents
{
    /** How many months back a rent may begin while no month is closed. */
    private const BACK = 11;

    /** Months a new rent may begin in, newest first: the next one, this one and the open ones before. @return array<string, string> */
    public static function months(Business $business): array
    {
        $now = CarbonImmutable::parse(Mess::thisMonth().'-01');
        $closed = self::closed($business);
        $out = [];

        for ($m = $now->addMonth(), $i = -1; $i <= self::BACK && ($closed === null || $m->format('Y-m') > $closed); $m = $m->subMonth(), $i++) {
            $out[$m->format('Y-m')] = Months::label($m->format('Y-m'));
        }

        return $out;
    }

    /** The month the form offers: the one the newest rent began in while it can still be changed, else this one. */
    public static function offered(MessSeat $seat, array $months): string
    {
        $from = (string) $seat->rents->last()?->from_month;

        return isset($months[$from]) ? $from : (isset($months[Mess::thisMonth()]) ? Mess::thisMonth() : (string) array_key_first($months));
    }

    /** $month: null = as offered(). Returns whether anything changed. @throws MessException rent_month */
    public static function set(Business $business, MessSeat $seat, ?int $rent, ?string $month): bool
    {
        $months = self::months($business);
        $rows = $seat->rents()->get();
        $seat->setRelation('rents', $rows);
        $month ??= self::offered($seat, $months);

        if (! isset($months[$month])) {
            throw new MessException('mess_people.errors.rent_month', 'rent_from');
        }

        // The same rent is a change only when its first month, still open, is moved.
        $from = (string) $rows->last()?->from_month;

        if ($rent === $seat->rent_paisa && ($rows->isEmpty() || $from === $month || ! isset($months[$from]))) {
            return false;
        }
        if ($rows->isEmpty()) {
            self::line($seat, MessSeatRent::BEFORE, $seat->rent_paisa);
        }

        // It holds from its first month on; what was planned after that goes. The same rent from a later month: the wrong first month goes too.
        $seat->rents()->where('from_month', '>=', $rent === $seat->rent_paisa && isset($months[$from]) ? min($month, $from) : $month)->delete();
        self::line($seat, $month, $rent);
        $seat->forceFill(['rent_paisa' => $rent])->save();
        $seat->unsetRelation('rents');

        return true;
    }

    private static function line(MessSeat $seat, string $month, ?int $rent): void
    {
        (new MessSeatRent)->forceFill(['business_id' => $seat->business_id, 'seat_id' => $seat->getKey(), 'from_month' => $month, 'rent_paisa' => $rent])->save();
    }

    private static function closed(Business $business): ?string
    {
        $last = Months::last($business);

        return $last === null ? null : trim((string) $last->month);
    }
}
