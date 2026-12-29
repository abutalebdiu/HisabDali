<?php

namespace App\Modules\EventProfit\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Models\User;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\EventCosts\Support\EventSums;
use App\Modules\EventMoney\Support\EventMoney;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Access\Access;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * M68.06 What an event left over: what it brought (income that carries its
 * operation: bills less returns, and money kept of one that was called off)
 * less what it cost (EventCosts\Support\EventSums reads the same lines). All
 * out of the ledger, so a paper that was taken back is gone here too, whatever
 * page did it. Things lent for rent (operation gear_hire, M68.05) stand on a
 * line of their own. Nothing is stored and nothing written here. Added by hand
 * (batch 41).
 */
final class ProfitBook
{
    public const REPORT = 'service.events.profit';

    /** What the list can show: events whose bill is made one by one or together, those without a bill yet, those called off, things lent. */
    public const BY = ['event', 'month', 'occasion', 'hall', 'open', 'off', 'hires'];

    /** Money kept of an event that was called off. */
    private const KEPT = '4090';

    private const COLS = [
        'event' => ['guests', 'income', 'cost', 'left', 'percent'], 'month' => ['events', 'guests', 'income', 'cost', 'left', 'percent'], 'occasion' => ['events', 'guests', 'income', 'cost', 'left', 'percent'], 'hall' => ['events', 'guests', 'income', 'cost', 'left', 'percent'],
        'open' => ['guests', 'agreed', 'cost', 'teams'], 'off' => ['kept', 'cost', 'left'], 'hires' => ['income', 'cost', 'left', 'percent'],
    ];

    // ------------------------------------------------------------- reading

    /**
     * Brought, cost and left of some operations.
     *
     * @param  list<string>  $operationIds
     * @return array<string, array{sales: int, kept: int, income: int, cost: int, left: int}> by operation id, paisa
     */
    public static function sums(string $businessId, array $operationIds): array
    {
        $out = array_fill_keys($operationIds, ['sales' => 0, 'kept' => 0, 'income' => 0, 'cost' => 0, 'left' => 0]);

        foreach ($operationIds === [] ? [] : self::income($businessId)->whereIn('ll.operation_id', $operationIds)->groupBy('ll.operation_id', 'a.code')->selectRaw('ll.operation_id::text as op, a.code, sum(ll.credit) - sum(ll.debit) as net')->get() as $r) {
            $out[$r->op][$r->code === self::KEPT ? 'kept' : 'sales'] += (int) $r->net;
            $out[$r->op]['income'] += (int) $r->net;
        }

        foreach ($operationIds === [] ? [] : EventSums::sums($businessId, $operationIds) as $op => $cost) {
            $out[$op]['cost'] = $cost['cost'];
            $out[$op]['left'] = $out[$op]['income'] - $cost['cost'];
        }

        return $out;
    }

    /** What one event brought, by heading, the largest first. @return list<array{code: string, name: string, paisa: int}> */
    public static function headings(EventBooking $booking): array
    {
        $name = app()->getLocale() === 'en' ? 'a.name_en' : 'a.name_bn';

        return self::income((string) $booking->business_id)->where('ll.operation_id', $booking->operation_id)->groupBy('a.code', $name)->havingRaw('sum(ll.credit) - sum(ll.debit) <> 0')->selectRaw("a.code, {$name} as name, sum(ll.credit) - sum(ll.debit) as net")->orderByDesc('net')->get()
            ->map(fn ($r) => ['code' => (string) $r->code, 'name' => (string) $r->name, 'paisa' => (int) $r->net])->all();
    }

    /** What was agreed for events without a bill, without the VAT that will be in it: VAT is not theirs. @param iterable<EventBooking> $bookings @return array<string, int> by booking id */
    public static function agreed(Business $business, iterable $bookings): array
    {
        return array_map(fn (array $m) => $m['total'] - $m['vat'], EventMoney::figuresOf($business, $bookings));
    }

    /** "12.5" percent of what came in; null when nothing came in. */
    public static function percent(int $left, int $income): ?float
    {
        return $income > 0 ? round($left * 100 / $income, 1) : null;
    }

    /**
     * Events by their day (whatever day their papers were written), those called off by the day they were, those without a bill from the first day on, and things lent by the day they went out.
     *
     * @return array{rows: list<array<string, mixed>>, sums: ?array<string, mixed>, best: ?array<string, mixed>, worst: ?array<string, mixed>, whole: array{events: int, off: int, hires: int, all: int}, n: array{open: int, off: int, hires: int}}
     */
    public static function report(Business $business, ReportPeriod $period, string $by): array
    {
        $days = [$period->from->toDateString(), $period->to->toDateString()];
        $rows = ['event' => [], 'open' => [], 'off' => [], 'hires' => self::hires($business, $days)];

        // One without a bill is still to come as a rule, and one that was called off counts by the day that was said.
        $called = [CarbonImmutable::parse($days[0], 'Asia/Dhaka')->startOfDay()->utc(), CarbonImmutable::parse($days[1], 'Asia/Dhaka')->endOfDay()->utc()];
        $of = fn ($q) => $q->where(fn ($w) => $w->where('event_bookings.state', EventBooking::DONE)->whereBetween('event_on', $days))->orWhere(fn ($w) => $w->where('event_bookings.state', EventBooking::CANCELLED)->whereBetween('cancelled_at', $called))
            ->orWhere(fn ($w) => $w->whereIn('event_bookings.state', [EventBooking::HELD, EventBooking::BOOKED])->where('event_on', '>=', $days[0]));

        Bookings::query($business)->where($of)->with(['hall', 'operation'])->orderByDesc('event_on')->orderBy('id')->chunk(500, function (Collection $chunk) use ($business, &$rows) {
            $ops = $chunk->map(fn (EventBooking $b) => (string) $b->operation_id)->all();
            $sums = self::sums((string) $business->getKey(), $ops);
            $open = $chunk->filter(fn (EventBooking $b) => $b->isOpen() && $b->isStanding());
            $agreed = self::agreed($business, $open);
            $teams = EventSums::agreed($open->map(fn (EventBooking $b) => (string) $b->operation_id)->values()->all());

            foreach ($chunk as $b) {
                $of = $sums[(string) $b->operation_id];
                $row = ['name' => Display::date($b->event_on).' · '.$b->title, 'url' => route('panel.event_profits.show', $b), 'events' => 1, 'guests' => (int) $b->guests, 'month' => $b->event_on->format('Y-m'), 'occasion' => $b->occasion, 'occasion_label' => $b->occasionLabel(), 'hall' => (string) $b->hall_id, 'hall_label' => $b->hall_id === null ? (string) __('event_bookings.outside') : (string) $b->hall?->name] + $of;

                if ($b->state === EventBooking::DONE) {
                    $rows['event'][] = $row;
                } elseif ($open->contains($b)) {
                    $rows['open'][] = $row + ['agreed' => $agreed[(string) $b->getKey()] ?? 0, 'teams' => $teams[(string) $b->operation_id] ?? 0];
                } elseif ($of['income'] !== 0 || $of['cost'] !== 0) {
                    $rows['off'][] = $row;
                }
            }
        });

        $events = $rows['event'];
        $left = fn (array $list) => array_sum(array_column($list, 'left'));
        usort($events, fn (array $x, array $y) => $y['left'] <=> $x['left']);
        $shown = isset($rows[$by]) ? $rows[$by] : self::together($rows['event'], $by);

        return [
            'rows' => $shown, 'sums' => $shown === [] ? null : self::total($shown, self::COLS[$by]), 'best' => count($events) > 1 ? $events[0] : null, 'worst' => count($events) > 1 ? $events[count($events) - 1] : null,
            'whole' => ['events' => $left($rows['event']), 'off' => $left($rows['off']), 'hires' => $left($rows['hires']), 'all' => $left($rows['event']) + $left($rows['off']) + $left($rows['hires'])],
            'n' => ['open' => count($rows['open']), 'off' => count($rows['off']), 'hires' => count($rows['hires'])],
        ];
    }

    // --------------------------------------------------------------- paper

    /** @return list<array{key: string, label: string, align?: string, numeric?: bool, money?: bool}> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('event_profits.by.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('event_profits.cols.'.$c), 'numeric' => true, 'align' => 'right', 'money' => ! in_array($c, ['events', 'guests', 'percent'], true)], self::COLS[$by])];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row, string $by): array
    {
        $out = ['name' => (string) $row['name']];

        foreach (self::COLS[$by] as $c) {
            $out[$c] = match ($c) {
                'events', 'guests' => Display::number((int) $row[$c]),
                'percent' => ($n = self::percent((int) $row['left'], (int) $row['income'])) === null ? '' : Display::number($n).'%',
                default => Money::signed((int) $row[$c]),
            };
        }

        return $out;
    }

    /** @param array<string, mixed> $report of report() */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns($by), array_map(fn (array $r) => self::cells($r, $by), $report['rows']), $report['sums'] === null ? null : self::cells(['name' => (string) __('reports.total')] + $report['sums'], $by), $format, true, [(string) __('event_profits.show_word') => (string) __('event_profits.tabs.'.$by)]);
    }

    // -------------------------------------------------------------- inside

    /** @param list<array<string, mixed>> $events @return list<array<string, mixed>> */
    private static function together(array $events, string $by): array
    {
        $rows = [];

        foreach (collect($events)->groupBy($by) as $key => $group) {
            $rows[(string) $key] = ['name' => $by === 'month' ? Display::digits(CarbonImmutable::parse($key.'-01')->format('m-Y')) : $group[0][$by.'_label']] + self::total($group->all(), ['events', 'guests']);
        }

        $by === 'month' ? krsort($rows) : uasort($rows, fn (array $x, array $y) => $y['left'] <=> $x['left']);

        return array_values($rows);
    }

    /** @param list<array<string, mixed>> $rows @param list<string> $more @return array<string, int> */
    private static function total(array $rows, array $more): array
    {
        $keys = array_values(array_unique(['income', 'cost', 'left', ...array_diff($more, ['percent'])]));

        return array_combine($keys, array_map(fn (string $k) => (int) array_sum(array_column($rows, $k)), $keys));
    }

    /** Things lent: rent less the costs that name the hire. @param array{0: string, 1: string} $days @return list<array<string, mixed>> */
    private static function hires(Business $business, array $days): array
    {
        // One that was called off counts by the day that was said, as an event does: the day it was to go out may be still to come.
        $day = "case when h.state = 'cancelled' then (h.cancelled_at at time zone 'Asia/Dhaka')::date else coalesce(h.gone_on, h.out_on, operations.starts_on) end";
        $ops = Operation::query()->withoutGlobalScope('business')->leftJoin('gear_hires as h', 'h.operation_id', '=', 'operations.id')->where('operations.business_id', $business->getKey())->where('operations.operation_type', Operation::GEAR_HIRE)->whereRaw("$day between ? and ?", $days)
            ->orderByRaw("$day desc")->orderByDesc('operations.code')->selectRaw("operations.id, operations.code, operations.title, $day as starts_on")->get();
        $link = Route::has('panel.gear_hires.show') && Access::allows('service.events.hire.view');
        $rows = [];

        foreach ($ops->chunk(500) as $chunk) {
            $sums = self::sums((string) $business->getKey(), $chunk->map(fn (Operation $o) => (string) $o->getKey())->values()->all());

            foreach ($chunk as $o) {
                $of = $sums[(string) $o->getKey()];
                ($of['income'] !== 0 || $of['cost'] !== 0) && $rows[] = ['name' => Display::date(CarbonImmutable::parse(substr((string) $o->starts_on, 0, 10))).' · '.$o->code, 'url' => $link ? route('panel.gear_hires.show', $o->getKey()) : null] + $of;
            }
        }

        return $rows;
    }

    /** Lines on headings of income that carry an operation. */
    private static function income(string $businessId): Builder
    {
        return DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')->where('ll.business_id', $businessId)->whereNotNull('ll.operation_id')->where('a.account_type', 'income')->where('ll.is_closing', false);
    }
}
