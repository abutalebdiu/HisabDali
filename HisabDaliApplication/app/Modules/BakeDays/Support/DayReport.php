<?php

namespace App\Modules\BakeDays\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\BakeGoods\Models\BakeGood;
use App\Modules\BakeGoods\Support\BakeBook;
use App\Modules\BakeGoods\Support\BakePapers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M67.02 What was made, sold, came back, wasted and is left, by good or by day, and the list of waste. All stores together. Added by hand (batch 40). */
final class DayReport
{
    private const COLUMNS = ['start', 'made', 'sale', 'sale_back', 'waste', 'other', 'end'];

    /**
     * By good, or day by day for one good. Quantities have the unit of the
     * good, so there is no sum over goods.
     *
     * @return array{goods: Collection<int, BakeGood>, item: ?BakeGood, rows: list<array{key: string, name: string, unit: string, f: array<string, int>}>}
     */
    public static function goods(Business $b, ReportPeriod $p, ?BakeGood $one): array
    {
        $goods = BakeBook::everMade($b);
        [$from, $to] = [$p->from->toDateString(), $p->to->toDateString()];
        $rows = [];

        if ($one !== null) {
            foreach (DayFigures::byDay($b, (string) $one->item_id, $from, $to) as $day => $f) {
                $rows[] = ['key' => $day, 'name' => Display::date(CarbonImmutable::parse($day)), 'unit' => $one->item->unitSymbol(), 'f' => $f];
            }

            return ['goods' => $goods, 'item' => $one, 'rows' => $rows];
        }

        $figures = DayFigures::of($b, $goods->map(fn (BakeGood $g) => (string) $g->item_id)->all(), $from, $to);

        foreach ($goods as $g) {
            $f = $figures[(string) $g->item_id];
            array_filter($f) !== [] && $rows[] = ['key' => (string) $g->item_id, 'name' => $g->item->name, 'unit' => $g->item->unitSymbol(), 'f' => $f];
        }

        return ['goods' => $goods, 'item' => null, 'rows' => $rows];
    }

    public static function goodsPaper(Business $b, User $u, ReportPeriod $p, ?BakeGood $one, bool $excel): Response
    {
        $r = self::goods($b, $p, $one);
        $q = fn (int $v) => $excel ? Num::format($v, Num::QTY) : Display::quantity(Num::format($v, Num::QTY));
        $rows = array_map(fn (array $x) => ['name' => $x['name'], 'unit' => $x['unit']] + array_map($q, array_intersect_key($x['f'], array_flip(self::COLUMNS))), $r['rows']);
        $columns = BakePapers::columns('bake_days.columns', ['name', 'unit'], self::COLUMNS);
        $one !== null && $columns[0]['label'] = (string) __('bake_days.columns.day');

        return BakePapers::table($b, $u, __('bake_days.report.title').($one === null ? '' : ': '.$one->item->name), 'panel.bake_days.report', $columns, $rows, null, $p, $excel, 'bakery_days', false, (string) __('bake_days.report.help'));
    }

    /**
     * Waste of some days: by good with its share of what was made, by reason,
     * and paper by paper.
     *
     * @return array{goods: list<array{name: string, unit: string, qty: int, made: int, pct: ?float, paisa: int}>, reasons: array<string, array{n: int, paisa: int}>, papers: Collection<int, \stdClass>, paisa: int}
     */
    public static function waste(Business $b, ReportPeriod $p, int $most = 200): array
    {
        [$from, $to] = [$p->from->toDateString(), $p->to->toDateString()];
        $goods = BakeBook::everMade($b)->keyBy(fn (BakeGood $g) => (string) $g->item_id);
        $ids = $goods->keys()->map(strval(...))->all();
        $figures = DayFigures::of($b, $ids, $from, $to);
        $rows = $reasons = [];

        foreach (DayClose::wasted($b, $ids, $from, $to)->groupBy('l.item_id', 'd.reason')->selectRaw('l.item_id, d.reason, count(*) as n, sum(l.qty_base) as qty, sum(e.total_paisa) as paisa')->get() as $r) {
            $id = (string) $r->item_id;
            $rows[$id] ??= ['name' => $goods[$id]->item->name, 'unit' => $goods[$id]->item->unitSymbol(), 'qty' => 0, 'made' => $figures[$id]['made'], 'paisa' => 0];
            $rows[$id]['qty'] += Num::parse((string) $r->qty, Num::QTY);
            $rows[$id]['paisa'] += (int) $r->paisa;
            $k = $r->reason ?? 'none';
            $reasons[$k] = ['n' => ($reasons[$k]['n'] ?? 0) + (int) $r->n, 'paisa' => ($reasons[$k]['paisa'] ?? 0) + (int) $r->paisa];
        }

        $papers = DayClose::wasted($b, $ids, $from, $to)->orderByDesc('e.entry_date')->orderByDesc('e.created_at')->limit($most)->get(['e.id', 'e.number', 'e.entry_date', 'e.total_paisa', 'l.item_id', 'l.qty_base', 'd.reason'])
            ->each(function ($r) use ($goods) {
                $r->good = $goods[(string) $r->item_id];
                $r->reason ??= 'none';
            });

        return ['goods' => collect($rows)->map(fn (array $r) => $r + ['pct' => $r['made'] > 0 ? round($r['qty'] * 100 / $r['made'], 1) : null])->sortByDesc('paisa')->values()->all(), 'reasons' => collect($reasons)->sortByDesc('paisa')->all(), 'papers' => $papers, 'paisa' => array_sum(array_column($rows, 'paisa'))];
    }

    public static function wastePaper(Business $b, User $u, ReportPeriod $p, bool $money, bool $excel): Response
    {
        $w = self::waste($b, $p, 5000);
        $m = fn (int $v) => $excel ? Money::toTaka($v) : Money::show($v);
        $rows = $w['papers']->map(fn ($r) => ['day' => Display::date(CarbonImmutable::parse($r->entry_date)), 'number' => (string) $r->number, 'name' => $r->good->item->name, 'reason' => (string) __('bake_days.reasons.'.$r->reason), 'qty' => Display::quantity($r->qty_base).' '.$r->good->item->unitSymbol()] + ($money ? ['worth' => $m((int) $r->total_paisa)] : []))->all();

        return BakePapers::table($b, $u, (string) __('bake_days.waste.title'), 'panel.bake_days.waste', BakePapers::columns('bake_days.columns', ['day', 'number', 'name', 'reason'], ['qty', ...($money ? ['worth'] : [])]), $rows, $money ? ['day' => (string) __('bake_batches.all'), 'worth' => $m($w['paisa'])] : null, $p, $excel, 'waste', $money);
    }
}
