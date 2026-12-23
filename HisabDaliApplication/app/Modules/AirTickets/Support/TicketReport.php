<?php

namespace App\Modules\AirTickets\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\AirTickets\Models\AirTicket;
use App\Modules\AirTickets\Models\AirTicketEvent;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** M44.04 What air tickets earned, by month, airline or who sold them, and the sheet of one supplier; both only with service.travel.ticket.cost. Added by hand (batch 27). */
final class TicketReport
{
    public const PROFIT = 'service.travel.ticket_profit';

    public const SUPPLIER = 'service.travel.ticket_supplier';

    public const BY = ['month', 'airline', 'seller'];

    private const SUMS = ['tickets', 'price', 'cost', 'back', 'airline', 'charge', 'profit'];

    /**
     * Tickets count on the day they were issued, refunds and other days on their own day, so the profit is what the
     * books say for the same time (4956 and 4959 less 5990).
     *
     * @return array{rows: list<array<string, mixed>>, sums: array<string, int>}
     */
    public static function profit(Business $business, string $from, string $to, string $by): array
    {
        $id = (string) $business->getKey();
        $key = fn (string $day) => match ($by) {
            'airline' => 's.airline_id', 'seller' => 's.created_by', default => "to_char({$day}, 'YYYY-MM')"
        };
        $sold = DB::table('air_tickets as t')->join('air_ticket_sales as s', 's.id', '=', 't.sale_id')->where('t.business_id', $id)->where('t.state', '!=', 'void')->whereBetween('s.issued_on', [$from, $to])
            ->groupByRaw($key('s.issued_on'))->selectRaw($key('s.issued_on').' as k, count(*) as tickets, sum(t.price_paisa) as price, sum(t.cost_paisa) as cost, 0 as back, 0 as airline, 0 as charge, 0 as own')->get();
        $later = DB::table('air_ticket_events as e')->join('air_tickets as t', 't.id', '=', 'e.ticket_id')->join('air_ticket_sales as s', 's.id', '=', 't.sale_id')->where('e.business_id', $id)->where('e.kind', '!=', AirTicketEvent::VOIDED)->whereNull('e.undone_at')->whereBetween('e.day', [$from, $to])
            ->groupByRaw($key('e.day'))->selectRaw($key('e.day').' as k, 0 as tickets, sum(e.price_paisa) as price, sum(e.cost_paisa) as cost, sum(e.customer_paisa) as back, sum(e.airline_paisa) as airline, sum(e.charge_paisa) as charge, sum(e.own_paisa) as own')->get();

        $rows = $sold->concat($later)->groupBy(fn (object $r) => (string) $r->k)->map(function (Collection $of) {
            $row = array_combine($keys = ['tickets', 'price', 'cost', 'back', 'airline', 'charge', 'own'], array_map(fn (string $c) => (int) $of->sum($c), $keys));

            return ['key' => (string) $of->first()->k, 'profit' => $row['price'] - $row['cost'] + $row['charge'] - $row['own']] + $row;
        });
        $names = match ($by) {
            'airline' => DB::table('airlines')->where('business_id', $id)->pluck('name', 'id')->all(), 'seller' => DB::table('users')->whereIn('id', $rows->keys()->filter()->all())->pluck('name', 'id')->all(), default => []
        };
        $rows = $rows->map(fn (array $r) => ['name' => $by === 'month' ? Fmt::month($r['key']) : (string) ($names[$r['key']] ?? '—')] + $r);
        $rows = $by === 'month' ? $rows->sortKeysDesc() : $rows->sortByDesc('profit');

        return ['rows' => $rows->values()->all(), 'sums' => array_combine(self::SUMS, array_map(fn (string $c) => (int) $rows->sum($c), self::SUMS))];
    }

    /** @return list<array<string, mixed>> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('air_tickets.report.by.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('air_tickets.report.cols.'.$c), 'align' => 'right'] + ($c === 'tickets' ? ['numeric' => true] : ['money' => true]), self::SUMS)];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        return ['name' => (string) ($row['name'] ?? __('reports.total')), 'tickets' => Fmt::count($row['tickets'])] + array_map(Fmt::money(...), array_intersect_key($row, array_flip(array_diff(self::SUMS, ['tickets']))));
    }

    /** @return list<array<string, mixed>> */
    public static function sheetColumns(): array
    {
        $word = fn (string $c) => ['key' => $c, 'label' => (string) __('air_tickets.suppliers.cols.'.$c)];

        return [...array_map($word, ['day', 'number', 'name', 'pnr', 'way']), ...array_map(fn (string $c) => $word($c) + ['money' => true, 'align' => 'right'], ['cost', 'airline', 'net']), $word('matched')];
    }

    /** One ticket of TicketBook::ofSupplier() in words. @return array<string, string> */
    public static function sheetCells(AirTicket $ticket): array
    {
        $s = $ticket->sums;

        return ['day' => Fmt::date($ticket->sale->issued_on->toDateString()), 'number' => (string) $ticket->ticket_number, 'name' => $ticket->name, 'pnr' => (string) $ticket->sale->pnr, 'way' => $ticket->sale->way(),
            'cost' => Fmt::money($s['cost']), 'airline' => Fmt::money($s['airline']), 'net' => Fmt::money($s['cost_left']), 'matched' => $ticket->matched_at === null ? '' : (string) __('air_tickets.suppliers.matched')];
    }

    /** @param Collection<int, AirTicket> $tickets @param array<string, int> $account TicketBook::account() */
    public static function sheet(Business $business, User $user, Party $supplier, ReportPeriod $period, Collection $tickets, array $account, string $format): Response
    {
        $sum = fn (string $of) => Fmt::money((int) $tickets->sum(fn ($t) => $t->sums[$of]));

        return ReportExport::respond($business, $user, ReportRegistry::find(self::SUPPLIER), $period, self::sheetColumns(), $tickets->map(self::sheetCells(...))->all(),
            $tickets->isEmpty() ? null : ['day' => (string) __('reports.total'), 'cost' => $sum('cost'), 'airline' => $sum('airline'), 'net' => $sum('cost_left')], $format, true,
            [(string) __('air_tickets.supplier') => $supplier->name] + array_combine(array_map(fn (string $k) => (string) __('air_tickets.suppliers.account.'.$k), array_keys($account)), array_map(Fmt::money(...), $account)));
    }
}
