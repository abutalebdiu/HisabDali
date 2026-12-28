<?php

namespace App\Modules\MfsCommissions\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\MfsCommissions\Models\MfsCommission;
use App\Modules\MfsCommissions\Models\MfsFloatRule;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M65.03 The commission of a time: by company and by kind of work, what was
 * done, what should have come by his own rates, what came and what has not
 * come yet. A sum that came later stands in the time its last day is in, not
 * in the time it arrived; what arrived in the time is what the books say
 * (4994, booked()). Reads only. Added by hand (batch 39).
 */
final class CommissionReport
{
    public const REPORT = 'commerce.mfs_agent.commissions';

    public const BY = ['company', 'kind'];

    private const COLS = [
        'company' => ['n', 'amount', 'should', 'at_once', 'later', 'more', 'came', 'missing'],
        'kind' => ['n', 'amount', 'should', 'at_once', 'more'],
    ];

    /** @return array{rows: list<array<string, mixed>>, sums: ?array<string, ?int>} should and missing are null where they cannot be told */
    public static function report(Business $business, ReportPeriod $period, string $by): array
    {
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $floats = MfsFloat::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->orderByRaw("CASE kind WHEN 'agent' THEN 0 ELSE 1 END")->orderBy('sort')->orderBy('created_at')->orderBy('id')->get()->keyBy(fn (MfsFloat $f) => (string) $f->getKey());
        $rules = RateBook::rules($business);
        $done = collect(CommissionRates::expected($business, $from, $to))->map(function (array $r) use ($rules) {
            $way = ($rules[$r['float_id']] ?? null)?->way;

            // Not reckoned by him, or no rate for any of them: there is no figure.
            return ['should' => $way === MfsFloatRule::NONE || $r['unrated'] === $r['n'] ? null : $r['should'], 'way' => $way, 'more' => $r['extra']] + $r;
        });
        $rows = $by === 'kind'
            ? $done->map(fn (array $r) => ['name' => $floats[$r['float_id']]->name.' · '.__('mfs_commission_rates.options.kind.'.$r['kind'])] + $r)
            : self::companies($business, $done->groupBy('float_id'), $rules, $from, $to);
        $order = array_flip($floats->keys()->all());
        $rows = $rows->map(fn (array $r) => ['name' => $r['name'] ?? $floats[$r['float_id']]->name, 'recharge' => $floats[$r['float_id']]->isRecharge()] + $r)->sortBy(fn (array $r) => $order[$r['float_id']])->values()->all();

        return ['rows' => $rows, 'sums' => $rows === [] ? null : self::sums($rows, $by)];
    }

    /**
     * What the books got in the time, by where it came from: 4994 of the
     * ledger, so it always agrees with the accounts.
     *
     * @return array{mfs_entry: int, mfs_commission: int, recharge_load: int, other: int, total: int}
     */
    public static function booked(Business $business, string $from, string $to): array
    {
        $sums = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('l.business_id', $business->getKey())->where('a.code', '4994')->whereBetween('e.entry_date', [$from, $to])->groupBy('v.voucher_type')->selectRaw('v.voucher_type as type, sum(l.credit - l.debit) as sum')->pluck('sum', 'type');
        $out = ['mfs_entry' => (int) ($sums['mfs_entry'] ?? 0), 'mfs_commission' => (int) ($sums['mfs_commission'] ?? 0), 'recharge_load' => (int) ($sums['recharge_load'] ?? 0)];
        $total = (int) $sums->sum();

        return $out + ['other' => $total - array_sum($out), 'total' => $total];
    }

    /** @return list<array{key: string, label: string, align?: string, numeric?: bool, money?: bool}> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('mfs_commissions.report.by.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('mfs_commissions.report.cols.'.$c), 'numeric' => true, 'align' => 'right', 'money' => $c !== 'n'], self::COLS[$by])];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row, string $by): array
    {
        $out = ['name' => (string) $row['name']];

        foreach (self::COLS[$by] as $c) {
            $out[$c] = match (true) {
                $c === 'n' => Display::number((int) $row['n']),
                $row[$c] === null => $c === 'should' && ($row['way'] ?? null) !== MfsFloatRule::NONE && ($row['n'] ?? 0) > 0 ? (string) __('mfs_commissions.report.unrated') : '—',
                default => Money::signed((int) $row[$c]),
            };
        }

        return $out;
    }

    /** @param array{rows: list<array<string, mixed>>, sums: ?array<string, ?int>} $report */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns($by), array_map(fn ($r) => self::cells($r, $by), $report['rows']), self::totals($report, $by), $format, true, [(string) __('mfs_commissions.report.by_word') => (string) __('mfs_commissions.report.by.'.$by)]);
    }

    /** @return array<string, string>|null */
    public static function totals(array $report, string $by): ?array
    {
        return $report['sums'] === null ? null : self::cells(['name' => (string) __('reports.total'), 'way' => MfsFloatRule::NONE] + $report['sums'], $by);
    }

    /** One row for a company: its entries, what came later for these days, and what was on top when recharge balance was bought. */
    private static function companies(Business $business, Collection $done, Collection $rules, string $from, string $to): Collection
    {
        $later = MfsCommission::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->standing()->whereBetween('to_on', [$from, $to])->groupBy('float_id')->selectRaw('float_id::text as id, sum(amount_paisa) as sum')->pluck('sum', 'id');
        $top = DB::table('recharge_loads as r')->join('vouchers as v', 'v.id', '=', 'r.voucher_id')->where('r.business_id', $business->getKey())->where('v.status', 'posted')->whereBetween('r.day', [$from, $to])->whereColumn('r.got_paisa', '>', 'r.paid_paisa')->groupBy('r.float_id')->selectRaw('r.float_id::text as id, sum(r.got_paisa - r.paid_paisa) as sum')->pluck('sum', 'id');

        return $done->keys()->merge($later->keys())->merge($top->keys())->unique()->values()->map(function (string $id) use ($done, $later, $top, $rules) {
            $some = $done[$id] ?? collect();
            $should = $some->pluck('should')->filter(fn ($n) => $n !== null);
            $row = ['float_id' => $id, 'way' => ($rules[$id] ?? null)?->way, 'n' => (int) $some->sum('n'), 'amount' => (int) $some->sum('amount'), 'should' => $should->isEmpty() ? null : (int) $should->sum(), 'unrated' => (int) $some->sum('unrated'),
                'at_once' => (int) $some->sum('at_once'), 'later' => (int) ($later[$id] ?? 0), 'more' => (int) $some->sum('more') + (int) ($top[$id] ?? 0)];

            // What customers paid on top, and what came on top of a bought balance, is not commission by the rate.
            return $row + ['came' => $row['at_once'] + $row['later'] + $row['more'], 'missing' => $row['should'] === null ? null : $row['should'] - $row['at_once'] - $row['later']];
        });
    }

    /** @param list<array<string, mixed>> $rows @return array<string, ?int> */
    private static function sums(array $rows, string $by): array
    {
        $out = [];

        foreach (self::COLS[$by] as $c) {
            $known = array_filter(array_column($rows, $c), fn ($n) => $n !== null);
            $out[$c] = $known === [] && in_array($c, ['should', 'missing'], true) ? null : (int) array_sum($known);
        }

        return $out;
    }
}
