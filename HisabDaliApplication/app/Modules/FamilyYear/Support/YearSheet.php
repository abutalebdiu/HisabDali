<?php

namespace App\Modules\FamilyYear\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Budgets\Support\Headings;
use App\Modules\Family\Support\Family;
use App\Modules\Family\Support\FamilyBook;
use App\Modules\Family\Support\FamilyRights;
use App\Modules\Family\Support\Members;
use App\Modules\FamilyYear\Models\FamilyYearPlan;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Audit\Audit;
use App\Support\Display;
use Symfony\Component\HttpFoundation\Response;

/**
 * M53.03 A plan of a year beside what was spent, read from the ledger with
 * the marks of the family (FamilyBook) and kept nowhere. A line of a member
 * counts the costs marked for that member, a common line all others of its
 * heading. What no line covers is said apart, so nothing seems to be missing.
 * Only for who sees everything of the family. Added by hand (batch 33).
 */
final class YearSheet
{
    public const FIRST = 'first';

    public const SECOND = 'second';

    /**
     * @return array{rows: list<array{id: string, name: string, who: string, account_id: string, member_id: ?string, limit: int, used: int, left: int, percent: int, state: string, months: list<string>, next: ?string, monthly: ?int, words: ?string}>,
     *     limit: int, used: int, left: int, percent: int, other: int, months: array<string, array{planned: int, other: int}>}
     */
    public static function of(Business $business, FamilyYearPlan $plan, ?FamilyRights $rights = null): array
    {
        $headings = Headings::of((string) $business->getKey());
        $names = Members::query($business)->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n])->all();
        $own = $covered = [];
        $months = array_fill_keys($plan->months(), ['planned' => 0, 'other' => 0]);
        $other = 0;

        foreach ($plan->lines() as $line) {
            $covered[(string) $line['member_id']][$line['account_id']] = true;
        }

        foreach (FamilyBook::table($business, $rights ?? FamilyRights::mine(), $plan->firstDay()->toDateString(), $plan->lastDay()->toDateString()) as $r) {
            $who = (string) $r['member_id'];
            $in = $headings->covering($r['account_id'], $covered[$who] ?? []) !== null;
            $months[$r['month']][$in ? 'planned' : 'other'] += $r['paisa'];

            if ($in) {
                $own[$who][$r['account_id']] = ($own[$who][$r['account_id']] ?? 0) + $r['paisa'];
            } else {
                $other += $r['paisa'];
            }
        }

        $used = array_map($headings->rolled(...), $own);
        $rows = [];

        foreach ($plan->lines() as $line) {
            $spent = $used[(string) $line['member_id']][$line['account_id']] ?? 0;
            $left = $line['paisa'] - $spent;
            [$falls, $next, $n] = self::when($plan, $line['months']);
            $rows[] = ['id' => $line['id'], 'name' => $headings->name($line['account_id']), 'who' => $line['member_id'] === null ? (string) __('family.costs.common') : ($names[$line['member_id']] ?? ''), 'account_id' => $line['account_id'], 'member_id' => $line['member_id'],
                'limit' => $line['paisa'], 'used' => $spent, 'left' => $left, 'percent' => self::percent($spent, $line['paisa']), 'state' => self::state($spent, $line['paisa']),
                'months' => $falls, 'next' => $next, 'monthly' => $n > 0 && $left > 0 ? intdiv($left + $n - 1, $n) : null, 'words' => $line['words']];
        }

        // What needs a look stands first.
        $order = [self::SECOND => 0, self::FIRST => 1, 'ok' => 2];
        usort($rows, fn (array $a, array $b) => [$order[$a['state']], -$a['percent'], -$a['limit']] <=> [$order[$b['state']], -$b['percent'], -$b['limit']]);
        [$limit, $all] = [array_sum(array_column($rows, 'limit')), array_sum(array_column($rows, 'used'))];

        return ['rows' => $rows, 'limit' => $limit, 'used' => $all, 'left' => $limit - $all, 'percent' => self::percent($all, $limit), 'other' => $other, 'months' => $months];
    }

    public static function percent(int $used, int $limit): int
    {
        return $limit <= 0 ? 0 : max(0, intdiv($used * 100, $limit));
    }

    /** ok, first (80 percent) or second (all of it). */
    public static function state(int $used, int $limit): string
    {
        return match (true) {
            $used * 100 >= $limit * (int) config('hisabdali.family.year_warn.second', 100) => self::SECOND,
            $used * 100 >= $limit * (int) config('hisabdali.family.year_warn.first', 80) => self::FIRST,
            default => 'ok',
        };
    }

    /** Months as words: "এপ্রিল, জুন". @param list<string> $months */
    public static function monthNames(array $months): string
    {
        return implode(', ', array_map(fn (string $m) => (string) __('family.months.'.(int) substr($m, 5)), $months));
    }

    /** What the reader sees after writing a cost that fills a line. @return list<string> */
    public static function after(Business $business, \App\Models\Voucher $voucher): array
    {
        if (! Family::on($business) || ! \App\Support\Access\Access::allows('home.family.year.view') || ! ($rights = FamilyRights::mine())->seesAll() || ($plan = YearPlans::on($business, $voucher->voucher_date->format('Y-m-d'))) === null) {
            return [];
        }

        $member = \App\Modules\Family\Models\FamilyMark::query()->withoutGlobalScope('business')->find($voucher->getKey())?->member_id;
        $headings = Headings::of((string) $business->getKey());
        $touched = $voucher->lines->pluck('account_id')->filter()->flatMap(fn ($id) => $headings->up((string) $id))->unique()->all();
        $out = [];

        foreach (self::of($business, $plan, $rights)['rows'] as $row) {
            if ($row['state'] !== 'ok' && $row['member_id'] === $member && in_array($row['account_id'], $touched, true)) {
                $out[] = (string) __($row['left'] < 0 ? 'family_year.after.over' : 'family_year.after.near', ['name' => $row['name'], 'percent' => Display::number($row['percent']), 'sum' => Money::show(abs($row['left']))]);
            }
        }

        return $out;
    }

    public static function file(Business $business, User $user, FamilyYearPlan $plan, string $format): Response
    {
        $sheet = self::of($business, $plan);
        $money = fn (string $k) => ['key' => $k, 'label' => (string) __('family_year.columns.'.$k), 'money' => true, 'align' => 'right'];
        $rows = array_map(fn (array $r) => ['name' => $r['name'].($r['words'] !== null ? ' ('.$r['words'].')' : ''), 'who' => $r['who'], 'when' => $r['months'] === [] ? (string) __('family_year.all_year') : self::monthNames($r['months']), 'limit' => Money::show($r['limit']), 'used' => Money::signed($r['used']), 'left' => Money::signed($r['left']), 'percent' => Display::number($r['percent']).'%'], $sheet['rows']);
        $doc = ['business' => $business, 'user' => $user, 'title' => (string) __('family_year.paper', ['year' => $plan->label()]), 'period' => ReportPeriod::make('custom', $plan->firstDay()->toDateString(), $plan->lastDay()->toDateString()),
            'filters' => $sheet['other'] === 0 ? [] : [(string) __('family_year.other') => Money::signed($sheet['other'])], 'money' => true,
            'columns' => [['key' => 'name', 'label' => (string) __('family_year.columns.name')], ['key' => 'who', 'label' => (string) __('family_year.columns.who')], ['key' => 'when', 'label' => (string) __('family_year.columns.when')], $money('limit'), $money('used'), $money('left'), ['key' => 'percent', 'label' => (string) __('family_year.columns.percent'), 'align' => 'right']],
            'rows' => $rows, 'totals' => ['name' => (string) __('family_year.total'), 'limit' => Money::show($sheet['limit']), 'used' => Money::signed($sheet['used']), 'left' => Money::signed($sheet['left']), 'percent' => Display::number($sheet['percent']).'%']];

        Audit::record('home.family.year.exported', $plan, summary: __('family_year.audit.exported', ['year' => $plan->label('bn'), 'format' => strtoupper($format)], 'bn'), meta: ['rows' => count($rows), 'format' => $format], business: $business);

        return $format === 'xlsx' ? ReportExport::excel($doc, 'family_year_'.$plan->firstDay()->format('Y-m').'.xlsx') : response()->view('reports::print', $doc);
    }

    /**
     * The months a line falls in, the next one of them that is not over, and over how many months what is left can be put aside: from this
     * month (or the first of the year) up to that month, or up to the end of the year for a line without months.
     *
     * @param  list<int>  $numbers
     * @return array{0: list<string>, 1: ?string, 2: int}
     */
    private static function when(FamilyYearPlan $plan, array $numbers): array
    {
        $all = $plan->months();
        $falls = array_values(array_filter($all, fn (string $m) => in_array((int) substr($m, 5), $numbers, true)));
        $now = substr(Family::today(), 0, 7);
        $ahead = array_values(array_filter($all, fn (string $m) => $m >= $now));

        if ($falls === []) {
            return [[], null, count($ahead)];
        }

        $next = array_values(array_filter($falls, fn (string $m) => $m >= $now))[0] ?? null;

        return [$falls, $next, $next === null ? 0 : count(array_filter($ahead, fn (string $m) => $m <= $next))];
    }
}
