<?php

namespace App\Modules\SalePlans\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\SalePlans\Models\SalePlan;
use App\Modules\Sales\Support\SalesService;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M63.05 Sold by instalments in numbers: by sale, by customer or by month of
 * the sale: price (less what came back), taken so far, open and late. Open is
 * what stands on 1100 for these sales. Reads only. Added by hand (batch 38).
 */
final class PlanReport
{
    public const REPORT = 'commerce.phone_shop.sale_plans';

    /** Of a furniture workshop (batch 42, M71.04); its line in the list of reports is in FurnitureOrders/reports.php. */
    public const FURNITURE = 'commerce.furniture.sale_plans';

    public const BY = ['sale', 'customer', 'month'];

    private const COLS = ['n', 'sold', 'taken', 'open', 'late'];

    /** @return array{rows: list<array<string, mixed>>, sums: array<string, int>} */
    public static function report(Business $b, ReportPeriod $p, string $by): array
    {
        $plans = SalePlans::query($b)->where('state', '!=', SalePlan::ENDED)->whereHas('sale', fn ($q) => $q->whereBetween('voucher_date', [$p->from->toDateString(), $p->to->toDateString()]))->with(['sale', 'rows', 'party:id,name'])->get()->sortBy(fn (SalePlan $s) => SalesService::dateOf($s->sale).$s->sale->number)->values();
        $money = PlanMoney::of($plans);
        $back = DB::table('vouchers')->where('voucher_type', 'sale_return')->where('status', 'posted')->whereIn('ref_voucher_id', $plans->pluck('voucher_id'))->groupBy('ref_voucher_id')->selectRaw('ref_voucher_id, sum(total_paisa) as paisa')->pluck('paisa', 'ref_voucher_id');
        $rows = [];

        foreach ($plans as $plan) {
            $m = $money[(string) $plan->getKey()];
            $day = SalesService::dateOf($plan->sale);
            [$key, $name] = match ($by) {
                'customer' => [(string) $plan->party_id, $plan->party->name], 'month' => [substr($day, 0, 7), Display::digits(substr($day, 5, 2).'/'.substr($day, 0, 4))], default => [(string) $plan->getKey(), (string) $plan->sale->number.' · '.$plan->party->name],
            };
            $sold = (int) $plan->sale->total_paisa - (int) ($back[$plan->voucher_id] ?? 0);
            $rows[$key] ??= ['name' => $name] + array_fill_keys(self::COLS, 0);
            $rows[$key]['n']++;
            $rows[$key]['sold'] += $sold;
            $rows[$key]['taken'] += $sold - $m['open'];
            $rows[$key]['open'] += $m['open'];
            $rows[$key]['late'] += $m['late'];
        }

        return ['rows' => array_values($rows), 'sums' => array_combine(self::COLS, array_map(fn (string $c) => (int) array_sum(array_column($rows, $c)), self::COLS))];
    }

    /** @return list<array<string, mixed>> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('sale_plans.report.by.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('sale_plans.report.cols.'.$c), 'numeric' => true, 'align' => 'right'], self::COLS)];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        $out = isset($row['name']) ? ['name' => $row['name']] : [];

        foreach (self::COLS as $c) {
            $out[$c] = $c === 'n' ? Display::number($row[$c]) : Money::show((int) $row[$c]);
        }

        return $out;
    }

    /** @param array{rows: list<array<string, mixed>>, sums: array<string, int>} $report */
    public static function respond(Business $b, User $user, array $entry, ReportPeriod $p, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($b, $user, $entry, $p, self::columns($by), array_map(self::cells(...), $report['rows']), $report['rows'] === [] ? null : ['name' => __('reports.total')] + self::cells($report['sums']), $format, true, [(string) __('sale_plans.report.by_word') => (string) __('sale_plans.report.by.'.$by)]);
    }
}
