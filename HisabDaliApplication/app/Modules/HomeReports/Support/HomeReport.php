<?php

namespace App\Modules\HomeReports\Support;

use App\Models\Business;
use App\Modules\Budgets\Support\Months;
use App\Modules\Budgets\Support\Sheet;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\Display;
use Carbon\CarbonImmutable;

/** M52.06 The month, the year and the day of a home as figures for the page and as rows for paper, Excel and CSV. Added by hand (batch 32). */
final class HomeReport
{
    public const MONTH = 'home.personal.month_report';

    public const YEAR = 'home.personal.year_report';

    public const WEALTH = 'home.personal.wealth';

    /** First months a year may begin with: January, July. */
    public const STARTS = [1, 7];

    /**
     * @return array{month: string, from: string, to: string, open: bool, now: array<string, mixed>, before: array<string, mixed>, heads: array<string, list<array<string, mixed>>>, accounts: list<array<string, mixed>>, opening: int, closing: int, why: array<string, int>, budget: ?array{limit: int, used: int}, members: ?array<string, mixed>, empty: bool}
     */
    public static function month(Business $business, string $month): array
    {
        $id = (string) $business->getKey();
        [$from, $to] = self::days($month);
        $last = Months::add($month, -1);
        $now = HomeFigures::flows($id, $from, $to);
        $before = HomeFigures::flows($id, Months::first($last), Months::last($last));
        $sheet = Access::allows('core.report.budget.view') ? Sheet::of($business, $month) : null;
        $limits = array_column($sheet->lines ?? [], null, 'id');
        $accounts = HomeFigures::accounts($id, $from, $to);

        return [
            'month' => $month, 'from' => $from, 'to' => $to, 'open' => $month === Months::now(), 'now' => $now, 'before' => $before,
            'heads' => ['income' => self::beside($now['income'], $before['income']), 'expense' => self::beside($now['expense'], $before['expense'], $limits)],
            'accounts' => $accounts, 'opening' => array_sum(array_column($accounts, 'opening')), 'closing' => array_sum(array_column($accounts, 'closing')),
            'why' => HomeFigures::why($id, $from, $to),
            'budget' => isset($sheet->whole) ? ['limit' => $sheet->whole['limit'], 'used' => $sheet->whole['used']] : null,
            'members' => MemberCosts::of($business, $from, $to),
            'empty' => $now['income'] === [] && $now['expense'] === [] && $accounts === [],
        ];
    }

    /**
     * Twelve months from January or July.
     *
     * @return array{from: string, to: string, until: string, name: string, months: array<string, array<string, int>>, balances: array<string, int>, now: array<string, mixed>, before: array<string, mixed>, heads: array<string, list<array<string, mixed>>>, members: ?array<string, mixed>, most: ?string, least: ?string}
     */
    public static function year(Business $business, int $year, int $start): array
    {
        $id = (string) $business->getKey();
        $from = CarbonImmutable::create($year, $start, 1);
        $to = $from->addYear()->subDay()->toDateString();
        $until = min($to, Months::today()->toDateString());
        $first = HomeFigures::firstMonth($business);
        $months = array_filter(HomeFigures::months($id, $from->toDateString(), $until), fn (string $m) => $m >= $first, ARRAY_FILTER_USE_KEY);
        $now = HomeFigures::flows($id, $from->toDateString(), $to);
        $before = HomeFigures::flows($id, $from->subYear()->toDateString(), $from->subDay()->toDateString());
        $left = array_map(fn (array $m) => $m['left'], array_filter($months, fn (array $m, string $k) => $m['entries'] > 0 && $k !== Months::now(), ARRAY_FILTER_USE_BOTH));
        arsort($left);
        $different = count($left) > 1 && reset($left) !== end($left);

        return [
            'from' => $from->toDateString(), 'to' => $to, 'until' => $until, 'name' => self::yearName($year, $start), 'months' => $months, 'balances' => self::balances($id, array_keys($months)),
            'now' => $now, 'before' => $before, 'heads' => ['income' => self::beside($now['income'], $before['income']), 'expense' => self::beside($now['expense'], $before['expense'])],
            'members' => MemberCosts::of($business, $from->toDateString(), $until),
            // The running month is not over, so it is not held against the others.
            'most' => $different ? array_key_first($left) : null, 'least' => $different ? array_key_last($left) : null,
        ];
    }

    /** "2026" or "2026-27". */
    public static function yearName(int $year, int $start): string
    {
        return Display::number($start === 1 ? (string) $year : $year.'-'.substr((string) ($year + 1), -2));
    }

    /** First day of a month and its last, but never after today. @return array{0: string, 1: string} */
    public static function days(string $month): array
    {
        return [Months::first($month), max(Months::first($month), min(Months::last($month), Months::today()->toDateString()))];
    }

    // ------------------------------------------------------------------ rows for paper and files

    /** @return array{0: list<array<string, mixed>>, 1: list<array<string, string>>} columns and rows */
    public static function monthSheet(array $r): array
    {
        $rows = [self::row('total', 'came_in', $r['now']['in'], $r['before']['in']), self::row('total', 'went_out', $r['now']['out'], $r['before']['out'], $r['budget']['limit'] ?? null), self::row('total', 'left', $r['now']['left'], $r['before']['left'])];

        foreach (['income', 'expense'] as $side) {
            foreach ($r['heads'][$side] as $h) {
                $rows[] = self::row($side, $h['name'], $h['paisa'], $h['before'], $h['limit'], true);
            }
        }

        foreach ($r['accounts'] as $a) {
            $rows[] = self::row('where', $a['name'], $a['closing'], $a['opening'], null, true);
        }
        $rows[] = self::row('where', 'all', $r['closing'], $r['opening']);

        foreach (array_filter($r['why']) as $key => $paisa) {
            $rows[] = self::row('why_part', 'why.'.$key, $paisa, null);
        }

        foreach ($r['members']['rows'] ?? [] as $m) {
            $rows[] = self::row('members', $m['name'], $m['paisa'], null, null, true);
        }

        return [[
            ['key' => 'part', 'label' => __('home_reports.part')], ['key' => 'name', 'label' => __('home_reports.what')], ['key' => 'now', 'label' => __('home_reports.this_month'), 'money' => true],
            ['key' => 'before', 'label' => __('home_reports.last_month'), 'money' => true], ['key' => 'limit', 'label' => __('home_reports.budget'), 'money' => true],
        ], $rows];
    }

    /** @return array{0: list<array<string, mixed>>, 1: list<array<string, string>>} */
    public static function yearSheet(array $r): array
    {
        $money = Money::signed(...);
        $rows = [];

        foreach ($r['months'] as $month => $m) {
            $rows[] = ['part' => __('home_reports.months'), 'name' => Months::label($month), 'in' => $money($m['in']), 'out' => $money($m['out']), 'left' => $money($m['left']), 'balance' => $money($r['balances'][$month]), 'before' => ''];
        }
        $rows[] = ['part' => __('home_reports.total'), 'name' => __('home_reports.whole_year'), 'in' => $money($r['now']['in']), 'out' => $money($r['now']['out']), 'left' => $money($r['now']['left']), 'balance' => '', 'before' => ''];

        foreach (['income' => 'in', 'expense' => 'out'] as $side => $column) {
            foreach ($r['heads'][$side] as $h) {
                $rows[] = [$column => $money($h['paisa']), 'before' => $money($h['before'])] + ['part' => __('home_reports.'.$side), 'name' => $h['name'], 'in' => '', 'out' => '', 'left' => '', 'balance' => ''];
            }
        }

        foreach ($r['members']['rows'] ?? [] as $m) {
            $rows[] = ['part' => __('home_reports.members'), 'name' => $m['name'], 'in' => '', 'out' => $money($m['paisa']), 'left' => '', 'balance' => '', 'before' => ''];
        }

        $columns = [['key' => 'part', 'label' => __('home_reports.part')], ['key' => 'name', 'label' => __('home_reports.what')]];

        foreach (['in' => 'came_in', 'out' => 'went_out', 'left' => 'left', 'balance' => 'at_end', 'before' => 'year_before'] as $key => $label) {
            $columns[] = ['key' => $key, 'label' => __('home_reports.'.$label), 'money' => true];
        }

        return [$columns, $rows];
    }

    /** @return array{0: list<array<string, mixed>>, 1: list<array<string, string>>} */
    public static function wealthSheet(array $w): array
    {
        $rows = [];

        foreach (['have' => 'has', 'owe' => 'owes'] as $side => $total) {
            foreach ($w[$side] as $group => $lines) {
                foreach ($lines as $l) {
                    $rows[] = ['part' => __('home_reports.sides.'.$side), 'group' => __('home_reports.groups.'.$group), 'name' => $l['name'], 'sum' => Money::signed($l['paisa'])];
                }
            }
            $rows[] = ['part' => __('home_reports.sides.'.$side), 'group' => __('home_reports.total'), 'name' => '', 'sum' => Money::signed($w[$total])];
        }
        $rows[] = ['part' => __('home_reports.net'), 'group' => '', 'name' => '', 'sum' => Money::signed($w['net'])];

        return [[['key' => 'part', 'label' => __('home_reports.part')], ['key' => 'group', 'label' => __('home_reports.kind')], ['key' => 'name', 'label' => __('home_reports.what')], ['key' => 'sum', 'label' => __('home_reports.taka'), 'money' => true]], $rows];
    }

    /** @return array<string, string> */
    private static function row(string $part, string $name, ?int $now, ?int $before, ?int $limit = null, bool $plain = false): array
    {
        $money = fn (?int $paisa) => $paisa === null ? '' : Money::signed($paisa);

        return ['part' => (string) __('home_reports.'.$part), 'name' => $plain ? $name : (string) __('home_reports.'.$name), 'now' => $money($now), 'before' => $money($before), 'limit' => $money($limit)];
    }

    /**
     * Each heading with what it was before; one that had something before and has nothing now stays in the list.
     *
     * @param  array<string, array<string, mixed>>  $limits
     * @return list<array{id: string, code: string, name: string, paisa: int, before: int, limit: ?int, percent: ?int, bar: int}>
     */
    private static function beside(array $now, array $before, array $limits = []): array
    {
        $was = array_column($before, null, 'id');
        $rows = $now;

        foreach (array_diff_key($was, array_column($now, null, 'id')) as $gone) {
            $rows[] = ['paisa' => 0] + $gone;
        }

        foreach (array_diff_key($limits, array_column($rows, null, 'id')) as $id => $l) {
            $rows[] = ['id' => (string) $id, 'code' => $l['code'], 'name' => $l['label'], 'paisa' => 0];
        }
        $most = max([1, ...array_column($rows, 'paisa')]);

        return array_map(function (array $r) use ($was, $limits, $most) {
            $limit = isset($limits[$r['id']]) ? (int) $limits[$r['id']]['limit'] : null;

            return $r + ['before' => $was[$r['id']]['paisa'] ?? 0, 'limit' => $limit, 'percent' => $limit === null ? null : (int) $limits[$r['id']]['percent'],
                // A bar beside a budget says how much of it is used; without one it compares with the largest heading.
                'bar' => max(0, min(100, $limit === null ? intdiv($r['paisa'] * 100, $most) : (int) $limits[$r['id']]['percent']))];
        }, $rows);
    }

    /** Money there at the end of each month. @param list<string> $months @return array<string, int> */
    private static function balances(string $businessId, array $months): array
    {
        if ($months === []) {
            return [];
        }

        [$opening, $moves] = HomeFigures::moneyMoves($businessId, Months::first($months[0]), Months::last(end($months)));
        $out = [];

        foreach ($months as $month) {
            $out[$month] = $opening += $moves[$month] ?? 0;
        }

        return $out;
    }
}
