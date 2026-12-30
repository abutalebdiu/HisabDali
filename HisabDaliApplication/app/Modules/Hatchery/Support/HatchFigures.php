<?php

namespace App\Modules\Hatchery\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Models\Voucher;
use App\Modules\Hatchery\Models\HatchMove;
use App\Modules\Hatchery\Models\HatchRun;
use App\Modules\Hatchery\Models\HatchSale;
use App\Modules\Hatchery\Models\HatchSaleLine;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyBalances;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M85.05 What came of the rounds: spawn in grams, fry in pieces, money out of
 * the books by the operation of the round. No profit by round: that is
 * M85.06. Reads only. Added by hand (batch 47).
 */
final class HatchFigures
{
    /** What a month has. */
    public const COLUMNS = ['rounds', 'spawn_made', 'spawn_nursed', 'spawn_sold', 'spawn_dead', 'fry_made', 'fry_sold', 'fry_free', 'fry_pond', 'fry_dead', 'fry_given'];

    /** Spawn and fry of many rounds. @param list<string> $runIds @return array<string, array{spawn: int, fry: int, spawn_left: int, fry_left: int}> */
    public static function made(array $runIds): array
    {
        $out = [];

        foreach ($runIds === [] ? [] : DB::table('hatch_moves as m')->join('hatch_lots as l', 'l.id', '=', 'm.hatch_lot_id')->whereIn('l.hatch_run_id', $runIds)->whereNull('m.undone_at')->groupBy('l.hatch_run_id', 'l.stage')
            ->selectRaw("l.hatch_run_id, l.stage, coalesce(sum(m.qty) filter (where m.kind = 'made'), 0)::bigint as made, sum(m.qty)::bigint as here")->get() as $r) {
            $out[$r->hatch_run_id] ??= ['spawn' => 0, 'fry' => 0, 'spawn_left' => 0, 'fry_left' => 0];
            $out[$r->hatch_run_id][$r->stage] = (int) $r->made;
            $out[$r->hatch_run_id][$r->stage.'_left'] = (int) $r->here;
        }

        return $out;
    }

    /** What rounds cost and brought in, from the ledger. @param array<string, string> $operations round id => operation id @return array<string, array{cost: int, income: int}> */
    public static function money(array $operations): array
    {
        $rows = $operations === [] ? collect() : DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')->whereIn('ll.operation_id', array_values($operations))->whereIn('a.account_type', ['income', 'expense'])->where('ll.is_closing', false)
            ->groupBy('ll.operation_id', 'a.account_type')->selectRaw('ll.operation_id, a.account_type, (sum(ll.debit) - sum(ll.credit))::bigint as net')->get();

        return array_map(fn (string $op) => ['cost' => (int) ($rows->first(fn ($r) => (string) $r->operation_id === $op && $r->account_type === 'expense')?->net ?? 0), 'income' => -(int) ($rows->first(fn ($r) => (string) $r->operation_id === $op && $r->account_type === 'income')?->net ?? 0)], $operations);
    }

    /** Rows of sales of a round that stand. @return Collection<int, HatchSaleLine> */
    public static function salesOf(HatchRun $run): Collection
    {
        return HatchSaleLine::query()->withoutGlobalScope('business')->whereIn('hatch_lot_id', DB::table('hatch_lots')->where('hatch_run_id', $run->getKey())->select('id'))->whereHas('sale', fn ($q) => $q->withoutGlobalScope('business')->whereNull('undone_at'))
            ->with(['sale.party', 'lot'])->get()->sortBy(fn (HatchSaleLine $l) => $l->sale->day->toDateString().$l->line_no)->values();
    }

    /** Fry of a round that went into own ponds. @return Collection<int, HatchMove> */
    public static function cyclesOf(HatchRun $run): Collection
    {
        return HatchMove::query()->withoutGlobalScope('business')->standing()->where('kind', 'own_pond')->whereIn('hatch_lot_id', DB::table('hatch_lots')->where('hatch_run_id', $run->getKey())->select('id'))->with(['batch.unit.asset', 'batch.operation'])->orderBy('day')->get();
    }

    /**
     * Month by month, the newest first; months without anything are left out.
     *
     * @return array<string, array<string, int>> "2026-12" => COLUMNS, cost (of the rounds), brood_cost, income, brood_income
     */
    public static function months(Business $business, string $from, string $to): array
    {
        $id = (string) $business->getKey();
        $none = array_fill_keys([...self::COLUMNS, 'cost', 'brood_cost', 'income', 'brood_income'], 0);
        $out = [];
        $add = function (Collection $rows) use (&$out, $none) {
            foreach ($rows as $r) {
                $out[$r->month] ??= $none;
                $out[$r->month][$r->what] = ($out[$r->month][$r->what] ?? 0) + (int) $r->n;
            }
        };
        $month = fn (string $col) => "to_char({$col}, 'YYYY-MM') as month";

        $add(DB::table('hatch_runs')->where('business_id', $id)->where('state', '<>', HatchRun::CANCELLED)->whereBetween('day', [$from, $to])->groupByRaw('1')->selectRaw($month('day').", 'rounds' as what, count(*) as n")->get());
        $add(DB::table('hatch_moves as m')->join('hatch_lots as l', 'l.id', '=', 'm.hatch_lot_id')->where('m.business_id', $id)->whereNull('m.undone_at')->where('m.kind', '<>', 'count')->whereBetween('m.day', [$from, $to])->groupByRaw('1, 2')
            ->selectRaw($month('m.day').", l.stage || '_' || case m.kind when 'own_pond' then 'pond' else m.kind end as what, abs(sum(m.qty))::bigint as n")->get());
        $add(DB::table('hatch_sale_lines as s')->join('hatch_sales as h', 'h.id', '=', 's.hatch_sale_id')->join('hatch_lots as l', 'l.id', '=', 's.hatch_lot_id')->where('h.business_id', $id)->whereNull('h.undone_at')->where('l.stage', 'fry')->whereBetween('h.day', [$from, $to])->groupByRaw('1')
            ->selectRaw($month('h.day').", 'fry_free' as what, sum(s.free_qty)::bigint as n")->get());
        // Vouchers that stand, by the day they are of: what was taken back is not there, in whatever month it was taken back.
        $books = fn (): Builder => DB::table('vouchers as v')->join('ledger_lines as ll', 'll.entry_id', '=', 'v.journal_entry_id')->join('accounts as a', 'a.id', '=', 'll.account_id')->where('v.business_id', $id)->where('v.status', Voucher::POSTED)->whereBetween('v.voucher_date', [$from, $to])->whereIn('a.account_type', ['income', 'expense']);
        $sum = fn (string $cost, string $income) => $month('v.voucher_date').", case a.account_type when 'expense' then '{$cost}' else '{$income}' end as what, abs(sum(ll.debit) - sum(ll.credit))::bigint as n";
        $add($books()->join('operations as o', 'o.id', '=', 'll.operation_id')->where('o.operation_type', Operation::HATCH_RUN)->groupByRaw('1, a.account_type')->selectRaw($sum('cost', 'income'))->get());
        $add($books()->where(fn ($q) => $q->whereIn('v.id', DB::table('hatch_costs')->where('business_id', $id)->whereNotNull('hatch_brood_id')->whereNotNull('voucher_id')->select('voucher_id'))->orWhereIn('v.id', DB::table('hatch_brood_moves')->where('business_id', $id)->whereNotNull('voucher_id')->select('voucher_id')))
            ->groupByRaw('1, a.account_type')->selectRaw($sum('brood_cost', 'brood_income'))->get());
        krsort($out);

        return $out;
    }

    /** @param array<string, array<string, int>> $months @return array<string, int> */
    public static function all(array $months): array
    {
        $sum = [];

        foreach ($months as $row) {
            foreach ($row as $k => $n) {
                $sum[$k] = ($sum[$k] ?? 0) + $n;
            }
        }

        return $sum;
    }

    /** Buyers of spawn and fry who owe the most now, out of the books. @return list<array{id: string, name: string, paisa: int}> */
    public static function debtors(Business $business): array
    {
        $names = Party::query()->withoutGlobalScope('business')->whereIn('id', HatchSale::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->standing()->whereNotNull('party_id')->select('party_id'))->pluck('name', 'id');
        $owed = array_filter(PartyBalances::receivables((string) $business->getKey(), $names->keys()->map(fn ($id) => (string) $id)->all()), fn (int $p) => $p > 0);
        arsort($owed);

        return array_map(fn (string $id, int $paisa) => ['id' => $id, 'name' => (string) $names[$id], 'paisa' => $paisa], array_keys($owed), $owed);
    }
}
