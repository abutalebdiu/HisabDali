<?php

namespace App\Modules\Payroll\Support;

use App\Modules\Payroll\Models\PayStructure;

/**
 * M79.05 The sums of one employee's pay. Pure: nothing is read or written,
 * whole paisa only, never a float. Every amount on the slip is rounded by
 * itself to the nearest paisa (half a paisa goes up); the total is the sum
 * of the amounts as they stand.
 *
 *  - Paid by the month (monthly; piece and commission with a fixed part):
 *    who joined, left or got another pay in between has the month's amount
 *    × their days ÷ the days of the month, for each part of the month.
 *    A day away costs the pay ÷ (days of the month, 30 or working days).
 *  - By the day: the days worked and the paid leave; by the hour: the
 *    minutes from the attendance and the paid leave.
 *  - A day whose wage the farm's sheet (M07) has paid is never paid again.
 *  - Net is never under zero: the instalment of an advance gives way first,
 *    then what was taken off by hand.
 *
 * Added by hand (batch 19).
 */
final class PayMath
{
    /** amount × n ÷ d to the nearest whole, half up; all of them whole and not under zero. */
    public static function share(int $amount, int $n, int $d): int
    {
        return $d <= 0 ? 0 : intdiv(2 * $amount * $n + $d, 2 * $d);
    }

    /** The same thing written the same way, whatever order the database gives the keys in; to see if two sums differ. */
    public static function plain(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        array_is_list($value) || ksort($value);

        return array_map(self::plain(...), $value);
    }

    /**
     * What the pay comes to for a whole month, for bonuses and warnings.
     *
     * @param  array<string, mixed>  $terms  PayStructure::terms()
     * @param  array<string, mixed>  $rules  PayrollSettings::of()
     * @return array{basic: int, gross: int}
     */
    public static function wholeMonth(array $terms, array $rules): array
    {
        $basic = match ($terms['kind']) {
            // 208 hours of 8 = 26 days.
            'daily' => self::share((int) $terms['basic_paisa'], (int) $rules['month_hours'], (int) $rules['day_hours']),
            'hourly' => (int) $terms['basic_paisa'] * (int) $rules['month_hours'],
            default => (int) $terms['basic_paisa'],
        };

        return ['basic' => $basic, 'gross' => $basic + array_sum(array_map(fn ($a) => self::allowance($a, $basic), $terms['allowances']))];
    }

    /** @param array<string, mixed> $allowance */
    public static function allowance(array $allowance, int $basic): int
    {
        return $allowance['way'] === 'percent' ? self::share($basic, (int) $allowance['value'], 10000) : (int) $allowance['value'];
    }

    /**
     * @param  array{
     *     month_days: int, working_days: int, no_structure_days: int,
     *     parts: list<array{terms: array<string, mixed>, days: array<string, array<string, mixed>>, sales: ?int}>,
     *     leave: array{paid_halves: int, unpaid_halves: int, unnamed_halves: int},
     *     rules: array<string, mixed>, inputs: array<string, mixed>,
     *     changes: list<array{kind: string, amount: int, reason: string}>,
     *     bonuses: list<array{id: string, name: string, amount: int}>,
     *     advances: list<array{advance_id: string, label: string, amount_paisa: int, left_paisa: int}>,
     *     kept?: ?\Closure(int, int, int): array<string, mixed>
     * }  $in  kept (batch 26, M79.10): what is kept of the finished pay for tax and the provident fund, asked with gross, cut and basic (SalaryKept::ways)
     * @return array{items: list<array<string, mixed>>, facts: array<string, int>, warnings: list<array<string, mixed>>, gross: int, cut: int, kept: int, advance: int, net: int}
     */
    public static function line(array $in): array
    {
        $rules = $in['rules'];
        $earn = [];
        $cuts = [];
        $paidLeave = self::paidLeave($in['parts'], (int) $in['leave']['paid_halves']);
        $facts = array_fill_keys(['days', 'came_halves', 'absent', 'leave_halves', 'half', 'late', 'not_marked', 'labour_halves', 'worked_off', 'no_times', 'minutes', 'minutes_over'], 0);
        // Pay by the month: what it came to and what went off again.
        $month = ['had' => 0, 'off' => 0, 'lost' => 0];
        // What one day is worth at the end of the month: [amount, divided by].
        $oneDay = [0, 1];

        foreach ($in['parts'] as $part) {
            $terms = $part['terms'];
            $sum = self::days($part['days'], $paidLeave, $rules);

            foreach (array_keys($facts) as $key) {
                $facts[$key] += $sum[$key];
            }

            $basic = (int) $terms['basic_paisa'];
            $byMonth = in_array($terms['kind'], PayStructure::BY_MONTH, true);
            $halves = $sum['came_halves'] + $sum['paid_leave'];
            $minutes = $sum['minutes'] - ($terms['over_way'] === 'none' ? 0 : $sum['minutes_over']) + $sum['paid_leave'] * 30 * (int) $rules['day_hours'];
            [$earned, $count, $unit] = match (true) {
                $byMonth => [self::share($basic, $sum['days'], $in['month_days']), $sum['days'], 'days'],
                $terms['kind'] === 'daily' => [self::share($basic, $halves, 2), $halves, 'halves'],
                default => [self::share($basic, $minutes, 60), $minutes, 'minutes'],
            };
            self::add($earn, 'earn', 'basic', $earned, count: $count, unit: $unit);
            $had = $earned;
            $whole = $basic;

            foreach ($byMonth || $count > 0 ? $terms['allowances'] : [] as $allowance) {
                $full = self::allowance($allowance, $byMonth ? $basic : $earned);
                // A percent of what the days or hours came to is of those already; an amount in taka is for a whole month.
                $amount = ! $byMonth && $allowance['way'] === 'percent' ? $full : self::share($full, $sum['days'], $in['month_days']);
                self::add($earn, 'earn', 'allowance', $amount, ref: (string) $allowance['key'], name: $allowance['name'] ?? null);
                $had += $amount;
                $whole += $full;
            }

            $hoursOf = ['daily' => (int) $rules['day_hours'], 'hourly' => 1][$terms['kind']] ?? (int) $rules['month_hours'];
            self::add($earn, 'earn', 'over', match ($terms['over_way']) {
                'times' => self::share($basic, (int) $terms['over_times'] * $sum['minutes_over'], 100 * 60 * $hoursOf),
                'fixed' => self::share((int) $terms['over_paisa'], $sum['minutes_over'], 60),
                default => 0,
            }, count: $sum['minutes_over'], unit: 'minutes');

            if (! $byMonth) {
                $oneDay = [$terms['kind'] === 'daily' ? $basic : $basic * (int) $rules['day_hours'], 1];

                continue;
            }

            $how = $terms['absence_by'] ?? $rules['absence_by'];
            $divisor = ['thirty' => 30, 'working' => max(1, $in['working_days'])][$how] ?? $in['month_days'];
            $of = $rules['cut_from'] === 'basic' ? $basic : $whole;
            $oneDay = [$of, $divisor];
            $room = $rules['cut_from'] === 'basic' ? $earned : $had;
            $lost = $how === 'none' ? [] : [
                'absent' => $sum['absent_unpaid'], 'unpaid_leave' => $sum['leave_unpaid'], 'half' => $sum['half_unpaid'], 'unmarked' => $rules['not_marked'] === 'absent' ? 2 * $sum['not_marked'] : 0,
            ];

            // Paid already on the farm's wage sheet, whatever the rule for days away.
            foreach ($lost + ['labour' => $sum['labour_away']] as $key => $halves) {
                $amount = min($room, self::share($of, $halves, 2 * $divisor));
                $room -= $amount;
                $month['off'] += $amount;
                $month['lost'] += $halves;
                self::add($cuts, 'cut', $key, $amount, count: $halves, unit: 'halves');
            }

            $month['had'] += $had;
        }

        // Days off alone are not paid: not one day worked, on paid leave or left unmarked in the whole month.
        if ($month['lost'] > 0 && $facts['came_halves'] + array_sum($paidLeave) === 0 && ($facts['not_marked'] === 0 || $rules['not_marked'] === 'absent')) {
            self::add($cuts, 'cut', 'no_day', $month['had'] - $month['off']);
        }

        if ((int) $rules['late_days'] > 0 && ($days = intdiv($facts['late'], (int) $rules['late_days'])) > 0) {
            self::add($cuts, 'cut', 'late', self::share($oneDay[0], $days, $oneDay[1]), count: 2 * $days, unit: 'halves');
        }

        $facts += ['month_days' => $in['month_days'], 'paid_leave_halves' => array_sum($paidLeave), 'unnamed_halves' => (int) $in['leave']['unnamed_halves']];
        $last = $in['parts'] === [] ? null : $in['parts'][array_key_last($in['parts'])]['terms'];
        $warnings = self::warnings($in, $facts, $last);
        self::pieces($last, $in['inputs'], $earn, $warnings);
        self::commission($in['parts'], $last, $in['inputs'], $earn, $warnings);

        foreach ($in['bonuses'] as $bonus) {
            self::add($earn, 'earn', 'bonus', $bonus['amount'], ref: $bonus['id'], name: $bonus['name']);
        }

        foreach ($in['changes'] as $i => $change) {
            $change['kind'] === 'plus' ? self::add($earn, 'earn', 'plus', $change['amount'], ref: (string) $i, name: $change['reason']) : self::add($cuts, 'cut', $change['kind'], $change['amount'], ref: (string) $i, name: $change['reason']);
        }

        return self::total(array_values($earn), array_values($cuts), $in['advances'], $facts, $warnings, $in['kept'] ?? null);
    }

    /**
     * Gross, what goes off, the advance and the net of the finished amounts.
     *
     * @param  list<array<string, mixed>>  $earn
     * @param  list<array<string, mixed>>  $cuts
     * @param  list<array<string, mixed>>  $advances
     * @param  array<string, int>  $facts
     * @param  list<array<string, mixed>>  $warnings
     * @return array<string, mixed>
     */
    private static function total(array $earn, array $cuts, array $advances, array $facts, array $warnings, ?\Closure $kept = null): array
    {
        $gross = array_sum(array_column($earn, 'amount'));
        $rest = $gross;
        $short = 0;

        foreach ($cuts as $i => $item) {
            $cuts[$i]['amount'] = min($rest, $item['amount']);
            $short += $item['amount'] - $cuts[$i]['amount'];
            $rest -= $cuts[$i]['amount'];
        }

        $cut = $gross - $rest;
        [$held, $rest, $facts, $warnings] = $kept === null ? [[], $rest, $facts, $warnings] : self::keep($kept($gross, $cut, (int) array_sum(array_column(array_filter($earn, fn ($i) => $i['key'] === 'basic'), 'amount'))), $rest, $facts, $warnings);
        $taken = [];
        $later = 0;

        foreach ($advances as $advance) {
            $want = max(0, min((int) $advance['amount_paisa'], (int) $advance['left_paisa']));
            $take = min($want, $rest);
            $later += $want - $take;
            $rest -= $take;

            if ($take > 0) {
                $taken[] = ['key' => 'advance', 'side' => 'advance', 'ref' => (string) $advance['advance_id'], 'name' => (string) $advance['label'], 'amount' => $take];
            }
        }

        $short > 0 && $warnings[] = ['key' => 'cut_short', 'paisa' => $short];
        $later > 0 && $warnings[] = ['key' => 'advance_short', 'paisa' => $later];
        $rest === 0 && $warnings[] = ['key' => 'zero'];

        return [
            'items' => [...$earn, ...array_values(array_filter($cuts, fn ($c) => $c['amount'] > 0)), ...$held, ...$taken],
            'facts' => $facts, 'warnings' => $warnings, 'gross' => $gross, 'cut' => $cut, 'kept' => array_sum(array_column($held, 'amount')), 'advance' => array_sum(array_column($taken, 'amount')), 'net' => $rest,
        ];
    }

    /**
     * M79.10 (batch 26) Tax and the employee's part of the provident fund:
     * before the instalment of an advance, never more than is left. When the
     * fund's part does not fit, the business's part gives way alike.
     *
     * @param  array{items: list<array<string, mixed>>, facts: array<string, mixed>, warnings: list<array<string, mixed>>}  $kept
     * @param  array<string, mixed>  $facts
     * @param  list<array<string, mixed>>  $warnings
     * @return array{0: list<array<string, mixed>>, 1: int, 2: array<string, mixed>, 3: list<array<string, mixed>>}
     */
    private static function keep(array $kept, int $rest, array $facts, array $warnings): array
    {
        $held = [];
        $short = 0;

        foreach ($kept['items'] as $item) {
            $take = min($rest, max(0, (int) $item['amount']));
            $short += $item['amount'] - $take;
            $rest -= $take;

            if ($item['key'] === 'pf' && $take < $item['amount']) {
                $kept['facts']['pf_business'] = self::share((int) ($kept['facts']['pf_business'] ?? 0), $take, (int) $item['amount']);
            }

            $take > 0 && $held[] = ['amount' => $take] + $item;
        }

        $short > 0 && $warnings[] = ['key' => 'kept_short', 'paisa' => $short];
        $kept['facts'] === [] || $facts['funds'] = $kept['facts'];

        return [$held, $rest, $facts, [...$warnings, ...$kept['warnings']]];
    }

    /** One amount; the same thing in two parts of the month is one line. @param array<string, array<string, mixed>> $list */
    private static function add(array &$list, string $side, string $key, int $amount, ?int $count = null, ?string $unit = null, ?string $ref = null, ?string $name = null): void
    {
        if ($amount <= 0) {
            return;
        }

        $at = $key.'|'.$ref;
        $list[$at] ??= ['key' => $key, 'side' => $side, 'amount' => 0] + array_filter(['ref' => $ref, 'name' => $name, 'unit' => $unit], fn ($v) => $v !== null);
        $list[$at]['amount'] += $amount;
        $count === null || $list[$at]['count'] = ($list[$at]['count'] ?? 0) + $count;
    }

    /**
     * Which halves of which days the paid leave covers: whole days of leave
     * first, then the other half of half days, then half a day of somebody
     * who did not come for the rest; from the first day on. (LeaveBook says
     * how many; which day it is matters only when the pay changed in between.)
     *
     * @param  list<array<string, mixed>>  $parts
     * @return array<string, int> day => halves
     */
    private static function paidLeave(array $parts, int $left): array
    {
        $out = [];

        foreach (['leave' => 2, 'half' => 1, 'absent' => 1] as $mark => $most) {
            foreach ($parts as $part) {
                foreach ($part['days'] as $day => $d) {
                    if ($left > 0 && $d['mark'] === $mark && $d['from'] !== 'labour') {
                        $out[$day] = min($most, $left);
                        $left -= $out[$day];
                    }
                }
            }
        }

        return $out;
    }

    /**
     * Counts of some days, in half days where it is about pay.
     *
     * @param  array<string, array<string, mixed>>  $days
     * @param  array<string, int>  $paidLeave
     * @param  array<string, mixed>  $rules
     * @return array<string, int>
     */
    private static function days(array $days, array $paidLeave, array $rules): array
    {
        $sum = array_fill_keys(['days', 'came_halves', 'absent', 'absent_unpaid', 'leave_halves', 'leave_unpaid', 'paid_leave', 'half', 'half_unpaid', 'late', 'not_marked', 'labour_halves', 'labour_away', 'worked_off', 'no_times', 'minutes', 'minutes_over'], 0);
        $sum['days'] = count($days);

        foreach ($days as $day => $d) {
            $paid = $paidLeave[$day] ?? 0;
            $sum['paid_leave'] += $paid;

            if ($d['from'] === 'labour') {
                $halves = $d['mark'] === 'half' ? 1 : 2;
                $sum['labour_halves'] += $halves;
                // On a day off the farm's wage comes on top; on a working day nothing of it is left to pay.
                $sum['labour_away'] += $d['off'] ? 0 : ($halves === 1 && ! $rules['cut_half'] ? 1 : 2);

                continue;
            }

            $came = ['present' => 2, 'late' => 2, 'half' => 1][$d['mark']] ?? 0;
            $sum['came_halves'] += $came;
            $sum['worked_off'] += $came > 0 && $d['off'] ? 1 : 0;
            $sum['no_times'] += $came > 0 && $d['worked'] === 0 ? 1 : 0;
            $sum['minutes'] += $d['worked'];
            $sum['minutes_over'] += $d['over'];
            $sum['late'] += $d['mark'] === 'late' ? 1 : 0;
            $sum['absent'] += $d['mark'] === 'absent' ? 1 : 0;
            $sum['absent_unpaid'] += $d['mark'] === 'absent' ? 2 - $paid : 0;
            $sum['not_marked'] += $d['mark'] === null ? 1 : 0;

            if ($d['mark'] === 'leave') {
                $sum['leave_halves'] += 2;
                $sum['leave_unpaid'] += 2 - $paid;
            } elseif ($d['mark'] === 'half') {
                $sum['half']++;
                $sum['half_unpaid'] += $rules['cut_half'] && ! $d['off'] ? 1 - $paid : 0;
            }
        }

        return $sum;
    }

    /** What somebody should look at before it is approved. @param array<string, mixed> $in @param array<string, int> $facts @param array<string, mixed>|null $last @return list<array<string, mixed>> */
    private static function warnings(array $in, array $facts, ?array $last): array
    {
        $out = [];
        $say = function (string $key, int $count) use (&$out) {
            $count > 0 && $out[] = ['key' => $key, 'count' => $count];
        };

        if ($last === null) {
            $in['no_structure_days'] > 0 && $out[] = ['key' => 'no_structure'];

            return $out;
        }

        $say('part_without', $in['no_structure_days']);
        $say('not_marked', $facts['not_marked']);
        $say('unnamed_leave', $facts['unnamed_halves']);
        $say('no_times', $last['kind'] === 'hourly' ? $facts['no_times'] : 0);
        $say('worked_off', in_array($last['kind'], PayStructure::BY_MONTH, true) ? $facts['worked_off'] : 0);
        $least = 100 * (int) $in['rules']['minimum_taka'];

        if ($least > 0 && $last['kind'] === 'monthly' && self::wholeMonth($last, $in['rules'])['gross'] < $least) {
            $out[] = ['key' => 'under_minimum', 'paisa' => $least];
        }

        return $out;
    }

    /** Piece work: how many were made (thousandths) × the rate of each. @param array<string, mixed>|null $last @param array<string, mixed> $inputs */
    private static function pieces(?array $last, array $inputs, array &$earn, array &$warnings): void
    {
        if ($last === null || $last['kind'] !== 'piece') {
            return;
        }

        $made = 0;

        foreach ($last['pieces'] as $piece) {
            $qty = (int) (((array) ($inputs['pieces'] ?? []))[$piece['id']] ?? 0);
            $made += $qty;
            self::add($earn, 'earn', 'piece', self::share((int) $piece['rate_paisa'], $qty, 1000), count: $qty, unit: 'pieces', ref: (string) $piece['id'], name: trim($piece['name'].' '.($piece['unit'] ? '('.$piece['unit'].')' : '')));
        }

        $made === 0 && $warnings[] = ['key' => 'no_pieces'];
    }

    /** Commission: a percent of their own sales, or the amount typed for the month. @param list<array<string, mixed>> $parts @param array<string, mixed>|null $last @param array<string, mixed> $inputs */
    private static function commission(array $parts, ?array $last, array $inputs, array &$earn, array &$warnings): void
    {
        // Batch 26 (M42.04): what the services of a salon came to stands on a line of its own.
        self::add($earn, 'earn', 'commission', max(0, array_sum(array_map(fn (array $p) => (int) ($p['salon'] ?? 0), $parts))), unit: 'salon', ref: 'salon');

        if ($last === null || $last['kind'] !== 'commission') {
            return;
        }

        $typed = isset($inputs['commission_paisa']) ? (int) $inputs['commission_paisa'] : null;
        $amount = 0;
        $of = 0;

        if (in_array($last['commission_from'], ['sales', 'salon'], true) && ! in_array(null, array_column($parts, 'sales'), true)) {
            foreach ($parts as $part) {
                $sold = $part['terms']['kind'] === 'commission' ? max(0, (int) $part['sales']) : 0;
                $of += $sold;
                $amount += self::share($sold, (int) $part['terms']['commission_bp'], 10000);
            }

            self::add($earn, 'earn', 'commission', $amount, count: $of, unit: 'sales');

            return;
        }

        $last['commission_from'] === 'sales' && $warnings[] = ['key' => 'commission_no_login'];
        $typed === null && $warnings[] = ['key' => 'no_commission'];
        self::add($earn, 'earn', 'commission', $typed ?? 0);
    }
}
