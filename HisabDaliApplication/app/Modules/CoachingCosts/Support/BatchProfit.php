<?php

namespace App\Modules\CoachingCosts\Support;

use App\Models\Business;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduDays\Models\EduSession;
use App\Modules\EduDays\Support\Sessions;
use App\Modules\EduFees\Support\Plan;
use App\Modules\EduFees\Support\Types\EduFeeType;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\SchoolCosts\Support\CostFigures;
use App\Modules\Stock\Support\Num;
use App\Support\Access\Access;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M74.05 What each batch of a coaching centre brought and what it left over,
 * from the ledger by the operation of the batch, never stored:
 *
 *   fees    money of guardians on the day it came (EduFees)
 *   income  every other income written on the batch
 *   pay     pay of teachers (5140 and the funds of staff)
 *   cost    every other cost written on the batch
 *   left    fees + income - pay - cost
 *
 * What names no batch (rent, pay without a batch) stands in "none"; batches
 * and none together are the profit and loss of the same days. The common costs
 * can be shared out by students or by hours taught, on the page only: that is
 * a way to look at it and never goes into the books.
 *
 * Without education.coaching.pay.view there is no pay here, of no batch and
 * not of the whole centre, and so nothing of what is left over either: from a
 * batch with one teacher, or from two times side by side, his pay could be
 * worked out. Added by hand (batch 44).
 */
final class BatchProfit
{
    public const REPORT = 'education.coaching.profit';

    /** How the common costs are shared out. */
    public const SHARE = ['no', 'students', 'hours'];

    private const SUMS = ['fees', 'income', 'pay', 'cost', 'left'];

    public static function maySeePay(): bool
    {
        return Access::allows('education.coaching.pay.view');
    }

    /**
     * @return array{rows: list<array<string, mixed>>, none: array<string, int>, all: array<string, int>, heads: list<array{name: string, paisa: int, in: bool}>, common: int, share: string, unshared: bool, pay: bool}
     *                                                                                                                                                                                                                   rows: id, name, state and the sums, with a share also weight, percent, share, after; none: what names no batch; heads: its headings; common: its costs that can be shared (without pay for who may not see it); unshared: asked for, but there is nothing to share by
     */
    public static function figures(Business $b, string $from, string $until, string $share = 'no', ?bool $pay = null): array
    {
        $pay ??= self::maySeePay();
        $lines = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $b->getKey())->whereIn('a.account_type', ['income', 'expense'])->where('l.is_closing', false)->whereBetween('l.entry_date', [$from, $until])
            ->groupBy('l.operation_id', 'a.code', 'a.account_type', 'a.name_bn', 'a.name_en')->selectRaw('l.operation_id as op, a.code, a.account_type as type, a.name_bn, a.name_en, sum(l.credit - l.debit) as net')->orderBy('a.code')->get();
        $batches = Batches::query($b)->get();
        $ops = $batches->mapWithKeys(fn (EduBatch $x) => [(string) $x->operation_id => (string) $x->group_id])->all();
        $none = $all = array_fill_keys(self::SUMS, 0);
        $of = $heads = [];

        foreach ($lines as $l) {
            $kind = match (true) {
                $l->type === 'income' => in_array((string) $l->code, EduFeeType::ACCOUNTS, true) ? 'fees' : 'income',
                in_array((string) $l->code, CostFigures::PAY, true) => 'pay',
                default => 'cost',
            };

            if ($kind === 'pay' && ! $pay) {
                continue;
            }

            $in = $l->type === 'income';
            $paisa = $in ? (int) $l->net : -(int) $l->net;
            $all[$kind] += $paisa;

            if (($group = $ops[(string) $l->op] ?? null) !== null) {
                $of[$group] ??= array_fill_keys(self::SUMS, 0);
                $of[$group][$kind] += $paisa;

                continue;
            }

            $none[$kind] += $paisa;
            $heads[(string) $l->code] ??= ['name' => (string) (app()->getLocale() === 'en' ? $l->name_en : $l->name_bn), 'paisa' => 0, 'in' => $in];
            $heads[(string) $l->code]['paisa'] += $paisa;
        }

        $share = in_array($share, self::SHARE, true) ? $share : 'no';
        $weights = match ($share) {
            'students' => self::students($b, $from, $until),
            'hours' => self::minutes($b, $from, $until),
            default => [],
        };
        $rows = [];

        foreach ($batches->sortBy(fn (EduBatch $x) => mb_strtolower($x->name())) as $x) {
            $group = (string) $x->group_id;
            $sums = $of[$group] ?? array_fill_keys(self::SUMS, 0);

            // One that ran in these days, or had anything written in them.
            if (array_filter($sums) === [] && ($weights[$group] ?? 0) === 0 && ! ($x->isOpen() && $x->starts_on->toDateString() <= $until)) {
                continue;
            }

            $rows[] = ['id' => (string) $x->getKey(), 'name' => $x->name(), 'state' => (string) $x->state, 'weight' => (int) ($weights[$group] ?? 0)] + ['left' => self::left($sums)] + $sums;
        }

        [$none['left'], $all['left']] = [self::left($none), self::left($all)];
        $common = $none['cost'] + $none['pay'];

        return ['rows' => $share === 'no' ? $rows : self::shared($rows, $common), 'none' => $none, 'all' => $all, 'heads' => array_values(array_filter($heads, fn (array $h) => $h['paisa'] !== 0)), 'common' => $common, 'share' => $share,
            'unshared' => $share !== 'no' && array_sum(array_column($rows, 'weight')) === 0, 'pay' => $pay];
    }

    /** This month for the first page. @return array{in: int, out: int, left: int} */
    public static function now(Business $b, bool $pay): array
    {
        $today = Lessons::today();
        $all = self::figures($b, substr($today, 0, 7).'-01', $today, 'no', $pay)['all'];

        return ['in' => $all['fees'] + $all['income'], 'out' => $all['pay'] + $all['cost'], 'left' => $all['left']];
    }

    // ----------------------------------------------------------------- as a table

    /** @param array<string, mixed> $f of figures() @return list<array<string, mixed>> */
    public static function columns(array $f): array
    {
        $sums = array_values(array_filter(['fees', $f['all']['income'] !== 0 || $f['none']['income'] !== 0 ? 'income' : null, $f['pay'] ? 'pay' : null, 'cost', $f['pay'] ? 'left' : null]));
        $money = fn (string $k) => ['key' => $k, 'label' => (string) __('coaching_profit.columns.'.$k), 'money' => true, 'align' => 'right'];

        return [['key' => 'name', 'label' => (string) __('coaching_profit.columns.name')], ...array_map($money, $sums), ...($f['share'] === 'no' || $f['unshared'] ? [] : [
            ['key' => 'percent', 'label' => (string) __('coaching_profit.columns.percent'), 'align' => 'right'], $money('share'), ...($f['pay'] ? [$money('after')] : []),
        ])];
    }

    /** Batches, then what names none. @param array<string, mixed> $f @return array{rows: list<array<string, string>>, totals: array<string, string>} */
    public static function cells(array $f): array
    {
        $shared = $f['share'] !== 'no' && ! $f['unshared'];
        $cell = function (array $r) use ($f, $shared) {
            $out = ['name' => (string) $r['name']] + array_map(fn (int $p) => Fmt::money($p), array_intersect_key($r, array_flip(self::SUMS)));

            return $shared ? $out + ['percent' => isset($r['percent']) ? __('coaching_profit.weight.'.$f['share'], ['percent' => self::number($r['percent']), 'n' => self::number($f['share'] === 'hours' ? round($r['weight'] / 60, 1) : $r['weight'])]) : '', 'share' => Fmt::money($r['share']), 'after' => Fmt::money($r['after'])] : $out;
        };
        $common = $shared ? $f['common'] : 0;
        $none = ['name' => (string) __('coaching_profit.none_row'), 'share' => -$common, 'after' => $f['none']['left'] + $common] + $f['none'];

        return ['rows' => array_map($cell, array_filter($f['none']) === [] ? $f['rows'] : [...$f['rows'], $none]), 'totals' => $cell(['name' => (string) __('coaching_profit.whole'), 'share' => 0, 'after' => $f['all']['left']] + $f['all'])];
    }

    // -------------------------------------------------------------------- steps

    /** @param array<string, int> $sums */
    private static function left(array $sums): int
    {
        return $sums['fees'] + $sums['income'] - $sums['pay'] - $sums['cost'];
    }

    /** The common costs over the batches by their weight, to the paisa. @param list<array<string, mixed>> $rows @return list<array<string, mixed>> */
    private static function shared(array $rows, int $common): array
    {
        $all = array_sum(array_column($rows, 'weight'));
        [$until, $given] = [0, 0];

        foreach ($rows as $i => $r) {
            $until += $r['weight'];
            $part = ($all > 0 ? Num::mulDiv($common, $until, $all) : 0) - $given;
            $given += $part;
            $rows[$i] += ['percent' => $all > 0 ? round($r['weight'] * 100 / $all, 1) : 0.0, 'share' => $part, 'after' => $r['left'] - $part];
        }

        return $rows;
    }

    /** Students of each batch, month by month added up, by the rule of the monthly fee. @return array<string, int> by group */
    private static function students(Business $b, string $from, string $until): array
    {
        $out = [];

        for ($m = CarbonImmutable::parse($from)->startOfMonth(); $m->toDateString() <= $until; $m = $m->addMonth()) {
            foreach (Plan::places($b, Houses::COACHING, $m->toDateString())->countBy('group_id') as $group => $n) {
                $out[$group] = ($out[$group] ?? 0) + $n;
            }
        }

        return $out;
    }

    /** Minutes taught in each batch; a lesson nobody wrote anything about counts as planned. @return array<string, int> by group */
    private static function minutes(Business $b, string $from, string $until): array
    {
        $today = Lessons::today();
        $out = [];

        foreach (Sessions::between($b, Houses::COACHING, $from, min($until, $today)) as $lessons) {
            foreach ($lessons as $l) {
                if ($l->off || ($l->session !== null && ! $l->session->isHeld())) {
                    continue;
                }

                $group = (string) $l->group->getKey();
                $out[$group] = ($out[$group] ?? 0) + EduSession::length((string) $l->from, (string) $l->until);
            }
        }

        return $out;
    }

    /** 12.5 to "১২.৫" on a Bangla page. */
    private static function number(int|float $n): string
    {
        return Display::digits(rtrim(rtrim(number_format((float) $n, 1, '.', ''), '0'), '.'));
    }
}
