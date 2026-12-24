<?php

namespace App\Modules\HomeTax\Support;

use App\Modules\Home\Support\HomeWords;
use Illuminate\Support\Facades\DB;

/** M52.06 The entries behind the lines: day, number, heading, words and sum. An entry that was taken back in the same days is left out with its counterpart, so the entries add up to the sum of the heading. Added by hand (batch 32). */
final class Entries
{
    /**
     * @param  ?list<string>  $codes  only these headings
     * @return list<array{account: string, code: string, name: string, side: string, day: string, number: string, words: string, paisa: int, voucher: ?string}>
     */
    public static function of(string $businessId, string $from, string $to, ?array $codes = null): array
    {
        $en = app()->getLocale() === 'en';

        return DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')->join('ledger_entries as e', 'e.id', '=', 'll.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('ll.business_id', $businessId)->whereIn('a.account_type', ['income', 'expense'])->where('ll.is_closing', false)->whereBetween('ll.entry_date', [$from, $to])
            ->when($codes !== null, fn ($q) => $q->whereIn('a.code', $codes))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as x')->whereBetween('x.entry_date', [$from, $to])->where(fn ($w) => $w->whereColumn('x.reverses_entry_id', 'e.id')->orWhereColumn('x.id', 'e.reverses_entry_id')))
            ->orderBy('a.account_type', 'desc')->orderBy('a.code')->orderBy('ll.entry_date')->orderBy('e.posted_at')->orderBy('ll.id')
            ->select(['a.id as account', 'a.code', 'a.name_bn', 'a.name_en', 'a.account_type', 'll.entry_date', 'll.debit', 'll.credit', 'll.description as line_words', 'v.number', 'v.id as voucher', 'v.notes'])
            ->get()->map(fn ($r) => [
                'account' => (string) $r->account, 'code' => (string) $r->code, 'name' => (string) ($en ? ($r->name_en ?: $r->name_bn) : $r->name_bn), 'side' => $r->account_type === 'income' ? 'income' : 'costs',
                'day' => substr((string) $r->entry_date, 0, 10), 'number' => (string) $r->number, 'words' => (string) (HomeWords::show($r->line_words) ?: HomeWords::show($r->notes)),
                'paisa' => $r->account_type === 'income' ? (int) $r->credit - (int) $r->debit : (int) $r->debit - (int) $r->credit, 'voucher' => $r->voucher === null ? null : (string) $r->voucher,
            ])->all();
    }
}
