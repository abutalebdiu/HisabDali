<?php

namespace App\Modules\TailorWages\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\TailorMeasures\Models\TailorGarment;
use App\Modules\TailorOrders\Models\TailorBill;
use App\Modules\TailorWages\Models\TailorWageLine;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M62.04 Wages by tailor, garment and day of the reckoning, beside what the
 * same pieces brought in sewing (the bills of TailorOrders, less discount,
 * with the urgent charge). Only reckonings that stand, so the wages are those
 * of the books (5140 from tailor_wage). The income of a piece two people
 * worked on stands once, with who sewed it. Reads only. Added by hand (batch
 * 38).
 */
final class WageReport
{
    public const REPORT = 'commerce.tailoring.wages';

    public const BY = ['tailor', 'garment', 'day'];

    private const COLS = ['pieces', 'wages', 'hand', 'total', 'income'];

    /** @return array{rows: list<array<string, mixed>>, sums: ?array<string, int>, open: int} open: pieces of these that are not handed over yet */
    public static function report(Business $business, ReportPeriod $period, string $by): array
    {
        $lines = DB::table('tailor_wage_lines as l')->join('tailor_wage_runs as r', 'r.id', '=', 'l.run_id')->join('parties as p', 'p.id', '=', 'r.party_id')->where('l.business_id', $business->getKey())->whereNull('r.undone_at')->whereBetween('r.to_on', [$period->from->toDateString(), $period->to->toDateString()])
            ->get(['l.kind', 'l.piece_id', 'l.part', 'l.garment_id', 'l.amount_paisa', 'r.party_id', 'p.name', DB::raw('r.to_on::text as day')]);
        $income = self::income($business, $lines->pluck('piece_id')->filter()->unique()->values());
        // Whose row carries the income of a piece: the whole, else who sewed, cut, finished.
        $first = $lines->whereNotNull('piece_id')->groupBy('piece_id')->map(fn (Collection $some) => $some->sortBy(fn ($l) => array_search($l->part, ['whole', 'sew', 'cut', 'finish'], true))->first()->part);
        $garments = TailorGarment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->get()->keyBy(fn (TailorGarment $g) => (string) $g->getKey());
        $key = fn (object $l) => match ($by) {
            'tailor' => (string) $l->party_id, 'day' => $l->day, default => (string) $l->garment_id
        };
        $rows = $lines->groupBy($key)->map(function (Collection $some, $k) use ($by, $garments, $income, $first) {
            return ['key' => (string) $k, 'name' => match ($by) {
                'tailor' => (string) $some->first()->name,
                'day' => Display::date(CarbonImmutable::parse($k)),
                default => $k === '' ? (string) __('tailor_wages.report.by_hand') : ($garments[$k] ?? null)?->label() ?? (string) __('tailor_wages.gone'),
            }] + self::sums($some, $income, $first);
        })->sortBy(fn (array $r) => $by === 'day' ? $r['key'] : ($r['key'] === '' ? 'zzz' : $r['name']))->values()->all();

        return ['rows' => $rows, 'sums' => $rows === [] ? null : self::sums($lines, $income, $first), 'open' => $first->keys()->diff(array_keys($income))->count()];
    }

    /** @return list<array{key: string, label: string, align?: string, numeric?: bool, money?: bool}> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('tailor_wages.report.by.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('tailor_wages.report.cols.'.$c), 'numeric' => true, 'align' => 'right', 'money' => $c !== 'pieces'], self::COLS)];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        return ['name' => $row['name'], 'pieces' => Display::number((int) $row['pieces'])] + array_map(fn ($n) => Money::show((int) $n), array_intersect_key($row, array_flip(array_slice(self::COLS, 1))));
    }

    /** @param array{rows: list<array<string, mixed>>, sums: ?array<string, int>} $report */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns($by), array_map(self::cells(...), $report['rows']), $report['sums'] === null ? null : self::cells(['name' => (string) __('reports.total')] + $report['sums']), $format, true, [(string) __('tailor_orders.report.by_word') => (string) __('tailor_wages.report.by.'.$by)]);
    }

    /** @param array<string, int> $income @param Collection<string, string> $first @return array<string, int> */
    private static function sums(Collection $lines, array $income, Collection $first): array
    {
        $pieces = $lines->where('kind', TailorWageLine::PIECE);
        $wages = (int) $pieces->sum('amount_paisa');
        $hand = (int) $lines->where('kind', TailorWageLine::HAND)->sum('amount_paisa');

        return ['pieces' => $pieces->pluck('piece_id')->unique()->count(), 'wages' => $wages, 'hand' => $hand, 'total' => $wages + $hand, 'income' => (int) $pieces->filter(fn ($l) => $l->piece_id !== null && $first[$l->piece_id] === $l->part)->sum(fn ($l) => $income[$l->piece_id] ?? 0)];
    }

    /** What each piece brought: its price, with its share of the urgent charge and the discount of its bill, to the paisa. @param Collection<int, string> $pieceIds @return array<string, int> only pieces that were handed over */
    private static function income(Business $business, Collection $pieceIds): array
    {
        $out = [];

        foreach ($pieceIds->chunk(1000) as $some) {
            $bills = DB::table('tailor_pieces')->whereIn('id', $some)->whereNotNull('bill_id')->distinct()->pluck('bill_id');

            foreach (TailorBill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $bills)->where('state', TailorBill::OPEN)->where('kind', TailorBill::DELIVERY)->with('given.line')->get() as $bill) {
                $all = (int) $bill->given->sum(fn ($p) => $p->line->price_paisa);
                $more = $bill->urgent_paisa - $bill->discount_paisa;
                [$seen, $shared] = [0, 0];

                foreach ($bill->given as $p) {
                    $seen += $p->line->price_paisa;
                    $upTo = $all === 0 ? 0 : (int) round($more * $seen / $all);
                    $out[(string) $p->getKey()] = $p->line->price_paisa + $upTo - $shared;
                    $shared = $upTo;
                }
            }
        }

        return array_intersect_key($out, array_flip($pieceIds->all()));
    }
}
