<?php

namespace App\Modules\MessMeals\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\MessMeals\Models\MessMeal;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\Response;

/** M54.02 The meals of a day, some days or a month put together for a page or a paper. Reading only. Added by hand (batch 33). */
final class MealSheet
{
    /**
     * One day: a row for everybody who eats or has something written, then who does not eat here.
     *
     * @return array<string, mixed>
     */
    public static function day(Business $business, string $day): array
    {
        $month = substr($day, 0, 7);
        $counts = Counts::of($business, $month);
        $kinds = array_keys(array_filter($counts));
        $have = Meals::range($business, $day, $day);
        $checked = $have['checked'][$day] ?? null;
        $rows = $others = $shown = [];
        $sums = ['own' => array_fill_keys(Mess::MEALS, 0), 'guest' => array_fill_keys(Mess::MEALS, 0), 'units' => 0];

        foreach ($have['members'] as $member) {
            $id = (string) $member->getKey();
            $row = $have['rows'][$day][$id] ?? null;
            $meal = Meals::proposal($member, $row, $kinds, $checked !== null);
            $line = ['member' => $member, 'meal' => $meal, 'usual' => Meals::proposal($member, null, $kinds)['own']];
            $shown[$id] = ['own' => $meal['own'], 'guest' => $meal['guest']];
            $member->eats || $row !== null ? $rows[$id] = $line : $others[$id] = $line;

            foreach ($kinds as $kind) {
                $sums['own'][$kind] += $meal['own'][$kind];
                $sums['guest'][$kind] += $meal['guest'][$kind];
            }

            $sums['units'] += Meals::units($meal, $counts)['units'];
        }

        return ['day' => $day, 'kinds' => $kinds, 'counts' => $counts, 'rows' => $rows, 'others' => $others, 'was' => MealWords::was($shown), 'checked' => $checked, 'closed' => Meals::closed($business, $month), 'old' => $day < Meals::firstDay(), 'sums' => $sums];
    }

    /** The days around one, for the row of dots. @return list<array{day: string, state: string}> state: open, checked, none */
    public static function dots(Business $business, string $day, int $around = 3): array
    {
        $from = CarbonImmutable::parse($day)->subDays($around);
        $until = min($from->addDays($around * 2)->toDateString(), Mess::today());
        $from = CarbonImmutable::parse($until)->subDays($around * 2);
        $open = array_flip(Meals::openDays($business, $from->toDateString(), $until));
        $checked = array_flip(Meals::checkedDays($business, $from->toDateString(), $until));

        return array_map(function (int $i) use ($from, $open, $checked) {
            $d = $from->addDays($i)->toDateString();

            return ['day' => $d, 'state' => isset($open[$d]) ? 'open' : (isset($checked[$d]) ? 'checked' : 'none')];
        }, range(0, $around * 2));
    }

    /**
     * Members by day of a time. An unchecked day shows what is written or usual, and counts in no sum.
     *
     * @return array<string, mixed>
     */
    public static function grid(Business $business, string $from, string $until): array
    {
        $counts = [];
        $have = Meals::range($business, $from, $until);
        $today = Mess::today();
        $days = $rows = [];

        for ($at = CarbonImmutable::parse($from); ($d = $at->toDateString()) <= $until; $at = $at->addDay()) {
            $counts[substr($d, 0, 7)] ??= Counts::of($business, substr($d, 0, 7));
            $days[$d] = ['checked' => isset($have['checked'][$d]), 'later' => $d > $today, 'units' => 0, 'kinds' => array_fill_keys(Mess::MEALS, 0)];
        }

        foreach ($have['members'] as $member) {
            $id = (string) $member->getKey();
            $line = ['member' => $member, 'cells' => [], 'own' => 0, 'guest' => 0, 'units' => 0];

            foreach ($days as $d => $info) {
                $d = (string) $d;
                $row = $have['rows'][$d][$id] ?? null;

                if (! $member->isHere($d) || (! $member->eats && $row === null)) {
                    $line['cells'][$d] = null;

                    continue;
                }

                $held = $counts[substr($d, 0, 7)];
                $meal = Meals::proposal($member, $row, array_keys(array_filter($held)), $info['checked']);
                $units = Meals::units($meal, $held);
                $line['cells'][$d] = $meal + ['units' => $units['units']];

                if ($info['checked']) {
                    foreach (['own', 'guest', 'units'] as $k) {
                        $line[$k] += $units[$k];
                    }
                }

                $days[$d]['units'] += $units['units'];

                foreach (Mess::MEALS as $kind) {
                    $days[$d]['kinds'][$kind] += $meal['own'][$kind] + $meal['guest'][$kind];
                }
            }

            array_filter($line['cells'], fn ($c) => $c !== null) === [] || $rows[$id] = $line;
        }

        $kinds = array_values(array_filter(Mess::MEALS, fn (string $k) => array_filter($counts, fn (array $c) => $c[$k] > 0) !== []));

        return ['days' => $days, 'rows' => $rows, 'kinds' => $kinds, 'units' => array_sum(array_column($rows, 'units'))];
    }

    /** Days nobody has checked with what would be taken: written or usual meals. @return list<array{day: string, units: int, people: list<array{name: string, line: string, guest: int}>}> */
    public static function open(Business $business, string $from, string $until): array
    {
        $open = Meals::openDays($business, max($from, Meals::firstDay()), $until);

        if ($open === []) {
            return [];
        }

        $grid = self::grid($business, $open[0], $open[array_key_last($open)]);

        return array_map(function (string $day) use ($grid) {
            $people = [];

            foreach ($grid['rows'] as $row) {
                if (($cell = $row['cells'][$day]) !== null) {
                    $people[] = ['name' => $row['member']->name(), 'line' => MealWords::line($cell['own'], $grid['kinds']), 'guest' => array_sum($cell['guest'])];
                }
            }

            return ['day' => $day, 'units' => $grid['days'][$day]['units'], 'people' => $people];
        }, $open);
    }

    /** The month on paper (A4 landscape) or as Excel. */
    public static function file(Business $business, User $user, string $month, string $format): Response
    {
        [$from, $until] = Mess::days($month);
        $grid = self::grid($business, $from, $until);
        $title = (string) __('mess_meals.grid.paper', ['month' => MealWords::month($month)]);
        Audit::record('home.mess.meal.exported', $business, summary: __('mess_meals.audit.exported', ['format' => strtoupper($format), 'month' => $month], 'bn'), meta: ['rows' => count($grid['rows']), 'format' => $format, 'month' => $month], business: $business);

        if ($format !== 'xlsx') {
            return response()->view('mess_meals::print.month', $grid + ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($business, 'invoice', paper: 'a4'), 'title' => $title, 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka')), 'month' => $month]);
        }

        $keys = array_keys($grid['days']);
        $columns = [['key' => 'name', 'label' => (string) __('mess_meals.grid.name')], ...array_map(fn ($d) => ['key' => (string) $d, 'label' => Display::number((int) substr((string) $d, 8)), 'align' => 'right'], $keys)];
        $line = fn (int $units) => rtrim(rtrim(number_format($units / 100, 2, '.', ''), '0'), '.');

        foreach (['own', 'guest', 'units'] as $k) {
            $columns[] = ['key' => $k, 'label' => (string) __('mess_meals.grid.'.$k), 'align' => 'right'];
        }

        $rows = array_map(fn (array $r) => ['name' => $r['member']->name(), 'own' => $line($r['own']), 'guest' => $line($r['guest']), 'units' => $line($r['units'])]
            + array_combine($keys, array_map(fn ($d) => $grid['days'][$d]['checked'] && $r['cells'][$d] !== null ? $line($r['cells'][$d]['units']) : '', $keys)), array_values($grid['rows']));
        $totals = ['name' => (string) __('mess_meals.grid.total'), 'own' => $line(array_sum(array_column($grid['rows'], 'own'))), 'guest' => $line(array_sum(array_column($grid['rows'], 'guest'))), 'units' => $line($grid['units'])]
            + array_combine($keys, array_map(fn (array $d) => $d['checked'] ? $line($d['units']) : '', array_values($grid['days'])));

        return ReportExport::excel(['business' => $business, 'user' => $user, 'title' => $title, 'period' => ReportPeriod::make('custom', $from, min($until, Mess::today())), 'filters' => [], 'money' => true, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals], 'mess_meals_'.$month.'.xlsx');
    }

    /** Meals of one member in a month, by day: checked ones count. @return array{days: list<array<string, mixed>>, own: int, guest: int, units: int, kinds: list<string>} */
    public static function ofMember(Business $business, MessMember $member, string $month): array
    {
        [$from, $until] = Mess::days($month);
        $counts = Counts::of($business, $month);
        $kinds = array_keys(array_filter($counts));
        $rows = Meals::of($member, $from, $until);
        $checked = array_flip(Meals::checkedDays($business, $from, $until));
        $out = ['days' => [], 'own' => 0, 'guest' => 0, 'units' => 0, 'kinds' => $kinds];

        for ($at = CarbonImmutable::parse(max($from, $member->joined_on->toDateString())); ($d = $at->toDateString()) <= min($until, $member->left_on?->toDateString() ?? $until); $at = $at->addDay()) {
            /** @var ?MessMeal $row */
            $row = $rows[$d] ?? null;

            // Later days only where he has written something himself.
            if ($d > Mess::today() && $row === null) {
                continue;
            }

            $meal = Meals::proposal($member, $row, $kinds, isset($checked[$d]));
            $units = Meals::units($meal, $counts);
            $out['days'][] = ['day' => $d, 'checked' => isset($checked[$d]), 'later' => $d > Mess::today(), 'meal' => $meal, 'units' => $units['units']];

            if (isset($checked[$d])) {
                foreach (['own', 'guest', 'units'] as $k) {
                    $out[$k] += $units[$k];
                }
            }
        }

        return $out;
    }
}
