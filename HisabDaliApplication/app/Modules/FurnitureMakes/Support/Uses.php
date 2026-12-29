<?php

namespace App\Modules\FurnitureMakes\Support;

use App\Models\Business;
use App\Modules\FurnitureGoods\Support\FurnitureException;
use App\Modules\FurnitureMakes\Models\FurnitureMake;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Facades\DB;

/**
 * M71.01, M71.02 Wood, board, hardware and polish that went into one
 * customer's order: the door for FurnitureOrders. Makes does the writing;
 * costs are read from the ledger. Added by hand (batch 42).
 */
final class Uses
{
    /**
     * Goods used on an order (voucher furniture_use, FM): out of the store at
     * the moving average, into 5010 with the operation of the order.
     *
     * @param  array<int|string, array{item_id: string, qty?: ?string, unit_id?: ?string, m?: array<string, string>}>  $rows  qty as typed (own unit of the item when no unit is named); for wood m: length, girth or width and thick, pieces in place of qty
     * @param  array{form_key: string, day: string, note?: ?string, store_id?: ?string}  $form
     *
     * @throws FurnitureException no_order, no_rows, item, same_item, unit, qty, whole, measure, short, store, day_ahead; and those of Stock and Vouchers
     */
    public static function write(Business $b, string $operationId, array $rows, array $form, string $userId): FurnitureMake
    {
        return Makes::write($b, FurnitureMake::USE, ['operation_id' => $operationId, 'out' => $rows] + $form, $userId);
    }

    /** Goods can be written on this order now: it is ordered and not delivered, a quote is not. */
    public static function open(string $operationId): bool
    {
        return DB::table('furniture_orders')->where('operation_id', $operationId)->whereIn('state', Makes::OPEN_ORDER)->exists();
    }

    /**
     * What the goods used on these orders cost, from the ledger (papers taken
     * back count nothing).
     *
     * @param  list<string>  $operationIds
     * @return array<string, int> paisa by operation id, 0 when nothing was used
     */
    public static function of(Business $b, array $operationIds): array
    {
        $out = array_fill_keys(array_map(strval(...), $operationIds), 0);

        if ($out === []) {
            return [];
        }

        $rows = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.business_id', $b->getKey())->where('l.is_closing', false)->where('v.voucher_type', 'furniture_use')->where('a.code', '5010')->whereIn('l.operation_id', array_keys($out))
            ->groupBy('l.operation_id')->selectRaw('l.operation_id, coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as paisa')->pluck('paisa', 'operation_id');

        foreach ($rows as $id => $paisa) {
            $out[(string) $id] = (int) $paisa;
        }

        return $out;
    }

    /**
     * What went into an order, entry by entry, latest first.
     *
     * @return list<array{make: FurnitureMake, lines: list<array{name: string, unit: string, qty: int, paisa: int}>, paisa: int}> qty in thousandths of the item's own unit; without the entries that were taken back
     */
    public static function rows(string $operationId): array
    {
        $makes = FurnitureMake::query()->withoutGlobalScope('business')->where('operation_id', $operationId)->where('kind', FurnitureMake::USE)->where('state', FurnitureMake::DONE)->with('voucher')->orderByDesc('day')->orderByDesc('created_at')->orderByDesc('id')->get();
        $lines = MakeFigures::lines($makes->modelKeys());

        return $makes->map(function (FurnitureMake $m) use ($lines) {
            $mine = $lines->where('make_id', (string) $m->getKey())->map(fn ($l) => ['name' => (string) $l->name, 'unit' => MakeFigures::unit($l), 'qty' => Num::parse((string) $l->qty, Num::QTY), 'paisa' => (int) $l->paisa])->values()->all();

            return ['make' => $m, 'lines' => $mine, 'paisa' => array_sum(array_column($mine, 'paisa'))];
        })->all();
    }
}
