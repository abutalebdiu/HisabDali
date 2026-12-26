<?php

namespace App\Modules\FatProfit\Support;

use App\Models\Business;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M59.05, M58.06 Income that names no animal, by heading: the other half of CowCosts::loose(), so that animals and these together are what the books say. A flock kept beside them has a book of its own and is in neither half. Reads only. Added by hand (batch 36). */
final class LooseIncome
{
    /** @return Collection<int, object{code: string, name: string, paisa: int}> the largest first */
    public static function of(Business $b, string $from, string $to): Collection
    {
        $name = app()->getLocale() === 'en' ? 'coalesce(a.name_en, a.name_bn)' : 'a.name_bn';

        return DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')
            ->leftJoin('livestock_units as u', fn ($j) => $j->on('u.asset_id', '=', 'll.asset_id')->whereNull('ll.operation_id')->where('u.form', LivestockUnit::ANIMAL))
            ->leftJoin('livestock_batches as lb', 'lb.operation_id', '=', 'll.operation_id')
            ->where('ll.business_id', $b->getKey())->where('a.account_type', 'income')->where('ll.is_closing', false)->whereBetween('ll.entry_date', [$from, $to])->whereNull('u.id')->whereNull('lb.id')
            ->groupBy('a.code', 'a.name_bn', 'a.name_en')->havingRaw('sum(ll.credit) - sum(ll.debit) <> 0')->orderByRaw('3 desc')
            ->selectRaw("a.code, {$name} as name, (sum(ll.credit) - sum(ll.debit))::bigint as paisa")->get()->map(fn (object $r) => (object) ['code' => (string) $r->code, 'name' => (string) $r->name, 'paisa' => (int) $r->paisa]);
    }
}
