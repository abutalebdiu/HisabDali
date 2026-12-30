<?php

namespace App\Modules\WorkWages\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\WorkWages\Models\WorkWageLine;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** M70.03, M71.03, M72.03 Wages of a trade by person, good, step and month, by the day of the reckoning. Only reckonings that stand, so the wages are those of the books (5140 of these vouchers). Reads only. Added by hand (batch 42). */
final class WageReport
{
    public const BY = ['person', 'good', 'step', 'month'];

    /** Without goods and steps (a garage) only by person and month. @return list<string> */
    public static function ways(string $trade): array
    {
        return Trades::hasPieces($trade) ? self::BY : ['person', 'month'];
    }

    private const MONEY = ['pieces', 'jobs', 'days', 'hand', 'total'];

    /** Its key in the list of reports. */
    public static function key(string $trade): string
    {
        return Trades::get($trade)['area'].'.wages';
    }

    /** @return array{rows: list<array<string, mixed>>, sums: ?array<string, mixed>} */
    public static function report(Business $business, string $trade, ReportPeriod $period, string $by): array
    {
        $lines = DB::table('work_wage_lines as l')->join('work_wage_runs as r', 'r.id', '=', 'l.run_id')->join('parties as p', 'p.id', '=', 'r.party_id')->where('l.business_id', $business->getKey())->where('r.trade', $trade)->whereNull('r.undone_at')->whereBetween('r.to_on', [$period->from->toDateString(), $period->to->toDateString()])
            ->get(['l.kind', 'l.item_id', 'l.step', 'l.qty', 'l.amount_paisa', 'r.party_id', 'p.name', DB::raw("to_char(r.to_on, 'YYYY-MM') as month")]);
        $items = $by !== 'good' ? collect() : Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $lines->pluck('item_id')->filter()->unique())->with('baseUnit')->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        // Without a good or a step: by the kind of work, at the end.
        $rows = $lines->groupBy(fn (object $l) => match ($by) {
            'person' => (string) $l->party_id, 'month' => $l->month, 'step' => $l->step === null ? 'zz'.$l->kind : 's:'.Steps::key($l->step), default => $l->item_id === null ? 'zz'.$l->kind : (string) $l->item_id
        })->map(fn (Collection $some, string $k) => ['key' => $k, 'name' => match (true) {
            $by === 'person' => (string) $some->first()->name,
            $by === 'month' => Fmt::month($k),
            str_starts_with($k, 'zz') => (string) __('work_wages.report.without.'.substr($k, 2)),
            $by === 'step' => Steps::label($some->first()->step),
            default => $items[$k]?->name ?? (string) __('work_wages.gone'),
        }, 'qty' => $by === 'month' || $by === 'person' || $some->where('kind', 'piece')->isEmpty() ? '' : trim(Display::quantity(round($some->where('kind', 'piece')->sum(fn (object $l) => (float) $l->qty), 3)).' '.($items[$k] ?? null)?->unitSymbol())] + self::sums($some))
            ->sortBy(fn (array $r) => $by === 'month' || str_starts_with($r['key'], 'zz') ? $r['key'] : $r['name'])->values()->all();

        return ['rows' => $rows, 'sums' => $rows === [] ? null : ['qty' => ''] + self::sums($lines)];
    }

    /** @return list<array{key: string, label: string, align?: string, numeric?: bool, money?: bool}> */
    public static function columns(string $by): array
    {
        $right = fn (string $c, bool $money) => ['key' => $c, 'label' => (string) __('work_wages.report.cols.'.$c), 'numeric' => true, 'align' => 'right', 'money' => $money];

        return [['key' => 'name', 'label' => (string) __('work_wages.report.by.'.$by)], ...($by === 'good' || $by === 'step' ? [$right('qty', false)] : []), ...array_map(fn (string $c) => $right($c, true), self::MONEY)];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        return ['name' => $row['name'], 'qty' => $row['qty']] + array_map(fn ($n) => Money::signed((int) $n), array_intersect_key($row, array_flip(self::MONEY)));
    }

    /** @param array{rows: list<array<string, mixed>>, sums: ?array<string, mixed>} $report */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns($by), array_map(self::cells(...), $report['rows']), $report['sums'] === null ? null : self::cells(['name' => (string) __('reports.total')] + $report['sums']), $format, true, [(string) __('work_wages.report.by_word') => (string) __('work_wages.report.by.'.$by)]);
    }

    /** @return array<string, int> */
    private static function sums(Collection $lines): array
    {
        $of = fn (string $kind) => (int) $lines->where('kind', $kind)->sum('amount_paisa');

        return ['pieces' => $of('piece'), 'jobs' => $of('job'), 'days' => $of('day'), 'hand' => $of(WorkWageLine::HAND), 'total' => (int) $lines->sum('amount_paisa')];
    }
}
