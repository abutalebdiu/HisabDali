<?php

namespace App\Modules\DairyCosts\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\LivestockBooks\Support\UnitMoney;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M58.04 What the cows of a farm cost in some days: each cow's own feed,
 * treatment, breeding and other costs, always from the ledger (UnitMoney).
 * What carries no cow's name (wages, electricity) stands apart by heading and
 * is never shared out silently. The price of a cow is not a running cost and
 * stands apart too. Together it is every cost in the books of these days.
 * Reads only. Added by hand (batch 35).
 */
final class CowCosts
{
    public const PARTS = ['feed', 'treatment', 'breeding', 'other'];

    private const NONE = ['feed' => 0, 'treatment' => 0, 'breeding' => 0, 'other' => 0, 'running' => 0, 'bought' => 0];

    /**
     * @return array{rows: Collection<int, object>, cows: array<string, int>, loose: Collection<int, object>, loose_sum: int, bought: int, running: int, litres: float, per_litre: ?int}
     *                                                                                                                                                              rows: {unit, there, money}, the dearest first; loose: {code, name, paisa}
     */
    public static function of(Business $b, string $from, string $to): array
    {
        $money = UnitMoney::of($b, $from, $to);
        $breeding = self::breeding($b, $from, $to);
        $rows = collect();

        foreach (Cows::all($b)->concat(Cows::all($b, true)) as $unit) {
            $id = (string) $unit->getKey();
            $there = $unit->asset->status === Asset::ACTIVE;

            if ($there || (($money['u-'.$id]['cost'] ?? 0) !== 0)) {
                $rows->push((object) ['unit' => $unit, 'there' => $there, 'money' => self::parts($money['u-'.$id] ?? UnitMoney::NONE, $breeding[$id] ?? 0)]);
            }
        }

        $rows = $rows->sortByDesc(fn (object $r) => $r->money['running'])->values();
        $cows = self::NONE;

        foreach ($rows as $row) {
            foreach ($cows as $key => $_) {
                $cows[$key] += $row->money[$key];
            }
        }

        [$loose, $looseBought] = self::loose($b, $from, $to);
        $litres = (float) DB::table('livestock_records')->where('business_id', $b->getKey())->whereNull('cancelled_at')->where('kind', 'milk')->whereBetween('done_on', [$from, $to])->sum('qty');
        $running = $cows['running'] + (int) $loose->sum('paisa');

        return ['rows' => $rows, 'cows' => $cows, 'loose' => $loose, 'loose_sum' => (int) $loose->sum('paisa'), 'bought' => $cows['bought'] + $looseBought, 'running' => $running, 'litres' => $litres, 'per_litre' => $litres > 0 && $running > 0 ? (int) round($running / $litres) : null];
    }

    /** One cow. @return array<string, int> */
    public static function one(Business $b, LivestockUnit $cow, string $from, string $to): array
    {
        $id = (string) $cow->getKey();

        return self::parts(UnitMoney::of($b, $from, $to)['u-'.$id] ?? UnitMoney::NONE, self::breeding($b, $from, $to)[$id] ?? 0);
    }

    /** @param array<string, int> $m of UnitMoney @return array<string, int> */
    private static function parts(array $m, int $breeding): array
    {
        return ['feed' => $m['feed'], 'treatment' => $m['care'] - $breeding, 'breeding' => $breeding, 'other' => $m['other'], 'running' => $m['cost'] - $m['bought'], 'bought' => $m['bought']];
    }

    /** Services stand on the same heading as medicine; the record says which is which. @return array<string, int> unit id => paisa */
    private static function breeding(Business $b, string $from, string $to): array
    {
        return DB::table('livestock_records')->where('business_id', $b->getKey())->whereNull('cancelled_at')->where('kind', 'breeding')->whereNotNull('voucher_id')->whereBetween('done_on', [$from, $to])->groupBy('livestock_unit_id')
            ->selectRaw('livestock_unit_id as id, sum(cost_paisa)::bigint as paisa')->pluck('paisa', 'id')->map(fn ($p) => (int) $p)->all();
    }

    /** Costs that name no animal, by heading; animals bought without a name apart. Open to the pages of a fattening farm and of profit (batch 36). @return array{0: Collection<int, object{code: string, name: string, paisa: int}>, 1: int} */
    public static function loose(Business $b, string $from, string $to): array
    {
        $name = app()->getLocale() === 'en' ? 'coalesce(a.name_en, a.name_bn)' : 'a.name_bn';
        $rows = DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')
            ->leftJoin('livestock_batches as lb', 'lb.operation_id', '=', 'll.operation_id')->leftJoin('livestock_units as u', fn ($j) => $j->on('u.asset_id', '=', 'll.asset_id')->whereNull('ll.operation_id')->where('u.form', LivestockUnit::ANIMAL))
            ->where('ll.business_id', $b->getKey())->where('a.account_type', 'expense')->where('ll.is_closing', false)->whereBetween('ll.entry_date', [$from, $to])->whereNull('lb.id')->whereNull('u.id')
            ->groupBy('a.code', 'a.name_bn', 'a.name_en')->havingRaw('sum(ll.debit) - sum(ll.credit) <> 0')->orderByRaw('3 desc')
            ->selectRaw("a.code, {$name} as name, (sum(ll.debit) - sum(ll.credit))::bigint as paisa")->get()->map(fn (object $r) => (object) ['code' => (string) $r->code, 'name' => (string) $r->name, 'paisa' => (int) $r->paisa]);
        [$bought, $rest] = $rows->partition(fn (object $r) => $r->code === \App\Modules\LivestockBooks\Support\LivestockBooksSettings::BOUGHT);

        return [$rest->values(), (int) $bought->sum('paisa')];
    }
}
