<?php

namespace App\Modules\RentBills\Support;

use App\Models\Business;
use App\Modules\MessMoney\Support\Months;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\Tenants\Models\RentTenancy;
use Illuminate\Support\Facades\DB;

/** M55.03 What was billed (rent, other bills) and how it was settled (money less what was given back, advance, let off) in a time, from the entries that stand. It only reads. Added by hand (batch 34). */
final class CollectionReport
{
    public const BY = ['house', 'tenant', 'month'];

    /** @return list<array{label: string, rent: int, bills: int, billed: int, taken: int, set_off: int, let_off: int}> paisa */
    public static function rows(Business $business, string $from, string $until, string $by): array
    {
        $lines = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('l.business_id', $business->getKey())->where('v.status', 'posted')->whereIn('v.voucher_type', ['rent_bill', 'rent_take', 'rent_back', 'rent_set_off', 'rent_let_off'])->whereIn('a.code', ['1100', '4050', '4992'])->whereBetween('l.entry_date', [$from, $until])
            ->groupBy('v.party_id', 'v.asset_id', 'v.voucher_type', 'a.code', DB::raw("to_char(l.entry_date, 'YYYY-MM')"))
            ->selectRaw("v.party_id, v.asset_id, v.voucher_type as type, a.code, to_char(l.entry_date, 'YYYY-MM') as month, SUM(l.debit - l.credit) as s")->get();
        $who = RentDues::tenancies($business)->keyBy(fn (RentTenancy $t) => RentBooks::key($t));
        $out = [];

        foreach ($lines as $l) {
            $t = $who[RentBooks::key((string) $l->party_id, $l->asset_id)] ?? null;
            $label = match ($by) {
                'month' => $l->month,
                'tenant' => $t === null ? '' : $t->unit->fullLabel().', '.$t->party?->name,
                default => (string) $t?->unit->house?->label(),
            };
            $label = $label === '' ? (string) __('rent_bills.report.unknown') : $label;
            $out[$label] ??= ['label' => $label, 'rent' => 0, 'bills' => 0, 'billed' => 0, 'taken' => 0, 'set_off' => 0, 'let_off' => 0];
            $key = $l->type === 'rent_bill' ? ['4050' => 'rent', '4992' => 'bills', '1100' => 'billed'][$l->code] : ($l->code === '1100' ? ['rent_take' => 'taken', 'rent_back' => 'taken', 'rent_set_off' => 'set_off', 'rent_let_off' => 'let_off'][$l->type] : null);
            $key === null || $out[$label][$key] += $key === 'billed' ? (int) $l->s : -(int) $l->s;
        }

        ksort($out, SORT_NATURAL);

        return array_values(array_map(fn (array $r) => $by === 'month' ? ['label' => Months::label($r['label'])] + $r : $r, $out));
    }
}
