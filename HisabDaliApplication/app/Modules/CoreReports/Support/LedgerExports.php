<?php

namespace App\Modules\CoreReports\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Ledger\Support\LedgerReport;
use Illuminate\Support\Facades\DB;

/**
 * M23.02 FR-M23.02-11: the trial balance (RPT-06) and an account statement
 * (RPT-07) of M13.01 as reports that can be printed and exported, with the
 * figures of LedgerReport unchanged (BR-M23.02-09). Added by hand. Read only.
 *
 *  - trial balance: every account with a balance on the date, its debit or
 *    credit balance, the two totals and "মিলেছে" / "মেলেনি";
 *  - statement: the opening balance, each line with its running balance,
 *    the late-posted mark of M13.01, and the closing balance.
 */
final class LedgerExports
{
    /** @return array{rows: list<array<string, mixed>>, total_debit: int, total_credit: int, balanced: bool} */
    public static function trialBalance(Business $business, string $asOf): array
    {
        $trial = LedgerReport::trialBalance($business, $asOf);

        return [
            'rows' => array_map(fn ($r) => ['account_id' => (string) $r['account']->id, 'code' => (string) $r['account']->code, 'name' => $r['account']->label(),
                'debit' => $r['debit'], 'credit' => $r['credit']], $trial['rows']),
            'total_debit' => $trial['total_debit'],
            'total_credit' => $trial['total_credit'],
            'balanced' => $trial['balanced'],
        ];
    }

    public static function trialColumns(): array
    {
        $c = fn (string $key, string $align = 'left') => ['key' => $key, 'label' => __('core_reports.trial.cols.'.$key), 'money' => false, 'align' => $align];

        return [$c('code'), $c('name'), $c('debit', 'right'), $c('credit', 'right')];
    }

    public static function trialPresent(array $rows, string $asOf): array
    {
        $from = LedgerReport::fiscalYearStart($asOf);

        return array_map(fn ($r) => [
            'code' => $r['code'],
            'name' => $r['name'],
            'debit' => $r['debit'] ? Fmt::money($r['debit']) : '',
            'credit' => $r['credit'] ? Fmt::money($r['credit']) : '',
            // An account opens its statement (RPT-07).
            'url' => route('panel.reports.account_statement', ['account_id' => $r['account_id'], 'period' => 'custom', 'from' => $from, 'to' => $asOf]),
        ], $rows);
    }

    /**
     * Every line of the statement (all pages of LedgerReport::statement),
     * with the voucher number of each line.
     *
     * @return array{opening: ?int, closing: ?int, money_in: ?int, money_out: ?int, lines: list<array<string, mixed>>}
     */
    public static function statement(Account $account, string $from, string $to): array
    {
        $first = LedgerReport::statement($account, $from, $to, 1);
        $pages = [$first['lines']];

        for ($page = 2; $page <= $first['lines']->lastPage(); $page++) {
            $pages[] = LedgerReport::statement($account, $from, $to, $page)['lines'];
        }

        $lines = [];
        foreach ($pages as $p) {
            foreach ($p->items() as $line) {
                $lines[] = $line;
            }
        }

        $voucherIds = array_values(array_unique(array_filter(array_map(fn ($l) => $l->entry?->voucher_id, $lines))));
        $numbers = $voucherIds === [] ? collect() : DB::table('vouchers')->whereIn('id', $voucherIds)->pluck('number', 'id');

        return [
            'opening' => $first['opening'],
            'closing' => $first['closing'],
            'money_in' => $first['money_in'],
            'money_out' => $first['money_out'],
            'hidden' => $first['hidden'],
            'lines' => array_map(fn ($l) => [
                'date' => \Carbon\Carbon::parse($l->entry_date)->toDateString(),
                'voucher_id' => $l->entry?->voucher_id ? (string) $l->entry->voucher_id : null,
                'entry_id' => (string) $l->entry_id,
                'number' => $l->entry?->voucher_id ? (string) ($numbers[$l->entry->voucher_id] ?? '') : '',
                'description' => trim((string) \App\Modules\Operations\Support\OthersWork::clean($l->description ?: $l->entry?->description)).($l->party ? ' · '.$l->party->name : '').($l->veiled ? ' ('.__('ledger.ticket_hidden.line').')' : ''),
                'late' => (bool) ($l->entry?->posted_late ?? false),
                'reversal' => $l->entry?->entry_kind === 'reversal',
                'debit' => (int) $l->debit,
                'credit' => (int) $l->credit,
                'balance' => $l->getAttribute('running_balance'),
            ], $lines),
        ];
    }

    /** A sum of the statement, or that this reader may not see it (batch 30, M44.04). */
    public static function sum(?int $paisa): string
    {
        return $paisa === null ? __('ledger.ticket_hidden.sum') : Fmt::money($paisa);
    }

    public static function statementColumns(): array
    {
        $c = fn (string $key, string $align = 'left') => ['key' => $key, 'label' => __('core_reports.statement.cols.'.$key), 'money' => false, 'align' => $align];

        return [$c('date'), $c('number'), $c('description'), $c('debit', 'right'), $c('credit', 'right'), $c('balance', 'right')];
    }

    /** The opening line, the lines, in order. */
    public static function statementPresent(array $s): array
    {
        $out = [[
            'date' => '', 'number' => '', 'description' => __('core_reports.statement.opening'),
            'debit' => '', 'credit' => '', 'balance' => self::sum($s['opening']),
        ]];

        \App\Modules\Vouchers\Support\VoucherAccess::know(array_column($s['lines'], 'voucher_id'));

        foreach ($s['lines'] as $l) {
            $out[] = [
                'date' => Fmt::date($l['date']),
                'number' => $l['number'],
                'description' => $l['description']
                    .($l['reversal'] ? ' ('.__('core_reports.reversal_row').')' : '')
                    .($l['late'] ? ' · '.__('core_reports.statement.late') : ''),
                'debit' => $l['debit'] ? Fmt::money($l['debit']) : '',
                'credit' => $l['credit'] ? Fmt::money($l['credit']) : '',
                'balance' => $l['balance'] === null ? '—' : Fmt::money((int) $l['balance']),
                'url' => \App\Modules\Vouchers\Support\VoucherAccess::url($l['voucher_id'], $l['entry_id']),
            ];
        }

        return $out;
    }
}
