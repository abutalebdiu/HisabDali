<?php

namespace App\Modules\HomeReports\Support;

use App\Models\Business;
use App\Modules\Family\Support\FamilyRights;
use App\Modules\Home\Support\Home;
use App\Modules\Reports\Support\ModuleSwitch;
use Illuminate\Support\Facades\DB;

/** M52.06 The costs of a family by whose they were (family_marks of M53.02): the common ones first, then each member; together they are all expenses of the days. Only for who may see the costs of everybody. Added by hand (batch 32). */
final class MemberCosts
{
    /** @return ?array{rows: list<array{name: string, paisa: int}>, common: int, own: int} null for a book of one person */
    public static function of(Business $business, string $from, string $to): ?array
    {
        if (! Home::isFamily($business) || ! ModuleSwitch::on($business, 'M53') || FamilyRights::mine()->sees !== FamilyRights::ALL) {
            return null;
        }

        $rows = DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')->join('ledger_entries as e', 'e.id', '=', 'll.entry_id')
            ->leftJoin('family_marks as k', 'k.voucher_id', '=', 'e.voucher_id')->leftJoin('family_members as m', 'm.id', '=', 'k.member_id')
            ->where('ll.business_id', $business->getKey())->where('a.account_type', 'expense')->where('ll.is_closing', false)->whereBetween('ll.entry_date', [$from, $to])
            ->groupBy('m.id', 'm.name')->selectRaw('m.id, m.name, SUM(ll.debit) - SUM(ll.credit) AS paisa')->get();
        $common = (int) $rows->firstWhere('id', null)?->paisa;
        $own = $rows->whereNotNull('id')->filter(fn ($r) => (int) $r->paisa !== 0)->sortByDesc(fn ($r) => (int) $r->paisa)->map(fn ($r) => ['name' => (string) $r->name, 'paisa' => (int) $r->paisa])->values()->all();

        if ($common === 0 && $own === []) {
            return null;
        }

        return ['rows' => [['name' => (string) __('home_reports.common'), 'paisa' => $common], ...$own], 'common' => $common, 'own' => array_sum(array_column($own, 'paisa'))];
    }
}
