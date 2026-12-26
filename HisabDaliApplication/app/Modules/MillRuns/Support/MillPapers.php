<?php

namespace App\Modules\MillRuns\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\MillRuns\Models\MillRun;
use App\Modules\PaddyBuys\Support\PaddyBuys;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M61.01 The lists of a mill on A4 and in Excel. Added by hand (batch 37). */
final class MillPapers
{
    /** Purchases of paddy that stand. @param Collection<int, Voucher> $vouchers with party @param array<string, array<string, mixed>> $rows */
    public static function buys(Business $b, User $u, ReportPeriod $p, Collection $vouchers, array $rows, bool $money, bool $excel): Response
    {
        $m = fn (int $v) => $excel ? Money::toTaka($v) : Money::show($v);
        $maund = Kilos::maund($b);
        $line = fn (array $r) => ['kg' => Kilos::plain($r['kg']), 'maund' => Kilos::plain(\App\Modules\Stock\Support\Num::mulDiv($r['kg'], 1000, $maund))] + ($money ? ['price' => $m($r['price']), 'charges' => $m($r['charges']), 'average' => $m(Kilos::price($r['price'], $r['kg'], $maund))] : []);
        $columns = self::columns('paddy_buys.columns', ['day', 'number', 'party', 'paddy'], ['sacks', 'gross', 'off', 'kg', 'maund', ...($money ? ['price', 'charges', 'average'] : [])]);
        $out = $vouchers->map(function (Voucher $v) use ($rows, $line) {
            $r = $rows[(string) $v->getKey()];

            return ['day' => Display::date($v->voucher_date), 'number' => (string) $v->number, 'party' => (string) $v->party?->name, 'paddy' => implode(', ', array_unique($r['names'])), 'sacks' => (string) $r['row']?->sacks,
                'gross' => $r['row'] ? Kilos::plain($r['row']->gross()) : '', 'off' => $r['row'] ? Kilos::plain($r['row']->off()) : ''] + $line($r);
        })->values()->all();
        $all = PaddyBuys::add($rows);

        return self::table($b, $u, (string) __('paddy_buys.title'), 'panel.paddy_buys.index', $columns, $out, ['day' => (string) __('paddy_buys.all'), 'sacks' => (string) ($all['sacks'] ?: '')] + $line($all), $p, $excel, 'paddy_buys');
    }

    /** Runs that are done. @param Collection<int, MillRun> $runs with item and operation @param array<string, array<string, mixed>> $outs */
    public static function runs(Business $b, User $u, ReportPeriod $p, Collection $runs, array $outs, bool $money, bool $excel): Response
    {
        $kinds = MillFigures::OUT;
        $columns = self::columns('mill_runs.columns', ['day', 'code', 'kind', 'paddy'], ['in', 'dried', ...$kinds, 'lost', 'rice_pct', ...($money ? ['cost'] : [])]);
        $out = $runs->map(function (MillRun $r) use ($outs, $kinds, $money, $excel) {
            $o = $outs[(string) $r->getKey()] ?? ['in' => 0, 'cost' => 0, 'out' => 0, 'lines' => []];
            $of = fn (string $k) => array_sum(array_column(array_filter($o['lines'], fn (array $l) => $l['kind'] === $k), 'qty'));
            $dry = $r->kind === MillRun::DRY;

            return ['day' => Display::date($r->day), 'code' => (string) $r->operation?->code, 'kind' => (string) __('mill_runs.kinds.'.$r->kind), 'paddy' => (string) $r->item?->name, 'in' => Kilos::plain($o['in']), 'dried' => $dry ? Kilos::plain($o['out']) : '']
                + array_map(fn (int $q) => $dry || $q === 0 ? '' : Kilos::plain($q), array_combine($kinds, array_map($of, $kinds)))
                + ['lost' => Kilos::plain($o['in'] - $o['out']), 'rice_pct' => $dry ? '' : (string) Kilos::pct($of('rice'), $o['in'])] + ($money ? ['cost' => $excel ? Money::toTaka($o['cost']) : Money::show($o['cost'])] : []);
        })->values()->all();

        return self::table($b, $u, (string) __('mill_runs.title'), 'panel.mill_runs.index', $columns, $out, null, $p, $excel, 'mill_runs');
    }

    /** "ধান থেকে চাল" as one table: what, kilos, percent, money. @param array<string, mixed> $r */
    public static function report(Business $b, User $u, ReportPeriod $p, array $r, bool $money, bool $excel): Response
    {
        $m = fn (?int $v) => $v === null ? '' : ($excel ? Money::toTaka($v) : Money::show($v));
        $rows = [];
        $add = function (string $what, int $kg, ?float $pct = null, ?int $paisa = null) use (&$rows, $m, $money) {
            $rows[] = ['what' => $what, 'kg' => Kilos::plain($kg), 'pct' => $pct === null ? '' : (string) $pct] + ($money ? ['value' => $m($paisa)] : []);
        };
        $w = fn (string $k) => (string) __('mill_runs.report.'.$k);
        $add($w('bought'), $r['bought']['kg'], null, $r['bought']['price']);
        $r['back']['kg'] > 0 && $add($w('back'), $r['back']['kg'], null, $r['back']['price']);
        $r['dry']['in'] > 0 && $add($w('dry_in'), $r['dry']['in']);
        $r['dry']['in'] > 0 && $add($w('dry_out'), $r['dry']['out'], Kilos::pct($r['dry']['out'], $r['dry']['in']));
        $add($w('milled'), $r['mill']['in'], null, $r['mill']['cost']);

        foreach ($r['out'] as $k => $o) {
            ($o['kg'] > 0 || $k === 'rice') && $add((string) __('mill_goods.options.kind.'.$k), $o['kg'], Kilos::pct($o['kg'], $r['mill']['in']), $o['value']);
        }

        $add($w('lost'), $r['mill']['in'] - $r['mill']['out'], Kilos::pct($r['mill']['in'] - $r['mill']['out'], $r['mill']['in']));

        foreach ($r['paddies'] as $x) {
            $x['milled'] > 0 && $add(__('mill_runs.report.by', ['name' => $x['name']]), $x['milled'], Kilos::pct($x['rice'], $x['milled']));
        }
        foreach ($r['stock'] as $s) {
            $add(__('mill_runs.report.left', ['name' => $s['name']]), $s['kg'], null, $s['value']);
        }

        return self::table($b, $u, (string) __('mill_runs.report.title'), 'panel.mill_runs.report', self::columns('mill_runs.columns', ['what'], ['kg', 'pct', ...($money ? ['value'] : [])]), $rows, null, $p, $excel, 'paddy_to_rice', (string) __('mill_runs.report.paper_note'));
    }

    /**
     * A table on A4 or as Excel.
     *
     * @param  list<array<string, mixed>>  $columns
     * @param  list<array<string, string>>  $rows
     * @param  array<string, string>|null  $totals
     */
    private static function table(Business $b, User $user, string $title, string $back, array $columns, array $rows, ?array $totals, ReportPeriod $period, bool $excel, string $file, ?string $note = null): Response
    {
        Audit::record('agri.rice_mill.mill.exported', $b, summary: (string) __('mill_runs.audit.exported', ['title' => $title, 'format' => $excel ? 'XLSX' : 'PDF'], 'bn'), meta: ['rows' => count($rows)], business: $b);

        if (! $excel) {
            return response()->view('mill_runs::print.table', ['layout' => self::layout($b), 'title' => $title, 'docNumber' => '', 'docDate' => $period->label(), 'back' => $back, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'note' => $note, 'wide' => count($columns) > 8]);
        }

        return ReportExport::excel(['business' => $b, 'user' => $user, 'title' => $title, 'period' => $period, 'filters' => [], 'money' => true, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals], $file.'_'.MillSettings::today().'.xlsx');
    }

    /** @return array<string, mixed> */
    public static function layout(Business $b): array
    {
        return ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($b, 'invoice', paper: 'a4');
    }

    /** @param list<string> $words @param list<string> $numbers @return list<array<string, string>> */
    private static function columns(string $lang, array $words, array $numbers): array
    {
        return [...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __($lang.'.'.$k)], $words), ...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __($lang.'.'.$k), 'align' => 'right'], $numbers)];
    }
}
