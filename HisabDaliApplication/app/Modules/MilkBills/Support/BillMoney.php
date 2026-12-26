<?php

namespace App\Modules\MilkBills\Support;

use App\Models\Business;
use App\Modules\MilkBills\Models\MilkBill;
use App\Modules\Parties\Support\PartiesSettings;
use App\Modules\Parties\Support\PartyBalances;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M58.05 What of a bill is paid and what is owed: never stored, worked out
 * from the ledger each time. Money that comes in pays the oldest debt first,
 * whatever it was for (another sale of the same person too), so what a person
 * still owes lies on his newest debts. Reads only. Added by hand (batch 36).
 */
final class BillMoney
{
    /**
     * @param  Collection<int, MilkBill>  $bills  with trade and customer
     * @return array<string, array{paid: int, owed: int, due: int, state: string}> by bill id; due = all he owes now (below zero: his advance), state = paid|part|due|undone
     */
    public static function of(Business $b, Collection $bills): array
    {
        $party = fn (MilkBill $m) => (string) $m->customer->party_id;
        [$due, $owed] = self::owed($b, $bills->map($party)->unique()->values()->all());

        return $bills->mapWithKeys(function (MilkBill $m) use ($due, $owed, $party) {
            $left = $m->isUndone() ? 0 : min($m->total_paisa, $owed[(string) $m->trade->voucher_id] ?? 0);

            return [(string) $m->getKey() => ['paid' => $m->isUndone() ? 0 : $m->total_paisa - $left, 'owed' => $left, 'due' => $due[$party($m)] ?? 0, 'state' => $m->isUndone() ? 'undone' : ($left <= 0 ? 'paid' : ($left < $m->total_paisa ? 'part' : 'due'))]];
        })->all();
    }

    /** @param list<string> $partyIds @return array{0: array<string, int>, 1: array<string, int>} what each owes, and what is open of each voucher */
    private static function owed(Business $b, array $partyIds): array
    {
        $due = PartyBalances::receivables((string) $b->getKey(), $partyIds);
        $left = array_filter($due, fn (int $p) => $p > 0);

        if ($left === []) {
            return [$due, []];
        }

        $debts = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->where('l.business_id', $b->getKey())->whereIn('l.party_id', array_keys($left))->where('a.code', (string) PartiesSettings::get('credit.account'))
            ->whereNull('e.reverses_entry_id')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as r')->whereColumn('r.reverses_entry_id', 'e.id'))
            ->groupBy('l.party_id', 'l.entry_id', 'l.entry_date', 'e.voucher_id', 'e.posted_at')->havingRaw('sum(l.debit) > sum(l.credit)')->orderByDesc('l.entry_date')->orderByDesc('e.posted_at')->orderByDesc('l.entry_id')
            ->selectRaw('l.party_id, e.voucher_id, sum(l.debit) - sum(l.credit) as net')->get();
        $open = [];

        foreach ($debts as $d) {
            $take = min((int) $d->net, $left[(string) $d->party_id]);
            $left[(string) $d->party_id] -= $take;
            $d->voucher_id === null || $take <= 0 || $open[(string) $d->voucher_id] = ($open[(string) $d->voucher_id] ?? 0) + $take;
        }

        return [$due, $open];
    }
}
