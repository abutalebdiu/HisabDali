<?php

namespace App\Modules\PoultryProfit\Support;

use App\Models\Business;
use Illuminate\Support\Facades\DB;

/**
 * M57.05 Costs and income of the farm that name no flock (electricity, wages,
 * eggs sold without a flock). They stand beside the flocks and are never
 * shared silently: all flocks and these together are what the books say.
 * Reads only. Added by hand (batch 35).
 */
final class Apart
{
    /** @return array{cost: int, income: int, costs: list<array{name: string, paisa: int}>, incomes: list<array{name: string, paisa: int}>} */
    public static function of(Business $business, ?string $from, string $to): array
    {
        $name = app()->getLocale() === 'en' ? 'coalesce(a.name_en, a.name_bn)' : 'a.name_bn';
        $rows = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->leftJoin('livestock_batches as b', 'b.operation_id', '=', 'l.operation_id')
            ->where('l.business_id', $business->getKey())->whereNull('b.id')->where('l.is_closing', false)->whereIn('a.account_type', ['expense', 'income'])
            ->when($from !== null, fn ($q) => $q->where('l.entry_date', '>=', $from))->where('l.entry_date', '<=', $to)
            ->groupByRaw('a.account_type, a.code, '.$name)->selectRaw("a.account_type as side, {$name} as name, sum(l.debit - l.credit)::bigint as net")->get();
        $side = function (string $side, int $sign) use ($rows): array {
            return $rows->where('side', $side)->filter(fn (object $r) => (int) $r->net !== 0)->map(fn (object $r) => ['name' => (string) $r->name, 'paisa' => $sign * (int) $r->net])->sortByDesc('paisa')->values()->all();
        };
        $costs = $side('expense', 1);
        $incomes = $side('income', -1);

        return ['cost' => array_sum(array_column($costs, 'paisa')), 'income' => array_sum(array_column($incomes, 'paisa')), 'costs' => $costs, 'incomes' => $incomes];
    }
}
