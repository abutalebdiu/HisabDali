<?php

namespace App\Modules\BrickCosts\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\BrickException;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\SalonSupplies\Support\Recipes;
use App\Modules\SalonSupplies\Support\SupplyException;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Facades\DB;

/**
 * M72.02 Coal, wood or diesel that was bought as goods and is burnt now: one
 * voucher brick_use (Dr 5951 with the operation of the season / Cr stock, at
 * the moving average). Everything is read from the voucher; there is no
 * table, so nothing has to follow when it is taken back on another page.
 * Not enough in the store: the common rule of the stock. Added by hand (batch 42).
 */
final class CoalUses
{
    public const HEADING = '5951';

    /**
     * @param  array{day: string, rows: array<int, array{item_id: ?string, qty: string, unit_id?: ?string}>, lot?: ?string, words?: ?string, form_key: string}  $data
     *
     * @throws BrickException cancelled, no_goods, lot|\App\Modules\Stock\Support\StockException|\App\Modules\Vouchers\Support\VoucherException
     */
    public static function take(Business $business, BrickSeason $season, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $season, $data, $userId) {
            Costs::lock($business);

            if (($sent = Costs::sent($business, $data['form_key'])) !== null) {
                return $sent;
            }

            $season->state === BrickSeason::CANCELLED && throw Costs::no('cancelled', 'season');
            $data['rows'] === [] && throw Costs::no('no_goods', 'rows');
            $store = (string) Stores::ensureDefault($business)->getKey();
            $rows = [];

            foreach ($data['rows'] as $i => $row) {
                try {
                    [$item, $unitId, $factor, $base] = Recipes::resolve($business, $row, 'goods.'.$i);
                } catch (SupplyException $e) {
                    throw new BrickException($e->reason, $e->values, $e->field, 'brick_costs');
                }

                $rows[] = ['item_id' => (string) $item->getKey(), 'unit_id' => $unitId, 'factor' => $factor, 'qty' => Num::parse((string) $row['qty'], Num::QTY), 'base' => $base];
            }

            SystemAccounts::ensure($business, self::HEADING);
            $costs = OutCosts::preview($business, array_map(fn (array $r) => ['item_id' => $r['item_id'], 'qty_base' => $r['base']], $rows));
            $meta = ['brick_cost' => array_filter(['kind' => 'coal', 'lot' => Costs::lot($season, $data['lot'] ?? null)])];

            return Vouchers::create($business, 'brick_use', ['voucher_date' => $data['day'], 'operation_id' => (string) $season->operation_id, 'notes' => ($data['words'] ?? null) ?: null, 'client_uuid' => strtolower($data['form_key']), 'meta' => $meta], array_map(fn (array $r, int $cost) => [
                'line_kind' => VoucherLine::ITEM, 'item_id' => $r['item_id'], 'stock_location_id' => $store, 'qty' => Num::format($r['qty'], Num::QTY), 'unit_id' => $r['unit_id'], 'factor' => Num::format($r['factor'], Num::FACTOR), 'qty_base' => Num::format($r['base'], Num::QTY),
                'amount_paisa' => $cost, 'rate_paisa' => OutCosts::rate($cost, $r['qty']), 'meta' => ['expense_code' => self::HEADING],
            ], $rows, $costs), $userId);
        });
    }
}
