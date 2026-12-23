<?php

namespace App\Modules\LaundryWork\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Models\LaundryPiece;
use App\Modules\LaundryWork\Models\LaundryMove;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M43.03 The work of a laundry in numbers: orders and pieces by day and
 * whether they were ready in time, where the clothes are now, and what each
 * member pressed. Counts only: no names of customers, no money, and no pay
 * follows from it. Reads only. Added by hand (batch 27).
 */
final class WorkReport
{
    public const REPORT = 'service.laundry.work';

    public const BY = ['day', 'step', 'member'];

    private const COLS = [
        'day' => ['taken', 'pieces', 'ready', 'in_time', 'late', 'share', 'delivered'],
        'step' => ['pieces', 'orders'],
        'member' => ['stepped', 'done', 'given'],
    ];

    /** @return array{rows: list<array<string, mixed>>, sums: ?array<string, mixed>} */
    public static function report(Business $business, ReportPeriod $period, string $by): array
    {
        $rows = match ($by) {
            'day' => self::days($business, $period), 'step' => self::now($business), default => self::members($business, $period)
        };
        $sums = [];

        foreach ($rows === [] ? [] : self::COLS[$by] as $col) {
            $sums[$col] = $col === 'share' ? self::share(array_sum(array_column($rows, 'in_time')), array_sum(array_column($rows, 'ready'))) : array_sum(array_column($rows, $col));
        }

        // An order can be at two steps at once, so its rows cannot be added up.
        if ($by === 'step' && $sums !== []) {
            $sums['orders'] = null;
        }

        return ['rows' => $rows, 'sums' => $sums === [] ? null : $sums];
    }

    /** @return list<array{key: string, label: string, align?: string, numeric?: bool}> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('laundry_work.report.by.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('laundry_work.report.cols.'.$c), 'numeric' => true, 'align' => 'right'], self::COLS[$by])];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row, string $by): array
    {
        $show = fn (string $c) => $row[$c] === null ? '-' : Display::number($row[$c]).($c === 'share' ? '%' : '');

        return (isset($row['name']) ? ['name' => $row['name']] : []) + array_combine(self::COLS[$by], array_map($show, self::COLS[$by]));
    }

    /** @param array{rows: list<array<string, mixed>>, sums: ?array<string, mixed>} $report */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns($by), array_map(fn (array $r) => self::cells($r, $by), $report['rows']), $report['sums'] === null ? null : ['name' => __('reports.total')] + self::cells($report['sums'], $by), $format, true, [(string) __('laundry_work.report.by_word') => (string) __('laundry_work.report.by.'.$by)]);
    }

    /** By the day in Dhaka: taken in on it, ready on it (in time or late by what was agreed), all handed over on it. @return list<array<string, mixed>> */
    private static function days(Business $business, ReportPeriod $period): array
    {
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $orders = DB::table('laundry_orders')->where('business_id', $business->getKey())->where('state', '!=', LaundryOrder::CANCELLED);
        $on = fn (string $column) => "({$column} AT TIME ZONE 'Asia/Dhaka')::date";
        $between = fn (string $column) => (clone $orders)->whereRaw($on($column).' BETWEEN ? AND ?', [$from, $to])->groupByRaw($on($column));
        // The agreed hour, or the end of the agreed day.
        $end = "COALESCE(due_at, (due_on + 1)::timestamp AT TIME ZONE 'Asia/Dhaka')";
        $days = [];

        foreach ((clone $orders)->whereBetween('taken_on', [$from, $to])->groupBy('taken_on')->selectRaw('taken_on::text as day, count(*) as n, sum((select count(*) from laundry_pieces p where p.order_id = laundry_orders.id)) as pieces')->get() as $row) {
            $days[$row->day] = ['taken' => (int) $row->n, 'pieces' => (int) $row->pieces];
        }

        foreach ($between('ready_at')->selectRaw($on('ready_at')."::text as day, count(*) as n, count(*) filter (where ready_at <= {$end}) as in_time")->get() as $row) {
            $days[$row->day] = ($days[$row->day] ?? []) + ['ready' => (int) $row->n, 'in_time' => (int) $row->in_time, 'late' => (int) $row->n - (int) $row->in_time];
        }

        foreach ($between('delivered_at')->selectRaw($on('delivered_at').'::text as day, count(*) as n')->get() as $row) {
            $days[$row->day] = ($days[$row->day] ?? []) + ['delivered' => (int) $row->n];
        }

        ksort($days);

        return array_values(array_map(function (string $day) use ($days) {
            $row = $days[$day] + ['taken' => 0, 'pieces' => 0, 'ready' => 0, 'in_time' => 0, 'late' => 0, 'delivered' => 0];

            return ['name' => Display::date(CarbonImmutable::parse($day)), 'share' => self::share($row['in_time'], $row['ready'])] + $row;
        }, array_keys($days)));
    }

    /** Where the clothes are now; the period has no say here. @return list<array<string, mixed>> */
    private static function now(Business $business): array
    {
        $found = DB::table('laundry_pieces')->join('laundry_orders', 'laundry_orders.id', '=', 'laundry_pieces.order_id')->where('laundry_pieces.business_id', $business->getKey())
            ->where('laundry_orders.state', '!=', LaundryOrder::CANCELLED)->where('laundry_pieces.state', '!=', LaundryPiece::GIVEN)
            ->groupBy('laundry_pieces.state', 'laundry_pieces.step')->selectRaw('laundry_pieces.state, laundry_pieces.step, count(*) as pieces, count(distinct order_id) as orders')->get()
            ->keyBy(fn ($r) => $r->state === LaundryPiece::WORKING ? (string) $r->step : $r->state);
        $steps = array_values(array_unique([...WorkSteps::of($business), ...array_intersect(WorkSteps::ALL, $found->keys()->all())]));
        $rows = [];

        foreach ([LaundryPiece::IN, ...$steps, LaundryPiece::DONE, LaundryPiece::MISSING, LaundryPiece::DAMAGED] as $key) {
            isset($found[$key]) && $rows[] = ['name' => (string) __((in_array($key, WorkSteps::ALL, true) ? 'laundry_work.at.' : 'laundry_work.pieces.').$key), 'pieces' => (int) $found[$key]->pieces, 'orders' => (int) $found[$key]->orders];
        }

        return $rows;
    }

    /** What members pressed, by pieces; a press that was taken back does not count. @return list<array<string, mixed>> */
    private static function members(Business $business, ReportPeriod $period): array
    {
        $of = fn (string ...$kinds) => 'coalesce(sum(pieces) filter (where kind in (\''.implode("', '", $kinds).'\')), 0)';

        return DB::table('laundry_moves')->join('users', 'users.id', '=', 'laundry_moves.made_by')->where('business_id', $business->getKey())->whereNull('undone_at')
            ->whereRaw("(made_at AT TIME ZONE 'Asia/Dhaka')::date BETWEEN ? AND ?", [$period->from->toDateString(), $period->to->toDateString()])
            ->groupBy('users.id', 'users.name')->selectRaw("users.name, {$of(LaundryMove::STEP)} as stepped, {$of(LaundryMove::READY)} as done, {$of(LaundryMove::GIVE)} as given")->orderBy('users.name')->get()
            ->map(fn ($r) => ['name' => (string) $r->name, 'stepped' => (int) $r->stepped, 'done' => (int) $r->done, 'given' => (int) $r->given])->all();
    }

    private static function share(int $part, int $all): ?int
    {
        return $all === 0 ? null : (int) round($part * 100 / $all);
    }
}
