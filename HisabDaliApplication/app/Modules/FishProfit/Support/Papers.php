<?php

namespace App\Modules\FishProfit\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Models\Voucher;
use App\Modules\FishDaily\Support\Care;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M85.06 Every line of income and expense of a fish farm out of the ledger,
 * each at exactly one place: a cycle, a pond, a round of the hatchery, or
 * none of them. So all places together are the profit and loss of the
 * business. A paper that was taken back is left out with its reversal.
 *
 * Lines of a cycle carry the part of the cost a farmer knows. Medicine and
 * lime stand on one heading in the books and are told apart by the record
 * they were written with; costs of selling by the paper of the sale. Reads
 * only. Added by hand (batch 48).
 */
final class Papers
{
    /** Parts of the cost, in the order of the page. */
    public const PARTS = ['fry', 'feed', 'medicine', 'lime', 'other', 'sell'];

    /**
     * @return Collection<int, object{place: string, day: string, income: bool, part: string, heading: string, code: string, paisa: int}> place: "b-<batch>", "u-<unit>", "h-<operation>" or ""
     */
    public static function of(Business $business, string $to): Collection
    {
        $id = (string) $business->getKey();
        $name = app()->getLocale() === 'en' ? 'coalesce(a.name_en, a.name_bn)' : 'a.name_bn';
        $place = "case when b.id is not null then 'b-' || b.id::text when o.id is not null then 'h-' || o.id::text when u.id is not null then 'u-' || u.id::text else '' end";
        $rows = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->leftJoin('livestock_batches as b', 'b.operation_id', '=', 'l.operation_id')
            ->leftJoin('operations as o', fn ($j) => $j->on('o.id', '=', 'l.operation_id')->where('o.operation_type', Operation::HATCH_RUN))
            ->leftJoin('livestock_units as u', fn ($j) => $j->on('u.asset_id', '=', 'l.asset_id')->whereNull('l.operation_id'))
            ->where('l.business_id', $id)->where('l.is_closing', false)->where('l.entry_date', '<=', $to)->whereIn('a.account_type', ['income', 'expense'])
            ->where(fn ($q) => $q->whereNull('v.status')->orWhere('v.status', '<>', Voucher::REVERSED))
            ->groupByRaw("1, l.entry_date, a.account_type, a.code, {$name}, v.id, v.ref_voucher_id, v.voucher_type")->orderBy('l.entry_date')
            ->selectRaw("{$place} as place, l.entry_date as day, a.account_type, a.code, {$name} as heading, v.id as voucher_id, v.ref_voucher_id, v.voucher_type, (sum(l.debit) - sum(l.credit))::bigint as net")->get();

        $refs = $rows->contains(fn (object $r) => $r->ref_voucher_id !== null) ? DB::table('vouchers')->where('business_id', $id)->whereNotNull('ref_voucher_id')->pluck('ref_voucher_id', 'id')->all() : [];
        $cares = DB::table('livestock_records')->where('business_id', $id)->whereNotNull('voucher_id')->whereNull('cancelled_at')->whereIn('kind', ['treatment', 'water'])->get(['voucher_id', 'kind', 'details'])->mapWithKeys(fn (object $r) => [(string) $r->voucher_id => Care::what($r) === 'medicine' ? 'medicine' : 'lime'])->all();
        $harvests = DB::table('fish_sale_costs')->where('business_id', $id)->pluck('voucher_id')->mapWithKeys(fn ($v) => [(string) $v => 'sell'])->all();

        return $rows->map(function (object $r) use ($refs, $cares, $harvests) {
            $income = $r->account_type === 'income';

            return (object) ['place' => (string) $r->place, 'day' => substr((string) $r->day, 0, 10), 'income' => $income, 'code' => (string) $r->code, 'heading' => (string) $r->heading, 'paisa' => $income ? -(int) $r->net : (int) $r->net,
                'part' => $income ? ($r->code === LivestockBooksSettings::SOLD ? 'fish' : 'rest') : self::part($r, $refs, $cares, $harvests)];
        });
    }

    /** @param array<string, string> $refs a corrected paper => the one it stands for @param array<string, string> $cares @param array<string, string> $harvests */
    private static function part(object $r, array $refs, array $cares, array $harvests): string
    {
        if ($r->voucher_type === 'livestock_purchase') {
            return 'fry';
        }
        if ($r->voucher_type === 'livestock_sale') {
            return 'sell';
        }

        $of = null;

        for ($id = (string) $r->voucher_id, $n = 0; $id !== '' && $n < 20 && $of === null; $id = (string) ($refs[$id] ?? ''), $n++) {
            $of = $harvests[$id] ?? ($r->code === LivestockBooksSettings::CARE ? $cares[$id] ?? null : null);
        }

        return $of ?? match ((string) $r->code) {
            LivestockBooksSettings::BOUGHT => 'fry', LivestockBooksSettings::FEED => 'feed', LivestockBooksSettings::CARE => 'medicine', default => 'other',
        };
    }
}
