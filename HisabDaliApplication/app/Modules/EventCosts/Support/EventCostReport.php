<?php

namespace App\Modules\EventCosts\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** M68.04 Costs of events by month or by event, a column for each kind; by the day a cost was written for, out of the ledger. Reads only. Added by hand (batch 40). */
final class EventCostReport
{
    public const REPORT = 'service.events.costs';

    public const BY = ['month', 'event'];

    /** @return array{rows: list<array<string, mixed>>, sums: ?array<string, int>} */
    public static function report(Business $business, ReportPeriod $period, string $by): array
    {
        $lines = EventSums::base((string) $business->getKey())->join('event_bookings as b', 'b.operation_id', '=', 'll.operation_id')->whereBetween('ll.entry_date', [$period->from->toDateString(), $period->to->toDateString()])
            ->when($by === 'month', fn ($q) => $q->groupByRaw('1, 2, 3')->selectRaw("to_char(ll.entry_date, 'YYYY-MM') as k, '' as name, a.code, sum(ll.debit) - sum(ll.credit) as net"),
                fn ($q) => $q->groupByRaw('1, 2, 3')->selectRaw("b.event_on::text || '|' || b.id::text as k, b.title as name, a.code, sum(ll.debit) - sum(ll.credit) as net"))->get();
        $rows = [];

        foreach ($lines as $l) {
            $rows[$l->k] ??= ['key' => $l->k, 'name' => $by === 'month' ? Fmt::month($l->k) : Fmt::date(substr($l->k, 0, 10)).' · '.$l->name] + EventSums::none();
            $rows[$l->k][EventSums::kind((string) $l->code)] += (int) $l->net;
            $rows[$l->k]['cost'] += (int) $l->net;
        }

        ksort($rows);
        $rows = array_values(array_filter($rows, fn (array $r) => array_filter(array_intersect_key($r, EventSums::none())) !== []));

        return ['rows' => $rows, 'sums' => $rows === [] ? null : array_combine($keys = array_keys(EventSums::none()), array_map(fn (string $k) => array_sum(array_column($rows, $k)), $keys))];
    }

    /** @return list<array{key: string, label: string, align?: string, numeric?: bool, money?: bool}> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('event_costs.report.by.'.$by)], ...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __($k === 'cost' ? 'event_costs.total' : 'event_costs.kinds.'.$k), 'numeric' => true, 'align' => 'right', 'money' => true], array_keys(EventSums::none()))];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        return ['name' => $row['name']] + array_map(fn ($n) => $n === 0 ? '' : Money::signed((int) $n), array_intersect_key($row, EventSums::none()));
    }

    /** @param array{rows: list<array<string, mixed>>, sums: ?array<string, int>} $report */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns($by), array_map(self::cells(...), $report['rows']), $report['sums'] === null ? null : self::cells(['name' => (string) __('reports.total')] + $report['sums']), $format, true, [(string) __('event_costs.report.by_word') => (string) __('event_costs.report.by.'.$by)]);
    }

    /** The owner deletes the account: words about teams and what was bought in the closed books go. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('event_teams')->whereIn('business_id', clone $closed)->update(['usual_rate' => null, 'note' => null]);
        DB::table('event_team_jobs')->whereIn('business_id', clone $closed)->update(['words' => null]);
        DB::table('event_buy_rows')->whereIn('business_id', clone $closed)->delete();
    }
}
