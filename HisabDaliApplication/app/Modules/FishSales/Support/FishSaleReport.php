<?php

namespace App\Modules\FishSales\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\FishSales\Models\FishSale;
use App\Modules\FishSales\Models\FishSaleSlip;
use App\Modules\Parties\Support\PartyBalances;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** M85.04 Fish sold in some days by kind, buyer, pond or month: kilos, average rate, what was taken off, what came. Added by hand (batch 47). */
final class FishSaleReport
{
    public const KEY = 'agri.fishery.sales';

    public const BY = ['kind', 'buyer', 'pond', 'month'];

    /** Sums of one row; owed only by buyer: what stands open now, out of the books. */
    private const NONE = ['kg' => 0.0, 'total' => 0, 'commission' => 0, 'kept' => 0, 'net' => 0, 'paid' => 0];

    /**
     * Days are those of the slip or sale, kilos those that were paid for. What stands on a slip as a whole is shared over its rows by worth.
     *
     * @return array{rows: list<array{name: string, kg: float, rate: ?int, total: int, commission: int, kept: int, net: int, paid: int, owed: ?int}>, sum: array{kg: float, rate: ?int, total: int, commission: int, kept: int, net: int, paid: int, owed: ?int}, waiting_kg: float, lost_kg: float, own_kg: float}
     */
    public static function make(Business $b, string $from, string $to, string $by, bool $owed = false): array
    {
        $slips = FishSaleSlip::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->standing()->whereBetween('sold_on', [$from, $to])
            ->whereHas('sale', fn ($q) => $q->withoutGlobalScope('business')->whereNotIn('kind', [FishSale::HOME, FishSale::GIVEN]))->with(['sale.party', 'rows.row.batch.unit.asset'])->orderBy('sold_on')->get();
        $rows = $names = [];

        foreach ($slips as $slip) {
            $amounts = $slip->rows->mapWithKeys(fn ($r) => [(string) $r->getKey() => $r->amount_paisa])->all();
            $parts = Parts::out(['commission' => $slip->commission_paisa, 'kept' => $slip->kept_paisa, 'paid' => $slip->paid_paisa], $amounts);

            foreach ($slip->rows as $r) {
                [$key, $name] = match ($by) {
                    'buyer' => [(string) $slip->sale->party_id, $slip->sale->party?->name ?? (string) __('fish_sales.no_name')],
                    'pond' => [(string) $r->row->batch->livestock_unit_id, Water::name($r->row->batch)],
                    'month' => [$slip->sold_on->format('Y-m'), Display::digits($slip->sold_on->locale(app()->getLocale())->translatedFormat('F Y'))],
                    default => [mb_strtolower((string) $r->row->kind_name), $r->row->kind_name ?? (string) __('fish_sales.mixed')],
                };
                $rows[$key] ??= self::NONE;
                $names[$key] ??= $name;
                $part = $parts[(string) $r->getKey()];

                foreach (['kg' => $r->kg, 'total' => $r->amount_paisa, 'commission' => $part['commission'], 'kept' => $part['kept'], 'net' => $r->amount_paisa - $part['commission'] - $part['kept'], 'paid' => $part['paid']] as $k => $v) {
                    $rows[$key][$k] += $v;
                }
            }
        }

        $now = $by === 'buyer' && $owed ? PartyBalances::receivables((string) $b->getKey(), array_values(array_filter(array_map('strval', array_keys($rows))))) : null;
        $by === 'month' ? ksort($rows) : uasort($rows, fn (array $x, array $y) => $y['total'] <=> $x['total']);
        $out = [];
        $sum = self::NONE;

        foreach ($rows as $key => $r) {
            foreach ($r as $k => $v) {
                $sum[$k] += $v;
            }

            $out[] = ['name' => $names[$key]] + self::rate($r) + ['owed' => $now === null ? null : (int) ($now[$key] ?? 0)];
        }

        return ['rows' => $out, 'sum' => self::rate($sum) + ['owed' => $now === null ? null : array_sum(array_column($out, 'owed'))]] + self::kilos($b, $from, $to);
    }

    /** @param array{rows: list<array<string, mixed>>, sum: array<string, mixed>} $report */
    public static function export(Business $b, User $user, array $report, string $by, ReportPeriod $period, string $format): Response
    {
        $money = ['rate', 'total', 'commission', 'kept', 'net', 'paid', ...($report['sum']['owed'] === null ? [] : ['owed'])];
        $c = fn (string $key, string $label) => ['key' => $key, 'label' => $label, 'money' => in_array($key, $money, true), 'align' => $key === 'name' ? 'left' : 'right'];
        $line = fn (array $r) => ['name' => $r['name'] ?? __('fish_sales.report.sum'), 'kg' => Display::quantity(round($r['kg'], 3))] + array_map(fn (string $k) => $r[$k] === null ? '' : Fmt::money($r[$k]), array_combine($money, $money));

        return ReportExport::respond($b, $user, ReportRegistry::find(self::KEY), $period, [$c('name', __('fish_sales.by.'.$by)), ...array_map(fn (string $k) => $c($k, __('fish_sales.report.'.$k)), ['kg', ...$money])],
            array_map($line, $report['rows']), $line($report['sum']), $format, true);
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, int|float> $r @return array<string, int|float|null> */
    private static function rate(array $r): array
    {
        return ['kg' => round($r['kg'], 3), 'rate' => $r['kg'] > 0 ? (int) round($r['total'] / $r['kg']) : null] + $r;
    }

    /** Kilos of the harvests of these days that have no price: still at the arot, lost on the way, eaten at home or given. @return array{waiting_kg: float, lost_kg: float, own_kg: float} */
    private static function kilos(Business $b, string $from, string $to): array
    {
        $priced = DB::table('fish_sale_slip_rows as p')->join('fish_sale_slips as s', 's.id', '=', 'p.fish_sale_slip_id')->whereNull('s.undone_at')->groupBy('p.fish_sale_row_id')->selectRaw('p.fish_sale_row_id as id, sum(p.kg) as kg');
        $r = DB::table('fish_sale_rows as r')->join('fish_sales as f', 'f.id', '=', 'r.fish_sale_id')->leftJoinSub($priced, 'p', 'p.id', '=', 'r.id')->where('f.business_id', $b->getKey())->whereNull('f.undone_at')->whereBetween('f.done_on', [$from, $to])
            ->selectRaw("coalesce(sum(r.kg - coalesce(p.kg, 0)) filter (where f.kind = 'arot' and f.state = 'sent'), 0) as waiting, coalesce(sum(r.kg - coalesce(p.kg, 0)) filter (where f.kind = 'arot' and f.state = 'sold'), 0) as lost, coalesce(sum(r.kg) filter (where f.kind in ('home', 'given')), 0) as own")->first();

        return ['waiting_kg' => round((float) $r->waiting, 3), 'lost_kg' => round((float) $r->lost, 3), 'own_kg' => round((float) $r->own, 3)];
    }
}
