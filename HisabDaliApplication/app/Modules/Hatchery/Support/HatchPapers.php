<?php

namespace App\Modules\Hatchery\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Hatchery\Models\HatchRun;
use App\Modules\Hatchery\Models\HatchSale;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Symfony\Component\HttpFoundation\Response;

/** M85.05 The lists of the hatchery on A4 and in Excel. Added by hand (batch 47). */
final class HatchPapers
{
    private const MOST = 5000;

    public static function rounds(Business $b, User $u, ReportPeriod $p, bool $money, bool $excel): Response
    {
        $runs = Rounds::query($b)->where('state', '<>', HatchRun::CANCELLED)->whereBetween('day', self::days($p))->with(['operation', 'pond.asset'])->orderByDesc('day')->orderByDesc('created_at')->limit(self::MOST)->get();
        $made = HatchFigures::made($runs->modelKeys());
        $sums = $money ? HatchFigures::money($runs->mapWithKeys(fn (HatchRun $r) => [(string) $r->getKey() => (string) $r->operation_id])->all()) : [];
        $rows = $runs->map(function (HatchRun $r) use ($made, $sums, $money, $excel) {
            $m = $made[(string) $r->getKey()] ?? ['spawn' => 0, 'fry' => 0, 'spawn_left' => 0, 'fry_left' => 0];

            return ['day' => Display::date($r->day), 'code' => (string) $r->operation?->code, 'species' => $r->species, 'females' => (string) $r->females, 'males' => (string) $r->males, 'injection' => (string) $r->injection, 'place' => $r->spot(), 'spawn_kg' => self::kg($m['spawn']), 'fry' => (string) $m['fry'], 'state' => (string) __('hatchery.states.'.$r->state)]
                + ($money ? ['cost' => self::taka($sums[(string) $r->getKey()]['cost'], $excel), 'income' => self::taka($sums[(string) $r->getKey()]['income'], $excel)] : []);
        })->all();

        return self::table($b, $u, (string) __('hatchery.rounds'), 'panel.hatchery.rounds.index', self::columns(['day', 'code', 'species'], ['females', 'males']), $rows, null, $p, $excel, 'hatchery_rounds', self::columns(['injection', 'place'], ['spawn_kg', 'fry', ...($money ? ['cost', 'income'] : [])]), self::columns(['state'], []));
    }

    public static function report(Business $b, User $u, ReportPeriod $p, bool $money, bool $excel): Response
    {
        $months = HatchFigures::months($b, ...self::days($p));
        $line = fn (array $r) => array_map(fn (string $k) => str_starts_with($k, 'spawn_') ? self::kg($r[$k] ?? 0) : (string) ($r[$k] ?? 0), array_combine(HatchFigures::COLUMNS, HatchFigures::COLUMNS))
            + ($money ? array_map(fn (string $k) => self::taka($r[$k] ?? 0, $excel), ['cost' => 'cost', 'brood_cost' => 'brood_cost', 'income' => 'income', 'brood_income' => 'brood_income']) : []);
        $rows = array_map(fn (string $m, array $r) => ['month' => self::month($m)] + $line($r), array_keys($months), $months);

        return self::table($b, $u, (string) __('hatchery.report'), 'panel.hatchery.report', self::columns(['month'], [...HatchFigures::COLUMNS, ...($money ? ['cost', 'brood_cost', 'income', 'brood_income'] : [])]), $rows, $rows === [] ? null : ['month' => (string) __('hatchery.all')] + $line(HatchFigures::all($months)), $p, $excel, 'hatchery_months');
    }

    public static function sales(Business $b, User $u, ReportPeriod $p, bool $excel): Response
    {
        $sales = HatchSales::query($b)->standing()->whereBetween('day', self::days($p))->with(['lines.lot', 'party', 'voucher'])->orderByDesc('day')->orderByDesc('created_at')->limit(self::MOST)->get();
        $rows = $sales->map(fn (HatchSale $s) => ['day' => Display::date($s->day), 'number' => (string) $s->voucher?->number, 'party' => $s->party?->name ?? (string) __('hatchery.walk_in'), 'what' => HatchWords::sale($s), 'total' => self::taka($s->total_paisa, $excel), 'paid' => self::taka((int) $s->voucher?->paid_paisa, $excel), 'due' => self::taka($s->voucher?->duePaisa() ?? 0, $excel)])->all();
        $sum = ['day' => (string) __('hatchery.all'), 'total' => self::taka((int) $sales->sum('total_paisa'), $excel), 'paid' => self::taka((int) $sales->sum(fn (HatchSale $s) => (int) $s->voucher?->paid_paisa), $excel), 'due' => self::taka((int) $sales->sum(fn (HatchSale $s) => $s->voucher?->duePaisa() ?? 0), $excel)];

        return self::table($b, $u, (string) __('hatchery.sales'), 'panel.hatchery.sales.index', self::columns(['day', 'number', 'party', 'what'], ['total', 'paid', 'due']), $rows, $rows === [] ? null : $sum, $p, $excel, 'hatchery_sales');
    }

    /** "ডিসেম্বর ২০২৬". */
    public static function month(string $month): string
    {
        return __('hatchery.months.'.(int) substr($month, 5, 2)).' '.Display::digits(substr($month, 0, 4));
    }

    // ------------------------------------------------------------------ steps

    /**
     * @param  list<array<string, string>>  $columns
     * @param  list<array<string, string>>  $rows
     * @param  array<string, string>|null  $totals
     */
    private static function table(Business $b, User $u, string $title, string $back, array $columns, array $rows, ?array $totals, ReportPeriod $p, bool $excel, string $file, array ...$more): Response
    {
        $columns = array_merge($columns, ...$more);
        Audit::record('agri.fishery.hatchery.exported', $b, summary: (string) __('hatchery.audit.exported', ['title' => $title, 'format' => $excel ? 'XLSX' : 'PDF'], 'bn'), meta: ['rows' => count($rows)], business: $b);

        if (! $excel) {
            return response()->view('hatchery::print.table', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($b, 'invoice', paper: 'a4'), 'title' => $title, 'docNumber' => '', 'docDate' => $p->label(), 'back' => $back, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'wide' => count($columns) > 8]);
        }

        return ReportExport::excel(['business' => $b, 'user' => $u, 'title' => $title, 'period' => $p, 'filters' => [], 'money' => true, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals], $file.'_'.HatchSettings::today().'.xlsx');
    }

    /** @param list<string> $words @param list<string> $numbers @return list<array<string, string>> */
    private static function columns(array $words, array $numbers): array
    {
        return [...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('hatchery.columns.'.$k)], $words), ...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('hatchery.columns.'.$k), 'align' => 'right'], $numbers)];
    }

    /** @return array{0: string, 1: string} */
    private static function days(ReportPeriod $p): array
    {
        return [$p->from->toDateString(), $p->to->toDateString()];
    }

    private static function kg(int $gram): string
    {
        return rtrim(rtrim(Num::format($gram, 3), '0'), '.');
    }

    private static function taka(int $paisa, bool $excel): string
    {
        return $excel ? Money::toTaka($paisa) : Money::show($paisa);
    }
}
