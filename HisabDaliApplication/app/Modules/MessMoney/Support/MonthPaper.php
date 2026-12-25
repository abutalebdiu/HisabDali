<?php

namespace App\Modules\MessMoney\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\Mess\Support\Mess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Audit\Audit;
use Symfony\Component\HttpFoundation\Response;

/** M54.03, M54.05 The month of all members, and the list of costs, on paper (A4) and as an Excel file. Added by hand (batch 33). */
final class MonthPaper
{
    /** @param array<string, mixed> $book MonthBook::read() */
    public static function month(Business $business, User $user, array $book, string $format): Response
    {
        $w = fn (string $k): string => (string) __('mess_money.rate.cols.'.$k);
        $money = fn (int $p): string => Money::signed($p);
        $heads = array_values(array_filter($book['costs'], fn (array $c) => $c['way'] !== 'meal' && ! $c['nobody']));
        $other = collect($book['people'])->contains(fn (array $p) => $p['other'] !== 0);
        $cols = [['key' => 'name', 'label' => $w('name')], ['key' => 'meals', 'label' => $w('meals'), 'align' => 'right'], ['key' => 'meal_part', 'label' => $w('meal_part'), 'money' => true]];

        foreach ($heads as $i => $c) {
            $cols[] = ['key' => 'h'.$i, 'label' => MonthBook::head($c), 'money' => true];
        }
        foreach (['share', 'earlier', 'given', 'own_cost', 'back', ...($other ? ['other'] : []), 'gets', 'owes'] as $k) {
            $cols[] = ['key' => $k, 'label' => $w($k), 'money' => true];
        }

        $rows = [];
        $sums = array_fill_keys(['meal_part', 'share', 'earlier', 'given', 'own_cost', 'back', 'other', 'gets', 'owes'], 0);

        foreach ($book['people'] as $p) {
            $p += ['gets' => max(0, $p['balance']), 'owes' => max(0, -$p['balance'])];
            $row = ['name' => $p['name'], 'meals' => MemberAccount::meals($p['units'])];

            foreach ($heads as $i => $c) {
                $row['h'.$i] = $money($p['parts'][$c['id']] ?? 0);
            }
            foreach ($sums as $k => $sum) {
                $sums[$k] = $sum + $p[$k];
                $row[$k] = $money($p[$k]);
            }

            $rows[] = $row;
        }

        $totals = ['name' => (string) __('mess_money.rate.costs').': '.$money($book['total']), 'meals' => MemberAccount::meals($book['units'])] + array_map($money, $sums);

        foreach ($heads as $i => $c) {
            $totals['h'.$i] = $money($c['paisa']);
        }

        $filters = [(string) __('mess_money.rate.rate') => $book['rate_paisa'] === null ? '-' : (string) __('mess_money.rate.how', ['cost' => $money($book['meal_costs']), 'meals' => MemberAccount::meals($book['units']), 'rate' => Money::show($book['rate_paisa'])]),
            (string) __('mess_money.months_label') => Months::label($book['month']).' · '.($book['closed'] === null ? __('mess_money.running') : __('mess_money.closed_mark', ['day' => \App\Support\Display::date($book['closed']->closed_at->timezone('Asia/Dhaka'))]))];

        return self::file($business, $user, (string) __('mess_money.months.paper', ['month' => Months::label($book['month'])]), $book['month'], $cols, $rows, $totals, $filters, $format, 'mess_month_');
    }

    /** @param list<array<string, mixed>> $rows MessCosts::rows() */
    public static function costs(Business $business, User $user, string $month, array $rows, string $format): Response
    {
        $w = fn (string $k): string => (string) __('mess_money.fields.'.$k);
        $cols = [['key' => 'day', 'label' => $w('day')], ['key' => 'head', 'label' => $w('head')], ['key' => 'words', 'label' => $w('words')], ['key' => 'who', 'label' => $w('who')], ['key' => 'from', 'label' => $w('from')], ['key' => 'sum', 'label' => $w('sum'), 'money' => true]];
        $out = array_map(fn (array $r) => ['day' => Months::day($r['day']), 'head' => $r['heads'], 'words' => (string) $r['words'], 'who' => (string) $r['who'], 'from' => (string) ($r['pocket'] ? __('mess_money.form.pocket') : ''), 'sum' => Money::signed($r['paisa'])], $rows);

        return self::file($business, $user, (string) __('mess_money.costs.paper', ['month' => Months::label($month)]), $month, $cols, $out, ['day' => (string) __('mess_money.costs.total'), 'sum' => Money::signed(array_sum(array_column($rows, 'paisa')))], [], $format, 'mess_costs_');
    }

    /** @param array<string, string> $filters */
    private static function file(Business $business, User $user, string $title, string $month, array $cols, array $rows, array $totals, array $filters, string $format, string $name): Response
    {
        [$from, $until] = Mess::days($month);
        $doc = ['business' => $business, 'user' => $user, 'title' => $title, 'period' => ReportPeriod::make('custom', $from, min($until, Mess::today())), 'filters' => $filters, 'money' => true, 'columns' => $cols, 'rows' => $rows, 'totals' => $totals];
        Audit::record('home.mess.exported', $business, summary: __('mess_money.audit.exported', ['format' => strtoupper($format)], 'bn'), meta: ['format' => $format, 'month' => $month, 'rows' => count($rows), 'what' => rtrim($name, '_')], business: $business);

        return $format === 'xlsx' ? ReportExport::excel($doc, $name.$month.'.xlsx') : response()->view('reports::print', $doc);
    }
}
