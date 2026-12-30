<?php

namespace App\Modules\Parties\Support;

use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Facades\DB;

/**
 * M10.02, M10.03, M10.05 The account of one party as that party may see it:
 * what stands on the accounts of customers and suppliers, by day, with the
 * kind of paper and its number, never the words somebody wrote on it
 * (FR-M10.03-08). Taken out of PartyLinks for the link in an SMS too. Added
 * by hand (batch 50).
 */
final class PartyStatement
{
    /**
     * @param  int|null  $rows  at most so many of the last lines; what is before them is in "opening"
     * @return array{opening: int, net: int, rows: list<array{date: string, number: ?string, description: ?string, debit: int, credit: int, running: int}>}
     */
    public static function of(string $businessId, string $partyId, string $from, string $to, ?int $rows = null): array
    {
        $base = fn () => DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.business_id', $businessId)->where('l.party_id', $partyId)->whereIn('a.code', array_map(strval(...), (array) PartyLinkSettings::get('statement_codes')));

        $net = (int) $base()->where('l.entry_date', '<=', $to)->selectRaw('COALESCE(SUM(l.debit), 0) - COALESCE(SUM(l.credit), 0) AS n')->value('n');
        $lines = $base()->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->whereBetween('l.entry_date', [$from, $to])->orderByDesc('l.entry_date')->orderByDesc('e.posted_at')->orderByDesc('l.line_no')
            ->limit($rows ?? (int) PartyLinkSettings::get('statement_rows'))
            ->get(['l.entry_date', 'v.number', 'v.voucher_type', 'e.entry_kind', 'l.debit', 'l.credit'])->reverse()->values();

        $running = $opening = $net - (int) $lines->sum('debit') + (int) $lines->sum('credit');
        $out = [];

        foreach ($lines as $l) {
            $running += (int) $l->debit - (int) $l->credit;
            $out[] = [
                'date' => (string) $l->entry_date,
                'number' => $l->number,
                'description' => $l->voucher_type ? (string) __('party_links.paper.'.($l->entry_kind === 'reversal' ? 'reversal' : 'entry'), ['type' => Vouchers::label((string) $l->voucher_type)]) : null,
                'debit' => (int) $l->debit,
                'credit' => (int) $l->credit,
                'running' => $running,
            ];
        }

        return ['opening' => $opening, 'net' => $net, 'rows' => $out];
    }
}
