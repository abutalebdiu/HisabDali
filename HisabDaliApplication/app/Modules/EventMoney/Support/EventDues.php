<?php

namespace App\Modules\EventMoney\Support;

use App\Models\Business;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\GearHires\Support\Hires;
use App\Modules\Sales\Support\SalesBook;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** M68.03 What was asked of an event, by when, and what of it is paid: worked out from the rules of the booking and the money, never stored. Money pays the advance first. Reads only. Added by hand (batch 40). */
final class EventDues
{
    public const TABS = ['all', 'advance', 'week', 'late', 'back'];

    /**
     * @param  array{total: int, paid: int}  $money  EventMoney::figures()
     * @return list<array{kind: string, asked: int, by: ?string, paid: int, left: int, late: bool}>
     */
    public static function of(EventBooking $booking, array $money, Business $business): array
    {
        if (! in_array($booking->state, [EventBooking::BOOKED, EventBooking::DONE], true) || $money['total'] <= 0) {
            return [];
        }

        $rules = EventRules::ofBooking($booking, $business);
        $today = EventBooking::today();
        $advance = EventRules::advance($rules, $money['total']);
        $rows = [['advance', $advance, $booking->booked_at?->setTimezone('Asia/Dhaka')->toDateString()], ['rest', $money['total'] - $advance, EventRules::restDay($rules, $booking->event_on->toDateString())]];
        $paid = $money['paid'];
        $out = [];

        foreach ($rows as [$kind, $asked, $by]) {
            if ($asked > 0) {
                $got = max(0, min($asked, $paid));
                $paid -= $got;
                $out[] = ['kind' => $kind, 'asked' => $asked, 'by' => $by, 'paid' => $got, 'left' => $asked - $got, 'late' => $asked > $got && $by !== null && $by < $today];
            }
        }

        return $out;
    }

    /**
     * The list of a tab: who owes what, the event that comes first on top.
     *
     * @return array{rows: Collection<int, array{booking: EventBooking, money: array<string, int>, dues: list<array<string, mixed>>, sum: int, by: ?string}>, sum: int}
     */
    public static function board(Business $business, string $tab): array
    {
        $today = EventBooking::today();
        $week = CarbonImmutable::parse($today)->addDays(7)->toDateString();
        // Of those that are over only the customers whose account is not even can owe something or have money here, or who
        // have more than one event or things lent (batch 41): what is owed for one and the advance for another can come out even.
        $uneven = array_keys(array_filter(SalesBook::receivables((string) $business->getKey()), fn (int $paisa) => $paisa !== 0));
        $many = Bookings::query($business)->where('state', '!=', EventBooking::HELD)->groupBy('party_id')->havingRaw('count(*) > 1')->select('party_id')->toBase();
        $bookings = Bookings::query($business)->with(['party', 'operation', 'hall', 'shift'])->where(fn ($q) => $q->where('state', EventBooking::BOOKED)
            ->orWhere(fn ($d) => $d->whereIn('state', [EventBooking::DONE, EventBooking::CANCELLED])->where(fn ($p) => $p->whereIn('party_id', $uneven)->orWhereIn('party_id', $many)->orWhereIn('party_id', Hires::query($business)->select('party_id')->toBase()))))->orderBy('event_on')->orderBy('id')->get();
        $money = EventMoney::figuresOf($business, $bookings);
        $rows = collect();

        foreach ($bookings as $booking) {
            $m = $money[(string) $booking->getKey()];
            $dues = self::of($booking, $m, $business);
            $open = array_values(array_filter($dues, fn (array $d) => $d['left'] > 0));
            $hit = match ($tab) {
                'advance' => array_values(array_filter($open, fn (array $d) => $d['kind'] === 'advance' && $booking->state === EventBooking::BOOKED)),
                'week' => array_values(array_filter($open, fn (array $d) => $d['by'] !== null && $d['by'] >= $today && $d['by'] <= $week)),
                'late' => array_values(array_filter($open, fn (array $d) => $d['late'])),
                'back' => $m['over'] > 0 ? [['left' => $m['over'], 'by' => null]] : [],
                default => $open,
            };

            $hit === [] || $rows->push(['booking' => $booking, 'money' => $m, 'dues' => $dues, 'sum' => array_sum(array_column($hit, 'left')), 'by' => $hit[0]['by']]);
        }

        return ['rows' => $rows, 'sum' => (int) $rows->sum('sum')];
    }
}
