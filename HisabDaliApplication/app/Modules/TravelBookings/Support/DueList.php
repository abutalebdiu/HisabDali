<?php

namespace App\Modules\TravelBookings\Support;

use App\Models\Business;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelPackages\Models\TravelGroup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M44.03 All instalments of an agency on one list, and its two reports:
 * bookings by group and money expected by month. A handful of queries
 * however many bookings there are; sums always from the ledger (Payments).
 * Added by hand (batch 27).
 */
final class DueList
{
    public const REPORT_GROUPS = 'service.travel.bookings_by_group';

    public const REPORT_MONTHS = 'service.travel.expected_by_month';

    /**
     * Every instalment that is not paid, the earliest first. Waiting
     * bookings pay nothing yet, so they are not here.
     *
     * @return list<array{booking: TravelBooking, no: int, of: int, due_on: string, paisa: int, paid: int, left: int, state: string}>
     */
    public static function open(Business $business, ?string $groupId = null): array
    {
        $bookings = self::bookings($business)->whereIn('state', TravelBooking::SEATED)->when($groupId, fn ($q) => $q->where('group_id', $groupId))->with(['operation', 'party', 'group', 'dues'])->get();
        $money = Payments::ofMany($bookings);
        $out = [];

        foreach ($bookings as $booking) {
            $rows = $money[(string) $booking->getKey()]['rows'];
            // Paid in another way (the page of collections): nothing is left though the days say so.
            $left = $money[(string) $booking->getKey()]['left'];

            foreach ($rows as $row) {
                if ($row['left'] > 0 && $left > 0) {
                    $out[] = ['booking' => $booking, 'of' => count($rows)] + $row;
                }
            }
        }

        usort($out, fn (array $a, array $b) => [$a['due_on'], $a['booking']->number(), $a['no']] <=> [$b['due_on'], $b['booking']->number(), $b['no']]);

        return $out;
    }

    /** @param list<array<string, mixed>> $rows of open() @return array<string, array{n: int, paisa: int}> late, today, soon, ahead */
    public static function sums(array $rows): array
    {
        $sums = array_fill_keys(['late', 'today', 'soon', 'ahead'], ['n' => 0, 'paisa' => 0]);

        foreach ($rows as $row) {
            $sums[$row['state']]['n']++;
            $sums[$row['state']]['paisa'] += $row['left'];
        }

        return $sums;
    }

    /**
     * Bookings by group: who booked, what it comes to, what is paid and what
     * is still to come.
     *
     * @return list<array{group: TravelGroup, bookings: int, people: int, waiting: int, cancelled: int, total: int, paid: int, left: int, held: int}>
     */
    public static function byGroup(Business $business, bool $past = false): array
    {
        $groups = TravelGroup::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['operation'])
            ->when(! $past, fn ($q) => $q->whereIn('state', [TravelGroup::PLANNED, TravelGroup::ACTIVE, TravelGroup::TRAVELLING]))->orderBy('departs_on')->orderBy('name')->get();
        $bookings = self::bookings($business)->whereIn('group_id', $groups->modelKeys())->with('dues')->withCount('lines')->get();
        $money = Payments::ofMany($bookings);
        $byGroup = $bookings->groupBy(fn (TravelBooking $b) => (string) $b->group_id);
        $out = [];

        foreach ($groups as $group) {
            $mine = $byGroup->get((string) $group->getKey(), collect());
            $row = ['group' => $group, 'bookings' => 0, 'people' => 0, 'waiting' => 0, 'cancelled' => 0, 'total' => 0, 'paid' => 0, 'left' => 0, 'held' => 0];

            foreach ($mine as $booking) {
                $sum = $money[(string) $booking->getKey()];
                // What is held of a cancelled booking is still owed to its customer.
                $row['held'] += $sum['held'];

                if (in_array($booking->state, TravelBooking::SEATED, true)) {
                    $row['bookings']++;
                    $row['people'] += $booking->lines_count;
                    $row['total'] += $sum['total'];
                    $row['paid'] += min($sum['paid'], $sum['total']);
                    $row['left'] += $sum['left'];
                } else {
                    $row[$booking->state]++;
                }
            }

            $out[] = $row;
        }

        return $out;
    }

    /**
     * Money that should come in, by month of the instalments: what is late
     * first, then the month of today and those after it.
     *
     * @return list<array{month: string, n: int, paisa: int}> month: late or "2027-01"
     */
    public static function byMonth(Business $business): array
    {
        $today = BookingSettings::today();
        $out = ['late' => ['month' => 'late', 'n' => 0, 'paisa' => 0]];
        $month = CarbonImmutable::parse($today)->startOfMonth();

        for ($i = 0; $i < (int) BookingSettings::get('months'); $i++) {
            $key = $month->addMonths($i)->format('Y-m');
            $out[$key] = ['month' => $key, 'n' => 0, 'paisa' => 0];
        }

        foreach (self::open($business) as $row) {
            $key = $row['due_on'] < $today ? 'late' : substr($row['due_on'], 0, 7);
            $out[$key] ??= ['month' => $key, 'n' => 0, 'paisa' => 0];
            $out[$key]['n']++;
            $out[$key]['paisa'] += $row['left'];
        }

        $late = $out['late'];
        unset($out['late']);
        ksort($out);

        return [$late, ...array_values($out)];
    }

    /** What is held for all bookings, by the lines of the ledger: the same as Σ held of the bookings. */
    public static function heldInBooks(Business $business): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->where('a.code', Payments::HELD)
            ->whereIn('l.operation_id', DB::table('travel_bookings')->where('business_id', $business->getKey())->select('operation_id'))->selectRaw('coalesce(sum(l.credit), 0) - coalesce(sum(l.debit), 0) as n')->value('n');
    }

    private static function bookings(Business $business): Builder
    {
        return TravelBooking::query()->withoutGlobalScope('business')->where('travel_bookings.business_id', $business->getKey());
    }
}
