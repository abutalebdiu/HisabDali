<?php

namespace App\Modules\HotelReports\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Models\User;
use App\Modules\HotelAgents\Models\HotelAgent;
use App\Modules\HotelAgents\Support\Commissions;
use App\Modules\HotelBills\Support\StayMoney;
use App\Modules\HotelRooms\Models\HotelRoom;
use App\Modules\HotelRooms\Support\Rooms;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Models\HotelStayNight;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M69.06 How full the rooms were and what they brought.
 *
 *  - Slept: nights that are kept, of a guest who is in the house or has left;
 *    never one that was booked only, called off or not come to.
 *  - Could be sold: each night of each room that was there and not shut; a
 *    night that was slept counts always. A room is there from the day it was
 *    written or its first guest, whichever is earlier, until it is put away.
 *  - Income by night: the price that was agreed for the night, by the day of
 *    the night. What was billed is another sum: out of the ledger, by the day
 *    of the bill, less discount and returns, without VAT.
 *
 * Every way of adding up (day, month, kind, room, who sent the guest) runs
 * over the same nights, so the sums are the same (tested). Nothing is stored.
 * Reads only. Added by hand (batch 41).
 */
final class Occupancy
{
    public const REPORT = 'service.hotel.occupancy';

    public const BY = ['day', 'month', 'type', 'room', 'source'];

    private const COLS = ['could', 'sold', 'percent', 'income', 'average', 'each'];

    /** Nights that could be sold are not anybody's who sends guests: his share of the nights slept is shown. */
    private const SOURCE = ['sold', 'share', 'income', 'average'];

    private const MONEY = ['income', 'average', 'each'];

    /** @return array{rows: list<array{name: string, could: int, sold: int, income: int, all: int}>, sums: ?array{could: int, sold: int, income: int, all: int}, unpriced: int} */
    public static function report(Business $business, ReportPeriod $period, string $by): array
    {
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $nights = HotelStayNight::query()->withoutGlobalScope('business')->kept()->join('hotel_stays as s', 's.id', '=', 'hotel_stay_nights.stay_id')->where('hotel_stay_nights.business_id', $business->getKey())->whereBetween('night', [$from, $to])->whereIn('s.state', [HotelStay::IN, HotelStay::OUT])
            ->toBase()->get(['hotel_stay_nights.room_id', 'hotel_stay_nights.night', 'hotel_stay_nights.price_paisa', 'hotel_stay_nights.list_paisa', 's.agent_id']);
        $rooms = Rooms::sorted(Rooms::query($business)->with('type')->get());
        $slept = $nights->keyBy(fn ($n) => $n->room_id.'|'.substr((string) $n->night, 0, 10));
        $rows = $by === 'source' ? self::sources($business, $nights) : self::cells($business, $rooms, $slept, $from, $to, $by);
        $total = fn (string $k) => (int) array_sum(array_column($rows, $k));

        return ['rows' => $rows, 'sums' => $rows === [] ? null : ['could' => $total('could'), 'sold' => $total('sold'), 'income' => $total('income'), 'all' => $nights->count()], 'unpriced' => $nights->filter(fn ($n) => (int) $n->price_paisa === 0 && $n->list_paisa === null)->count()];
    }

    /**
     * What stands in the books of these days for stays: rooms and the rest billed (less discount and returns, without VAT), money kept of those who did not come, commission of agents.
     *
     * @return array{rooms: int, rest: int, kept: int, commission: int}
     */
    public static function books(Business $business, ReportPeriod $period): array
    {
        $rows = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('operations as o', 'o.id', '=', 'l.operation_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')->leftJoin('vouchers as r', 'r.id', '=', 'v.ref_voucher_id')
            ->where('l.business_id', $business->getKey())->where('o.operation_type', Operation::HOTEL_STAY)->where('l.is_closing', false)->whereBetween('l.entry_date', [$period->from->toDateString(), $period->to->toDateString()])
            ->where(fn ($q) => $q->where('a.account_type', 'income')->orWhere('a.code', Commissions::ACCOUNT))
            ->groupByRaw("a.code, a.account_type, coalesce(v.meta->>'hotel_kind', r.meta->>'hotel_kind')")->selectRaw("a.code, a.account_type, coalesce(v.meta->>'hotel_kind', r.meta->>'hotel_kind') as kind, sum(l.credit) - sum(l.debit) as net")->get();
        $out = ['rooms' => 0, 'rest' => 0, 'kept' => 0, 'commission' => 0];

        foreach ($rows as $r) {
            $key = match (true) {
                (string) $r->code === Commissions::ACCOUNT => 'commission', (string) $r->code === StayMoney::KEPT => 'kept', $r->kind === StayMoney::ROOMS => 'rooms', default => 'rest'
            };
            $out[$key] += $key === 'commission' ? -(int) $r->net : (int) $r->net;
        }

        return $out;
    }

    /** "62.5" percent; null when there was nothing to sell. */
    public static function percent(int $part, int $all): ?float
    {
        return $all > 0 ? round($part * 100 / $all, 1) : null;
    }

    /** @return list<array<string, mixed>> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('hotel_reports.by.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('hotel_reports.cols.'.$c), 'money' => in_array($c, self::MONEY, true), 'numeric' => true, 'align' => 'right'], self::colsOf($by))];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cellsOf(array $row, string $by): array
    {
        $out = ['name' => (string) ($row['name'] ?? '')];

        foreach (self::colsOf($by) as $c) {
            $percent = fn (?float $n) => $n === null ? '' : Display::number($n).'%';
            $out[$c] = match ($c) {
                'percent' => $percent(self::percent($row['sold'], $row['could'])), 'share' => $percent(self::percent($row['sold'], $row['all'])),
                'income' => Money::show($row['income']), 'average' => $row['sold'] > 0 ? Money::show(intdiv($row['income'], $row['sold'])) : '', 'each' => $row['could'] > 0 ? Money::show(intdiv($row['income'], $row['could'])) : '',
                default => Display::number($row[$c]),
            };
        }

        return $out;
    }

    /** @param array<string, mixed> $report of report() @param bool $money may see sums */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, array $report, bool $money, string $format): Response
    {
        $strip = fn (array $row) => $money ? $row : array_diff_key($row, array_flip(self::MONEY));

        return ReportExport::respond($business, $user, $entry, $period, array_values(array_filter(self::columns($by), fn (array $c) => $money || ! ($c['money'] ?? false))), array_map(fn (array $r) => $strip(self::cellsOf($r, $by)), $report['rows']),
            $report['sums'] === null ? null : ['name' => (string) __('reports.total')] + $strip(self::cellsOf($report['sums'], $by)), $format, $money, [(string) __('hotel_reports.by_word') => (string) __('hotel_reports.by.'.$by)]);
    }

    // -------------------------------------------------------------- inside

    /** @return list<string> */
    private static function colsOf(string $by): array
    {
        return $by === 'source' ? self::SOURCE : self::COLS;
    }

    /** Every room in every night, put together by day, month, kind or room. @param Collection<int, HotelRoom> $rooms @param Collection<string, object> $slept @return list<array<string, mixed>> */
    private static function cells(Business $business, Collection $rooms, Collection $slept, string $from, string $to, string $by): array
    {
        $shuts = Rooms::shuts($business, $from, $to);
        $first = HotelStayNight::query()->withoutGlobalScope('business')->kept()->where('business_id', $business->getKey())->groupBy('room_id')->selectRaw('room_id::text as room, min(night)::text as day')->toBase()->pluck('day', 'room');
        $days = array_map(fn ($d) => $d->toDateString(), CarbonPeriod::create($from, $to)->toArray());
        $rows = [];
        // Once for each room, not for each of its nights: a year of a big hotel is many thousand of them.
        $known = $rooms->map(fn (HotelRoom $room) => [$room, $id = (string) $room->getKey(), min($room->created_at->copy()->setTimezone('Asia/Dhaka')->toDateString(), substr((string) ($first[$id] ?? '9999-12-31'), 0, 10)), $room->archived_at?->setTimezone('Asia/Dhaka')->toDateString()])->all();

        foreach ($days as $day) {
            foreach ($known as [$room, $id, $there, $away]) {
                $night = $slept->get($id.'|'.$day);
                $could = $night !== null || ($day >= $there && ($away === null || $day < $away) && $shuts->get($id)?->first(fn ($s) => $s->covers($day)) === null);

                if (! $could) {
                    continue;
                }

                [$key, $name] = match ($by) {
                    'day' => [$day, $day], 'month' => [substr($day, 0, 7), substr($day, 0, 7)], 'type' => [(string) $room->type_id, (string) $room->type?->name], default => [$id, $room->label()]
                };
                $rows[$key] ??= ['name' => $name, 'could' => 0, 'sold' => 0, 'income' => 0, 'all' => $slept->count()];
                $rows[$key]['could']++;
                $rows[$key]['sold'] += $night === null ? 0 : 1;
                $rows[$key]['income'] += (int) ($night->price_paisa ?? 0);
            }
        }

        in_array($by, ['day', 'month'], true) && $rows = array_map(fn (array $r) => ['name' => Display::digits(implode('-', array_reverse(explode('-', $r['name']))))] + $r, $rows);

        return array_values($rows);
    }

    /** @param Collection<int, object> $nights @return list<array<string, mixed>> */
    private static function sources(Business $business, Collection $nights): array
    {
        $names = HotelAgent::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with('party')->get()->mapWithKeys(fn (HotelAgent $a) => [(string) $a->getKey() => $a->label()]);
        $rows = [];

        foreach ($nights->groupBy(fn ($n) => (string) $n->agent_id) as $id => $group) {
            $rows[] = ['name' => $id === '' ? (string) __('hotel_reports.own') : (string) ($names[$id] ?? ''), 'could' => 0, 'sold' => $group->count(), 'income' => (int) $group->sum('price_paisa'), 'all' => $nights->count()];
        }

        usort($rows, fn (array $x, array $y) => $y['sold'] <=> $x['sold']);

        return $rows;
    }
}
