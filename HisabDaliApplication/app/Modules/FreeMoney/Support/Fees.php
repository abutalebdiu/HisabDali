<?php

namespace App\Modules\FreeMoney\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\FreeMoney\Models\FreeWallet;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M47.03 What marketplaces kept and what taking the money out cost, read
 * from the books and apart from each other: 5998 and 5999 of every voucher
 * that stands, beside what clients paid through that wallet before any fee.
 * A receipt pays the claim on the client (1100) or is an advance (2190) at
 * the rate of the invoice; with the difference of the rate (4963, 5997) that
 * is the money of the day. No percent of any marketplace is known to the
 * software: the percent here is what was really kept. Added by hand (batch
 * 29).
 */
final class Fees
{
    public const REPORT = 'service.freelance.fees';

    public const BY = ['wallet', 'month', 'project'];

    private const GROSS = ['1100', '2190', WalletBook::GAINED, WalletBook::LOST];

    /** @return array{rows: list<array{key: string, label: string, gross: int, market: int, move: int, percent: ?string}>, total: array{gross: int, market: int, move: int, percent: ?string}} */
    public static function table(Business $business, string $from, string $to, string $by): array
    {
        $lines = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('vouchers as v', 'v.journal_entry_id', '=', 'l.entry_id')
            ->where('l.business_id', $business->getKey())->where('v.status', Voucher::POSTED)->whereBetween('l.entry_date', [$from, $to])
            ->where(fn ($q) => $q->whereIn('a.code', [WalletBook::MARKET_FEE, WalletBook::MOVE_FEE])->orWhere(fn ($q) => $q->where('v.voucher_type', 'free_receipt')->whereIn('a.code', self::GROSS)))
            // The wallet it left first: a transfer has two.
            ->leftJoinLateral(DB::table('free_wallet_moves as m')->whereColumn('m.voucher_id', 'v.id')->orderBy('m.minor')->limit(1)->select('m.wallet_id'), 'w')
            ->groupBy('w.wallet_id', DB::raw("to_char(l.entry_date, 'YYYY-MM')"), 'l.operation_id', 'a.code')
            ->selectRaw("w.wallet_id, to_char(l.entry_date, 'YYYY-MM') AS month, l.operation_id, a.code, SUM(l.debit) - SUM(l.credit) AS net")->get();

        $sums = [];

        foreach ($lines as $line) {
            $key = (string) match ($by) {
                'month' => $line->month, 'project' => $line->operation_id, default => $line->wallet_id
            };
            $sums[$key] ??= ['gross' => 0, 'market' => 0, 'move' => 0];
            match ((string) $line->code) {
                WalletBook::MARKET_FEE => $sums[$key]['market'] += (int) $line->net,
                WalletBook::MOVE_FEE => $sums[$key]['move'] += (int) $line->net,
                default => $sums[$key]['gross'] -= (int) $line->net,
            };
        }

        $sums = array_filter($sums, fn (array $s) => array_filter($s) !== []);
        $names = self::names($by, array_filter(array_map('strval', array_keys($sums))));
        $rows = array_map(fn (string $key, array $s) => ['key' => $key, 'label' => $names[$key] ?? (string) __('free_money.fees.none_'.$by)] + $s + ['percent' => self::percent($s['market'], $s['gross'])], array_map('strval', array_keys($sums)), $sums);
        usort($rows, fn (array $a, array $b) => $by === 'month' ? $b['key'] <=> $a['key'] : [$a['key'] === '', $b['market'] + $b['move']] <=> [$b['key'] === '', $a['market'] + $a['move']]);
        $total = array_map(fn (string $k) => (int) array_sum(array_column($rows, $k)), ['gross' => 'gross', 'market' => 'market', 'move' => 'move']);

        return ['rows' => $rows, 'total' => $total + ['percent' => self::percent($total['market'], $total['gross'])]];
    }

    /** "12.5" of a hundred, two places at most; null when nothing came in. */
    public static function percent(int $fee, int $gross): ?string
    {
        if ($gross <= 0 || $fee < 0) {
            return null;
        }

        $bp = Wallets::share($fee, 10000, $gross);

        return rtrim(rtrim(sprintf('%d.%02d', intdiv($bp, 100), $bp % 100), '0'), '.');
    }

    /** @param array<string, mixed> $table @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} */
    public static function sheet(array $table, string $by): array
    {
        $column = fn (string $k, bool $money = true) => ['key' => $k, 'label' => (string) __('free_money.fees.columns.'.$k)] + ($money ? ['money' => true, 'align' => 'right'] : []);
        $cells = fn (array $r) => ['gross' => Fmt::money($r['gross']), 'market' => Fmt::money($r['market']), 'percent' => $r['percent'] === null ? '' : Display::digits($r['percent']).'%', 'move' => Fmt::money($r['move'])];

        return ['columns' => [$column($by, false), $column('gross'), $column('market'), ['align' => 'right'] + $column('percent', false), $column('move')], 'rows' => array_map(fn (array $r) => [$by => $r['label']] + $cells($r), $table['rows']), 'totals' => $table['rows'] === [] ? null : [$by => (string) __('reports.total')] + $cells($table['total'])];
    }

    /** @param array<string, mixed> $sheet */
    public static function export(Request $request, array $sheet, ReportPeriod $period): ?Response
    {
        $format = $request->query('export');

        return ! is_string($format) || $format === '' || $period->error !== null ? null : ReportExport::respond(CurrentBusiness::get(), $request->user(), ReportRegistry::find(self::REPORT), $period, $sheet['columns'], $sheet['rows'], $sheet['totals'], $format, true);
    }

    /** @param list<string> $keys @return array<string, string> */
    private static function names(string $by, array $keys): array
    {
        return match ($by) {
            'month' => array_combine($keys, array_map(fn (string $m) => Fmt::month($m), $keys)),
            'project' => FreeProject::query()->withoutGlobalScope('business')->whereIn('id', $keys)->with('party')->get()->mapWithKeys(fn (FreeProject $p) => [(string) $p->getKey() => $p->label()])->all(),
            default => FreeWallet::query()->withoutGlobalScope('business')->whereIn('id', $keys)->get()->mapWithKeys(fn (FreeWallet $w) => [(string) $w->getKey() => $w->label()])->all(),
        };
    }
}
