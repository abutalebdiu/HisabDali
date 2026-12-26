<?php

namespace App\Modules\DairyMilk\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\User;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\DairyCows\Support\DairySettings;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Records;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M58.02 The milk put together for a page, a paper or Excel: one time of a day, or a month. Reads only. Added by hand (batch 35). */
final class MilkSheet
{
    /**
     * The page at the cow shed: the cows in milk that day in a fixed order
     * (their names), and those that have a figure though they are dry or gone.
     *
     * @return array<string, mixed>
     */
    public static function of(Business $b, string $day, string $time): array
    {
        $at = CarbonImmutable::parse($day);
        $all = self::cows($b, $day, MilkFigures::days($b, null, $day, $day));
        $ids = $all->map(fn (LivestockUnit $u) => (string) $u->getKey())->all();
        $days = MilkFigures::days($b, $ids, $at->subDays((int) DairySettings::get('own_days'))->toDateString(), $day);
        $waits = Records::waitingMany($ids, $day);
        $pct = DairySettings::of($b)['drop_pct'];
        $rows = [];
        $sum = ['morning' => 0.0, 'evening' => 0.0, 'blocked' => 0.0, 'written' => ['morning' => 0, 'evening' => 0], 'open' => 0];

        foreach ($all as $u) {
            $id = (string) $u->getKey();
            $mine = $days[$id] ?? [];
            $now = $mine[$day] ?? ['morning' => null, 'evening' => null];
            $before = array_filter(array_map(fn (array $v) => $v[$time], array_diff_key($mine, [$day => 1])), fn ($v) => $v !== null);
            $wait = $waits['u-'.$id]['milk'] ?? null;
            $here = $u->asset->status === Asset::ACTIVE;

            foreach (MilkFigures::TIMES as $t) {
                $sum[$t] += (float) $now[$t];
                $sum['written'][$t] += $now[$t] !== null ? 1 : 0;
                $wait === null || $sum['blocked'] += (float) $now[$t];
            }

            $sum['open'] += $here ? 1 : 0;
            $rows[$id] = ['cow' => $u, 'now' => $now[$time], 'other' => $now[$time === 'morning' ? 'evening' : 'morning'], 'last' => $before === [] ? null : end($before), 'wait' => $wait, 'here' => $here, 'in_milk' => Cows::daysInMilk($u, $day),
                'less' => MilkFigures::less($now[$time], MilkFigures::own($mine, $day, $time), $pct)];
        }

        $went = MilkFigures::went($b, $day, $day)[$day] ?? null;
        $total = round($sum['morning'] + $sum['evening'], 3);

        return ['day' => $day, 'time' => $time, 'rows' => $rows, 'sum' => $sum + ['total' => $total], 'went' => $went, 'left' => MilkFigures::left($total, $went), 'today' => LivestockSettings::today(), 'may' => $day >= Milkings::firstDay() && $day <= LivestockSettings::today()];
    }

    /**
     * Cows by day of a month, and what became of the milk.
     *
     * @return array<string, mixed>
     */
    public static function month(Business $b, string $month): array
    {
        $from = $month.'-01';
        $last = CarbonImmutable::parse($from)->endOfMonth()->toDateString();
        $until = min($last, LivestockSettings::today());
        $figures = MilkFigures::days($b, null, $from, $last);
        $cows = Cows::all($b)->merge(Cows::all($b, true))->keyBy(fn (LivestockUnit $u) => (string) $u->getKey());
        $days = $rows = [];

        for ($at = CarbonImmutable::parse($from); ($d = $at->toDateString()) <= $last; $at = $at->addDay()) {
            $days[$d] = ['later' => $d > $until, 'litre' => 0.0, 'cows' => 0, 'morning' => 0.0, 'evening' => 0.0];
        }

        foreach ($cows as $id => $cow) {
            $mine = $figures[$id] ?? [];

            if ($mine === []) {
                continue;
            }

            $cells = [];

            foreach ($mine as $d => $v) {
                $litre = MilkFigures::sum($v);
                $cells[$d] = $litre;
                $days[$d]['litre'] += (float) $litre;
                $days[$d]['cows'] += $litre === null ? 0 : 1;
                $days[$d]['morning'] += (float) $v['morning'];
                $days[$d]['evening'] += (float) $v['evening'];
            }

            $had = array_filter($cells, fn ($v) => $v !== null);
            $rows[$id] = ['cow' => $cow, 'cells' => $cells, 'litre' => round(array_sum($had), 3), 'days' => count($had), 'average' => $had === [] ? null : round(array_sum($had) / count($had), 2), 'in_milk' => Cows::daysInMilk($cow)];
        }

        uasort($rows, fn (array $a, array $c) => [$a['cow']->asset->name, (string) $a['cow']->getKey()] <=> [$c['cow']->asset->name, (string) $c['cow']->getKey()]);
        $went = MilkFigures::went($b, $from, $last);
        $sums = ['calf' => 0.0, 'home' => 0.0, 'spoiled' => 0.0, 'sold' => 0.0, 'at_home' => 0.0, 'given' => 0.0, 'kept' => 0.0];

        foreach ($went as $w) {
            foreach ($sums as $k => $v) {
                $sums[$k] = $v + $w[$k];
            }
        }

        $litre = round(array_sum(array_column($rows, 'litre')), 3);

        return ['month' => $month, 'days' => $days, 'rows' => $rows, 'litre' => $litre, 'went' => $sums, 'left' => MilkFigures::left($litre, $sums)];
    }

    /** Lines of an empty sheet for the wall: the cows in milk now. @return Collection<int, LivestockUnit> */
    public static function blank(Business $b): Collection
    {
        return Cows::milking($b);
    }

    /** The month on paper (A4 across) or as Excel. */
    public static function file(Business $b, User $user, string $month, bool $excel): Response
    {
        $grid = self::month($b, $month);
        $title = (string) __('dairy_milk.month.paper', ['month' => self::monthName($month)]);
        Audit::record('agri.livestock.milk.exported', $b, summary: (string) __('dairy_milk.audit.exported', ['format' => $excel ? 'XLSX' : 'PDF', 'month' => $month], 'bn'), meta: ['rows' => count($grid['rows']), 'month' => $month], business: $b);

        if (! $excel) {
            return response()->view('dairy_milk::print.month', $grid + ['layout' => self::layout($b), 'title' => $title, 'docNumber' => '', 'docDate' => Display::date(CarbonImmutable::now('Asia/Dhaka'))]);
        }

        $keys = array_keys($grid['days']);
        $n = fn (?float $v) => $v === null ? '' : self::plain($v);
        $columns = [['key' => 'name', 'label' => (string) __('dairy_milk.cow')], ['key' => 'tag', 'label' => (string) __('dairy_cows.fields.tag')], ...array_map(fn ($d) => ['key' => (string) $d, 'label' => Display::number((int) substr((string) $d, 8)), 'align' => 'right'], $keys),
            ...array_map(fn ($k) => ['key' => $k, 'label' => (string) __('dairy_milk.month.'.$k), 'align' => 'right'], ['litre', 'days', 'average'])];
        $rows = array_map(fn (array $r) => ['name' => $r['cow']->asset->name, 'tag' => (string) $r['cow']->tag, 'litre' => $n($r['litre']), 'days' => (string) $r['days'], 'average' => $n($r['average'])] + array_combine($keys, array_map(fn ($d) => $n($r['cells'][$d] ?? null), $keys)), array_values($grid['rows']));
        $totals = ['name' => (string) __('dairy_milk.month.total'), 'tag' => '', 'litre' => $n($grid['litre']), 'days' => '', 'average' => ''] + array_combine($keys, array_map(fn (array $d) => $d['cows'] > 0 ? $n($d['litre']) : '', array_values($grid['days'])));

        return ReportExport::excel(['business' => $b, 'user' => $user, 'title' => $title, 'period' => ReportPeriod::make('custom', $month.'-01', min(array_key_last($grid['days']), LivestockSettings::today())), 'filters' => [], 'money' => true, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals], 'milk_'.$month.'.xlsx');
    }

    /** @return array<string, mixed> */
    public static function layout(Business $b): array
    {
        return ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($b, 'invoice', paper: 'a4');
    }

    public static function monthName(string $month): string
    {
        $at = CarbonImmutable::parse($month.'-01');

        return (string) __('mess.months.'.$at->month).' '.Display::number($at->year);
    }

    /** 12.5 for a cell of Excel. */
    public static function plain(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }

    /** @param array<string, array<string, mixed>> $written days() of the day @return Collection<int, LivestockUnit> */
    private static function cows(Business $b, string $day, array $written): Collection
    {
        $here = Cows::all($b)->filter(fn (LivestockUnit $u) => isset($written[(string) $u->getKey()])
            || (Cows::group($u) === 'milking' && $u->got_on->toDateString() <= $day && ($u->dairy?->in_milk_since === null || $u->dairy->in_milk_since->toDateString() <= $day)));
        $missing = array_diff(array_keys($written), $here->map(fn ($u) => (string) $u->getKey())->all());

        return $missing === [] ? $here->values() : $here->concat(Cows::all($b, true)->filter(fn (LivestockUnit $u) => in_array((string) $u->getKey(), $missing, true)))->values();
    }
}
