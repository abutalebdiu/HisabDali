<?php

namespace App\Modules\RentProfit\Support;

use App\Models\Business;
use App\Modules\Properties\Models\RentHouse;
use App\Modules\Properties\Models\RentUnit;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentMoney\Support\Types\RentType;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M55.06 What each house and unit brought in and cost, read from the ledger
 * by the asset on the line and never stored:
 *
 *   rent     4050        bills  4992        income  every other income
 *   repairs  5160        tax    5983        let_off 5950        other  every other expense
 *   cost     all four of these together     left = rent + bills + income - cost
 *   in_hand  what tenants really paid (rent_take, less what was given back: rent_back), whichever month it was for
 *
 * Income counts when the bill is made. What stands on no house is given
 * apart (none) and is not shared out; houses and none together are the
 * profit and loss of the business (ProfitLoss). The advance of a tenant is no
 * income. The entry that closes a year does not count. Added by hand (batch
 * 34).
 */
final class HouseProfit
{
    public const KINDS = ['4050' => 'rent', '4992' => 'bills', '5160' => 'repairs', '5983' => 'tax', '5950' => 'let_off'];

    public const INCOMES = ['rent', 'bills', 'income'];

    public const COSTS = ['repairs', 'other', 'tax', 'let_off'];

    public const START = ['rent' => 0, 'bills' => 0, 'income' => 0, 'repairs' => 0, 'other' => 0, 'tax' => 0, 'let_off' => 0, 'got' => 0, 'cost' => 0, 'left' => 0, 'in_hand' => 0];

    /**
     * Each house: id, name, sums, heads (name => paisa), whole (what stands on the house itself), units (id, name, sums, owed, advance, days, lost), owed, advance, days, lost.
     *
     * @return array{houses: list<array<string, mixed>>, none: array<string, mixed>, total: array<string, mixed>, owed: int, ahead: int, advance: int}
     */
    public static function of(Business $business, string $from, string $until): array
    {
        $lines = self::lines($business, $from, $until);
        $hand = self::inHand($business, $from, $until);
        $dues = RentBooks::dues($business, $until);
        $advances = RentBooks::advances($business, $until);
        $byUnit = fn (array $all, bool $above) => collect($all)->filter(fn (int $s) => $above ? $s > 0 : $s < 0)->groupBy(fn ($s, string $key) => explode('|', $key)[1] ?? '')->map(fn ($g) => abs((int) $g->sum()));
        [$owed, $held] = [$byUnit($dues, true), $byUnit($advances, true)];
        $houses = RentHouse::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['units.tenancies'])->get()->sort(fn (RentHouse $a, RentHouse $b) => strnatcasecmp((string) $a->name, (string) $b->name));
        $out = [];
        $seen = [];

        foreach ($houses as $house) {
            $id = (string) $house->getKey();
            $units = [];
            $mine = collect($lines->get($id, []));
            $whole = self::sum($mine, $hand[$id] ?? 0);
            $seen[$id] = true;

            foreach ($house->units->sort(fn (RentUnit $a, RentUnit $b) => ($a->floor ?? 999) <=> ($b->floor ?? 999) ?: strnatcasecmp((string) $a->number, (string) $b->number)) as $unit) {
                $key = (string) $unit->getKey();
                $seen[$key] = true;
                $rows = collect($lines->get($key, []));
                $mine = $mine->concat($rows);
                $row = ['id' => $key, 'name' => $unit->label(), 'sums' => self::sum($rows, $hand[$key] ?? 0), 'owed' => $owed[$key] ?? 0, 'advance' => $held[$key] ?? 0] + EmptyDays::of($unit, $from, $until);

                // A unit put away long ago says nothing in a time without it.
                if ($unit->isActive() || array_filter($row['sums']) !== [] || $row['owed'] !== 0 || $row['advance'] !== 0) {
                    $units[] = $row;
                }
            }

            $sums = self::add([$whole, ...array_column($units, 'sums')]);

            if ($house->isActive() || array_filter($sums) !== [] || $units !== []) {
                $lost = array_filter(array_column($units, 'lost'), fn ($v) => $v !== null);
                $out[] = ['id' => $id, 'name' => $house->label(), 'sums' => $sums, 'heads' => self::heads($mine), 'whole' => $whole, 'units' => $units, 'owed' => array_sum(array_column($units, 'owed')), 'advance' => array_sum(array_column($units, 'advance')),
                    'days' => array_sum(array_column($units, 'days')), 'lost' => $lost === [] ? null : array_sum($lost)];
            }
        }

        $rest = $lines->reject(fn ($v, string $k) => isset($seen[$k]))->flatten(1);
        $none = ['sums' => self::sum($rest, array_sum(array_diff_key($hand, $seen))), 'heads' => self::heads($rest)];

        return ['houses' => $out, 'none' => $none, 'total' => self::add([$none['sums'], ...array_column($out, 'sums')]), 'owed' => (int) collect($dues)->filter(fn (int $s) => $s > 0)->sum(), 'ahead' => (int) abs(collect($dues)->filter(fn (int $s) => $s < 0)->sum()), 'advance' => (int) array_sum($advances)];
    }

    /** Several rows together. @param list<array<string, int>> $rows @return array<string, int> */
    public static function add(array $rows): array
    {
        $out = self::START;

        foreach ($rows as $row) {
            foreach ($out as $key => $sum) {
                $out[$key] = $sum + (int) ($row[$key] ?? 0);
            }
        }

        return $out;
    }

    /** @param Collection<int, object> $lines @return array<string, int> */
    private static function sum(Collection $lines, int $hand): array
    {
        $out = self::START;

        foreach ($lines as $line) {
            $kind = self::KINDS[$line->code] ?? ($line->account_type === 'income' ? 'income' : 'other');
            $out[$kind] += $line->account_type === 'income' ? (int) $line->net : -(int) $line->net;
        }

        $out['got'] = array_sum(array_intersect_key($out, array_flip(self::INCOMES)));
        $out['cost'] = array_sum(array_intersect_key($out, array_flip(self::COSTS)));
        $out['left'] = $out['got'] - $out['cost'];
        $out['in_hand'] = $hand;

        return $out;
    }

    /** Costs by heading, the largest first. @param Collection<int, object> $lines @return array<string, int> */
    private static function heads(Collection $lines): array
    {
        $en = app()->getLocale() === 'en';

        return $lines->where('account_type', 'expense')->groupBy('code')->mapWithKeys(fn ($g) => [(string) ($en ? $g->first()->name_en : $g->first()->name_bn) => -(int) $g->sum('net')])->filter()->sortDesc()->all();
    }

    /** Net of every income and expense account by asset ('' = none). @return Collection<string, Collection<int, object>> */
    private static function lines(Business $business, string $from, string $until): Collection
    {
        return self::ledger($business, $from, $until)->whereIn('a.account_type', ['income', 'expense'])->where('l.is_closing', false)
            ->groupBy('l.asset_id', 'a.code', 'a.account_type', 'a.name_bn', 'a.name_en')->selectRaw('l.asset_id, a.code, a.account_type, a.name_bn, a.name_en, SUM(l.credit) - SUM(l.debit) as net')->get()->groupBy(fn ($r) => (string) $r->asset_id);
    }

    /** What tenants paid for rent and bills in this time, by unit; what was taken back is taken off on its day. @return array<string, int> */
    private static function inHand(Business $business, string $from, string $until): array
    {
        return self::ledger($business, $from, $until)->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->whereIn('v.voucher_type', ['rent_take', 'rent_back'])->where('a.code', RentType::DUE)
            ->groupBy('l.asset_id')->selectRaw('l.asset_id, SUM(l.credit) - SUM(l.debit) as s')->get()->mapWithKeys(fn ($r) => [(string) $r->asset_id => (int) $r->s])->all();
    }

    private static function ledger(Business $business, string $from, string $until): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->whereBetween('l.entry_date', [$from, $until]);
    }
}
