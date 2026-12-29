<?php

namespace App\Modules\BrickCosts\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Symfony\Component\HttpFoundation\Response;

/** M72.02 The costs of a season as a table: by button beside the season before, by month, by round; on the page, on A4 and in Excel. Added by hand (batch 42). */
final class CostPapers
{
    public const BY = ['kind', 'month', 'lot'];

    /** @param array<string, mixed> $f of KilnCosts::season() @return list<array<string, string>> */
    public static function columns(string $by, array $f, ?BrickSeason $before): array
    {
        $money = fn (string $key, string $label) => ['key' => $key, 'label' => $label, 'align' => 'right'];

        if ($by === 'kind') {
            return [['key' => 'name', 'label' => (string) __('brick_costs.columns.what')], $money('sum', (string) __('brick_costs.columns.sum')), $money('each', (string) __('brick_costs.columns.each')), ...($before === null ? [] : [$money('was', $before->name), $money('was_each', $before->name.', '.__('brick_costs.columns.each'))])];
        }

        return [['key' => 'name', 'label' => (string) __('brick_costs.columns.'.$by)], ...array_map(fn (string $k) => $money($k, (string) __('brick_costs.short.'.$k)), self::used($by, $f)), $money('sum', (string) __('brick_costs.columns.sum'))];
    }

    /** @param array<string, mixed> $f @param ?array<string, mixed> $g the season before @return list<array<string, string>> the last row is the sum */
    public static function rows(string $by, BrickSeason $season, array $f, ?array $g, bool $plain = false): array
    {
        $m = fn (?int $paisa) => $paisa === null ? '' : ($plain ? (string) Money::toTaka($paisa) : Money::signed($paisa));
        $each = fn (int $paisa, array $of) => $of['bricks']['good'] > 0 ? Num::mulDiv($paisa, 1000, $of['bricks']['good']) : null;
        $rows = [];

        if ($by === 'kind') {
            $row = fn (string $name, int $now, int $was) => ['name' => $name, 'sum' => $m($now), 'each' => $m($each($now, $f))] + ($g === null ? [] : ['was' => $m($was), 'was_each' => $m($each($was, $g))]);

            foreach (KilnCosts::KINDS as $k) {
                ($f['kinds'][$k] !== 0 || ($g['kinds'][$k] ?? 0) !== 0) && $rows[] = $row((string) __('brick_costs.kinds.'.$k), $f['kinds'][$k], $g['kinds'][$k] ?? 0);
            }

            return $rows === [] ? [] : [...$rows, $row((string) __('brick_costs.total'), $f['total'], $g['total'] ?? 0)];
        }

        $names = $by === 'lot' ? Costs::lots($season) : [];
        $used = self::used($by, $f);
        $sums = array_fill_keys(KilnCosts::KINDS, 0);
        $line = fn (string $name, array $kinds) => ['name' => $name] + array_map($m, array_intersect_key($kinds, array_flip($used))) + ['sum' => $m(array_sum($kinds))];

        foreach ($by === 'month' ? $f['months'] : array_intersect_key(array_replace($names, $f['lots']), $f['lots']) as $key => $kinds) {
            $rows[] = $line($by === 'month' ? Fmt::month((string) $key) : ($names[$key] ?? (string) __('brick_costs.lot_gone')), $kinds);
            array_walk($sums, function (int &$v, string $k) use ($kinds) {
                $v += $kinds[$k];
            });
        }

        return $rows === [] ? [] : [...$rows, $line((string) __('brick_costs.total'), $sums)];
    }

    public static function respond(Business $b, User $user, BrickSeason $season, string $by, bool $excel): Response
    {
        $before = Seasons::before($season);
        $f = KilnCosts::season($b, $season);
        $g = $before === null ? null : KilnCosts::season($b, $before);
        $columns = self::columns($by, $f, $before);
        $rows = self::rows($by, $season, $f, $g, $excel);
        $totals = $rows === [] ? null : array_pop($rows);
        $title = (string) __('brick_costs.report.title_of', ['name' => $season->name]);
        Audit::record('commerce.brick.cost.exported', $b, summary: (string) __('brick_costs.audit.exported', ['name' => $season->name, 'format' => $excel ? 'XLSX' : 'PDF'], 'bn'), meta: ['rows' => count($rows), 'by' => $by], business: $b);

        if ($excel) {
            return ReportExport::excel(['business' => $b, 'user' => $user, 'title' => $title, 'period' => ReportPeriod::make('custom', min($season->starts_on->toDateString(), Seasons::today()), $season->closed_on?->toDateString() ?? Seasons::today()), 'filters' => array_filter([(string) __('brick_costs.report.by') => (string) __('brick_costs.report.tabs.'.$by), (string) __('brick_costs.report.moved_title') => $f['moved'] === 0 ? null : Money::signed($f['moved'])]), 'money' => true, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals], 'brick_costs_'.$by.'_'.Seasons::today().'.xlsx');
        }

        return response()->view('factory_goods::print.table', [
            'layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($b, 'invoice', paper: 'a4'), 'title' => $title, 'docNumber' => (string) $season->operation?->code, 'docDate' => Display::date(now('Asia/Dhaka')), 'back' => 'panel.brick_costs.report', 'columns' => $columns, 'rows' => $rows, 'totals' => $totals,
            'note' => implode(' ', self::notes($f)), 'wide' => count($columns) > 8,
        ]);
    }

    /** What a reader of the sums has to know. @param array<string, mixed> $f @return list<string> */
    public static function notes(array $f): array
    {
        return array_values(array_filter([
            $f['ready'] === null ? null : (string) __('brick_costs.report.ready', ['sum' => Money::show($f['ready']), 'n' => Display::quantity($f['bricks']['good'])]),
            $f['raw'] === null ? null : (string) __('brick_costs.report.raw', ['sum' => Money::show($f['raw']), 'n' => Display::quantity($f['bricks']['made'])]),
            $f['coal']['lakh'] === null ? null : (string) __('brick_costs.report.lakh', ['tons' => Display::quantity(Num::format($f['coal']['lakh'], 3))]),
            $f['wages']['open'] > 0 ? (string) __('brick_costs.report.open', ['sum' => Money::show($f['wages']['open'])]) : null,
            $f['moved'] === 0 ? null : (string) __('brick_costs.report.moved', ['sum' => Money::signed($f['moved'])]),
            (string) __('brick_costs.report.dadon'),
        ]));
    }

    /** Buttons with a sum in this table: a phone has no room for empty columns. @param array<string, mixed> $f @return list<string> */
    private static function used(string $by, array $f): array
    {
        $rows = $f[$by === 'month' ? 'months' : 'lots'];

        return array_values(array_filter(KilnCosts::KINDS, fn (string $k) => array_filter(array_column($rows, $k)) !== []));
    }
}
