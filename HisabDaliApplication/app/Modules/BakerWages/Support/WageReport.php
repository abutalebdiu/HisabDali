<?php

namespace App\Modules\BakerWages\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\BakerWages\Models\BakerWageLine;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** M67.05 Wages by month, good and maker, by the day of the reckoning. Only reckonings that stand, so the wages are those of the books (5140 from baker_wage). Reads only. Added by hand (batch 40). */
final class WageReport
{
    public const REPORT = 'commerce.bakery.wages';

    public const BY = ['month', 'good', 'maker'];

    private const MONEY = ['wages', 'hand', 'total'];

    /** @return array{rows: list<array<string, mixed>>, sums: ?array<string, mixed>} */
    public static function report(Business $business, ReportPeriod $period, string $by): array
    {
        $lines = DB::table('baker_wage_lines as l')->join('baker_wage_runs as r', 'r.id', '=', 'l.run_id')->join('parties as p', 'p.id', '=', 'r.party_id')->where('l.business_id', $business->getKey())->whereNull('r.undone_at')->whereBetween('r.to_on', [$period->from->toDateString(), $period->to->toDateString()])
            ->get(['l.kind', 'l.batch_id', 'l.item_id', 'l.qty', 'l.share', 'l.shares', 'l.amount_paisa', 'r.party_id', 'p.name', DB::raw("to_char(r.to_on, 'YYYY-MM') as month")]);
        $items = $by !== 'good' ? collect() : Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $lines->pluck('item_id')->filter()->unique())->with('baseUnit')->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $rows = $lines->groupBy(fn (object $l) => match ($by) {
            'maker' => (string) $l->party_id, 'month' => $l->month, default => $l->kind === BakerWageLine::BATCH ? (string) $l->item_id : 'zz'.$l->kind
        })->map(fn (Collection $some, string $k) => ['key' => $k, 'name' => match (true) {
            $by === 'maker' => (string) $some->first()->name,
            $by === 'month' => Fmt::month($k),
            str_starts_with($k, 'zz') => (string) __('baker_wages.report.'.substr($k, 2)),
            default => $items[$k]?->name ?? (string) __('baker_wages.gone'),
        }, 'qty' => $by !== 'good' || str_starts_with($k, 'zz') ? '' : trim(Display::quantity(round($some->sum(fn (object $l) => (float) $l->qty * $l->share / max(1, $l->shares)), 3)).' '.($items[$k] ?? null)?->unitSymbol())] + self::sums($some))
            ->sortBy(fn (array $r) => $by === 'month' || str_starts_with($r['key'], 'zz') ? $r['key'] : $r['name'])->values()->all();

        return ['rows' => $rows, 'sums' => $rows === [] ? null : ['qty' => ''] + self::sums($lines)];
    }

    /** @return list<array{key: string, label: string, align?: string, numeric?: bool, money?: bool}> */
    public static function columns(string $by): array
    {
        $right = fn (string $c, bool $money) => ['key' => $c, 'label' => (string) __('baker_wages.report.cols.'.$c), 'numeric' => true, 'align' => 'right', 'money' => $money];

        return [['key' => 'name', 'label' => (string) __('baker_wages.report.by.'.$by)], $right('batches', false), ...($by === 'good' ? [$right('qty', false)] : []), ...array_map(fn (string $c) => $right($c, true), self::MONEY)];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        return ['name' => $row['name'], 'batches' => $row['batches'] === 0 ? '' : Display::number((int) $row['batches']), 'qty' => $row['qty']] + array_map(fn ($n) => Money::signed((int) $n), array_intersect_key($row, array_flip(self::MONEY)));
    }

    /** @param array{rows: list<array<string, mixed>>, sums: ?array<string, mixed>} $report */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns($by), array_map(self::cells(...), $report['rows']), $report['sums'] === null ? null : self::cells(['name' => (string) __('reports.total')] + $report['sums']), $format, true, [(string) __('baker_wages.report.by_word') => (string) __('baker_wages.report.by.'.$by)]);
    }

    /** @return array<string, int> */
    private static function sums(Collection $lines): array
    {
        $hand = (int) $lines->where('kind', BakerWageLine::HAND)->sum('amount_paisa');
        $wages = (int) $lines->sum('amount_paisa') - $hand;

        return ['batches' => $lines->where('kind', BakerWageLine::BATCH)->pluck('batch_id')->unique()->count(), 'wages' => $wages, 'hand' => $hand, 'total' => $wages + $hand];
    }
}
