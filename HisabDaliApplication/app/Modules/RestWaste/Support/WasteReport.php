<?php

namespace App\Modules\RestWaste\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\RestWaste\Models\RestWaste;
use App\Modules\Stock\Support\StockQty;
use App\Support\Display;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M82.04 Wasted food by day, by dish or raw material (what is thrown away often on top) and by reason. Food of the staff has columns or a line of its own and is in no total of waste. What it did cost is only for who sees recipes. Reads only. Added by hand (batch 46). */
final class WasteReport
{
    public const REPORT = 'service.restaurant.waste';

    public const BY = ['day', 'thing', 'reason'];

    /** @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} ready to show */
    public static function report(Business $b, ReportPeriod $period, string $by): array
    {
        $rows = Waste::query($b)->standing()->whereBetween('rest_wastes.day', [$period->from->toDateString(), $period->to->toDateString()])->toBase()
            ->selectRaw('rest_wastes.day, rest_wastes.kind, rest_wastes.item_id, rest_wastes.name, rest_wastes.reason, rest_wastes.qty, '.RestWaste::costSql().' as cost')->orderBy('rest_wastes.day')->orderBy('rest_wastes.created_at')->orderBy('rest_wastes.line_no')->get();
        [$staff, $waste] = $rows->partition(fn (object $r) => $r->reason === Waste::STAFF);

        return match ($by) {
            'thing' => self::things($b, $waste, $staff),
            'reason' => self::reasons($waste, $staff),
            default => self::days($rows, $waste, $staff),
        };
    }

    /** Dishes and things thrown away more than once in these days, the most often first. @return list<array{name: string, times: int}> */
    public static function often(Business $b, string $from, string $to, int $most = 3): array
    {
        return Waste::query($b)->standing()->whereBetween('rest_wastes.day', [$from, $to])->where('reason', '!=', Waste::STAFF)->toBase()->groupBy('rest_wastes.item_id')->selectRaw('max(rest_wastes.name) as name, count(*) as times')->havingRaw('count(*) > 1')->orderByDesc('times')->orderBy('name')->limit($most)->get()
            ->map(fn (object $r) => ['name' => (string) $r->name, 'times' => (int) $r->times])->all();
    }

    /** @param array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} $report */
    public static function respond(Business $b, User $user, array $entry, ReportPeriod $period, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($b, $user, $entry, $period, $report['columns'], $report['rows'], $report['totals'], $format, Waste::seesCost(), [(string) __('rest_waste.report.by_word') => (string) __('rest_waste.report.by.'.$by)]);
    }

    /** @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} */
    private static function days(Collection $all, Collection $waste, Collection $staff): array
    {
        $cells = fn (string $name, Collection $w, Collection $s) => ['name' => $name] + self::counts($w) + ['staff' => self::number(self::plates($s)), 'staff_cost' => self::money((int) $s->sum('cost'))];

        return ['columns' => [self::name('day'), self::column('plates'), self::column('goods'), self::column('cost', true), self::column('staff'), self::column('staff_cost', true)],
            'rows' => $all->pluck('day')->unique()->map(fn (string $d) => $cells(Fmt::date(substr($d, 0, 10)), $waste->where('day', $d), $staff->where('day', $d)))->values()->all(), 'totals' => $all->isEmpty() ? null : $cells((string) __('reports.total'), $waste, $staff)];
    }

    /** @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} */
    private static function things(Business $b, Collection $waste, Collection $staff): array
    {
        $ids = $waste->pluck('item_id')->concat($staff->pluck('item_id'))->unique()->values();
        $items = Item::query()->withoutGlobalScope('business')->whereIn('id', $ids)->with(['baseUnit', 'packUnit'])->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        [$byWaste, $byStaff] = [$waste->groupBy('item_id'), $staff->groupBy('item_id')];
        $none = collect();

        $rows = $ids->map(function (string $id) use ($items, $byWaste, $byStaff, $none) {
            [$w, $s] = [$byWaste->get($id, $none), $byStaff->get($id, $none)];
            $qty = fn (Collection $of) => $of->isEmpty() || ! $items->has($id) ? '' : StockQty::text($items[$id], number_format((float) $of->sum('qty'), 3, '.', ''));

            return ['n' => $w->count(), 'name' => (string) ($w->last() ?? $s->last())->name, 'times' => self::number($w->count()), 'qty' => $qty($w), 'cost' => self::money((int) $w->sum('cost')), 'staff' => $qty($s), 'staff_cost' => self::money((int) $s->sum('cost'))];
        })->sortBy([['n', 'desc'], ['name', 'asc']])->map(fn (array $r) => array_diff_key($r, ['n' => 0]))->values()->all();

        return ['columns' => [self::name('thing'), self::column('times'), self::column('qty'), self::column('cost', true), self::column('staff'), self::column('staff_cost', true)], 'rows' => $rows,
            'totals' => $rows === [] ? null : ['name' => (string) __('reports.total'), 'times' => self::number($waste->count()), 'cost' => self::money((int) $waste->sum('cost')), 'staff_cost' => self::money((int) $staff->sum('cost'))]];
    }

    /** @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} */
    private static function reasons(Collection $waste, Collection $staff): array
    {
        $cells = fn (string $name, Collection $of) => ['name' => $name, 'times' => self::number($of->count())] + self::counts($of);
        $rows = [];

        foreach (array_diff(Waste::REASONS, [Waste::STAFF]) as $reason) {
            ($of = $waste->where('reason', $reason))->isEmpty() || $rows[] = $cells((string) __('rest_waste.reasons.'.$reason), $of);
        }

        $staff->isEmpty() || $rows[] = $cells((string) __('rest_waste.report.staff_line'), $staff);

        return ['columns' => [self::name('reason'), self::column('times'), self::column('plates'), self::column('goods'), self::column('cost', true)], 'rows' => $rows, 'totals' => $waste->isEmpty() ? null : $cells((string) __('rest_waste.report.waste_total'), $waste)];
    }

    // ------------------------------------------------------------------ steps

    /** @return array<string, string> */
    private static function counts(Collection $of): array
    {
        return ['plates' => self::number(self::plates($of)), 'goods' => self::number($of->where('kind', RestWaste::RAW)->count()), 'cost' => self::money((int) $of->sum('cost'))];
    }

    private static function plates(Collection $of): float
    {
        return (float) $of->where('kind', RestWaste::COOKED)->sum('qty');
    }

    private static function number(int|float $n): string
    {
        return $n == 0 ? '' : Display::quantity(number_format($n, 3, '.', ''));
    }

    private static function money(int $paisa): string
    {
        return $paisa === 0 ? '' : Money::show($paisa);
    }

    /** @return array<string, mixed> */
    private static function name(string $by): array
    {
        return ['key' => 'name', 'label' => (string) __('rest_waste.report.first.'.$by)];
    }

    /** @return array<string, mixed> */
    private static function column(string $key, bool $money = false): array
    {
        return ['key' => $key, 'label' => (string) __('rest_waste.report.'.$key), 'numeric' => true, 'align' => 'right', 'money' => $money];
    }
}
