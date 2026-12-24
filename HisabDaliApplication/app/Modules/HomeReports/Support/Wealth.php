<?php

namespace App\Modules\HomeReports\Support;

use App\Models\Business;
use App\Modules\HomeSavings\Support\Savings;
use Illuminate\Support\Facades\DB;

/**
 * M52.06 "আমার যা আছে আর যা দেনা": what a home has and owes on a day, from
 * the ledger alone, so that everything together always meets the books.
 * People and savings are named only when the reader may see that page; a
 * person or an account on the other side of zero stands on the other side
 * of the page. Added by hand (batch 32).
 */
final class Wealth
{
    /** Order of the groups on the page. */
    public const HAVE = ['money', 'savings', 'lent', 'due', 'things'];

    public const OWE = ['borrowed', 'bills', 'other'];

    /**
     * @return array{have: array<string, list<array{name: string, paisa: int, id: ?string, account: string, kind: string}>>, owe: array<string, list<array{name: string, paisa: int, id: ?string, account: string, kind: string}>>, has: int, owes: int, net: int}
     */
    public static function of(Business $business, string $day, bool $people = true, bool $savings = true): array
    {
        $known = self::savings($business, $day);
        $out = ['have' => array_fill_keys(self::HAVE, []), 'owe' => array_fill_keys(self::OWE, [])];

        foreach (self::rows((string) $business->getKey(), $day) as $r) {
            $group = self::group($r);
            $by = null;

            if ($group === 'savings') {
                $by = $savings ? $r->operation_id : null;
                $name = $by !== null ? ($known[(string) $by]['name'] ?? $r->title ?? $r->name) : $r->name;
            } else {
                $by = $people ? $r->party_id : null;
                $name = $by !== null ? $r->party : $r->name;
            }

            $have = (int) $r->net > 0;
            $side = $have ? 'have' : 'owe';
            $place = self::place($group, $have);
            $key = $r->code.'|'.($by ?? '');
            $out[$side][$place][$key] ??= ['name' => (string) $name, 'paisa' => 0, 'id' => $by === null ? null : (string) $by, 'account' => (string) $r->code,
                // bank, cash, mobile_wallet ... of a place of money; goal, dps, fdr, certificate ... of a saving.
                'kind' => $group === 'savings' ? ($known[(string) $r->operation_id]['kind'] ?? 'other') : (string) $r->subtype];
            $out[$side][$place][$key]['paisa'] += abs((int) $r->net);
        }

        foreach (['have', 'owe'] as $side) {
            foreach ($out[$side] as $place => $rows) {
                $rows = array_values($rows);
                $place === 'money' || usort($rows, fn (array $a, array $b) => $b['paisa'] <=> $a['paisa']);
                $out[$side][$place] = $rows;
            }
        }

        $sum = fn (array $groups) => array_sum(array_map(fn (array $rows) => array_sum(array_column($rows, 'paisa')), $groups));
        [$has, $owes] = [$sum($out['have']), $sum($out['owe'])];

        return $out + ['has' => $has, 'owes' => $owes, 'net' => $has - $owes];
    }

    /** One row for each account, person and saving that is not zero. @return list<object> */
    private static function rows(string $businessId, string $day): array
    {
        $en = app()->getLocale() === 'en';

        return DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')
            ->leftJoin('parties as p', 'p.id', '=', 'll.party_id')->leftJoin('operations as o', fn ($j) => $j->on('o.id', '=', 'll.operation_id')->where('a.code', HomeFigures::SAVINGS))
            ->where('ll.business_id', $businessId)->whereIn('a.account_type', ['asset', 'liability'])->where('ll.entry_date', '<=', $day)
            ->groupBy('a.code', 'a.name_bn', 'a.name_en', 'a.account_type', 'a.subtype', 'a.is_payment_account', 'll.party_id', 'p.name', 'o.id', 'o.title')
            ->havingRaw('SUM(ll.debit) <> SUM(ll.credit)')->orderBy('a.code')->orderBy('p.name')
            ->selectRaw('a.code, '.($en ? 'COALESCE(a.name_en, a.name_bn)' : 'a.name_bn').' AS name, a.account_type, a.subtype, a.is_payment_account, ll.party_id, p.name AS party, o.id AS operation_id, o.title, SUM(ll.debit) - SUM(ll.credit) AS net')
            ->get()->all();
    }

    private static function group(object $r): string
    {
        return match (true) {
            (bool) $r->is_payment_account => 'money',
            (string) $r->code === HomeFigures::SAVINGS => 'savings',
            in_array($r->subtype, ['loan_given', 'loan'], true) => 'loan',
            in_array($r->subtype, ['receivable', 'advance'], true) => 'due',
            $r->subtype === 'payable' => 'bills',
            $r->account_type === 'asset' => 'things',
            default => 'other',
        };
    }

    private static function place(string $group, bool $have): string
    {
        return $have
            ? match ($group) {
                'loan' => 'lent', 'bills', 'other' => 'due', default => $group
            }
        : match ($group) {
            'loan' => 'borrowed', 'bills' => 'bills', default => 'other'
        };
    }

    /** What the person calls each saving, and its kind. @return array<string, array{name: string, kind: string}> operation id => */
    private static function savings(Business $business, string $day): array
    {
        $out = [];

        foreach (Savings::figures($business, $day) as $f) {
            $out[(string) $f['saving']->operation_id] = ['name' => $f['saving']->name(), 'kind' => (string) $f['kind']];
        }

        return $out;
    }
}
