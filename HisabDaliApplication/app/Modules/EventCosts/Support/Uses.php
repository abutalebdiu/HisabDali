<?php

namespace App\Modules\EventCosts\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\SalonSupplies\Support\Recipes;
use App\Modules\SalonSupplies\Support\SupplyException;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Facades\DB;

/**
 * M68.04 Own rice, oil or spices out of the stock for an event: one voucher
 * event_use (Dr 5957 with the operation / Cr stock, at the moving average).
 * What came back unused is taken off: the first voucher is reversed and one
 * with what was really used is written in its place, so stock and books are
 * as if it had been written so at once. Everything is read from the voucher;
 * there is no table. Added by hand (batch 40).
 */
final class Uses
{
    /**
     * @param  array{day: string, rows: array<int, array{item_id: ?string, qty: string, unit_id?: ?string}>, note?: ?string, form_key: string}  $data
     *
     * @throws EventCostException|StockException|VoucherException
     */
    public static function take(Business $business, EventBooking $booking, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $booking, $data, $userId) {
            Costs::lock($business);
            $sent = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_uuid', strtolower($data['form_key']))->first();

            if ($sent !== null) {
                return $sent;
            }

            $data['rows'] === [] && throw new EventCostException('no_goods', [], 'rows');
            $rows = [];

            foreach ($data['rows'] as $i => $row) {
                try {
                    [$item, $unitId, $factor, $base] = Recipes::resolve($business, $row, 'rows.'.$i);
                } catch (SupplyException $e) {
                    throw EventCostException::item($e);
                }

                $rows[] = ['item_id' => (string) $item->getKey(), 'unit_id' => $unitId, 'factor' => $factor, 'qty' => Num::parse((string) $row['qty'], Num::QTY), 'base' => $base, 'store' => (string) Stores::ensureDefault($business)->getKey()];
            }

            return self::voucher($business, $booking->operation_id, ['voucher_date' => $data['day'], 'notes' => $data['note'] ?? null, 'client_uuid' => strtolower($data['form_key'])], $rows, $userId);
        });
    }

    /**
     * Some of it came back unused.
     *
     * @param  array<string, string>  $back  voucher line id => how much came back, in the unit of the line
     * @return ?Voucher the entry with what was used; null when all of it came back
     *
     * @throws EventCostException gone, back_more, back_none, not_yours|\App\Modules\Stock\Support\StockException|\App\Modules\Vouchers\Support\VoucherException
     */
    public static function less(Voucher $voucher, array $back, string $userId): ?Voucher
    {
        return DB::transaction(function () use ($voucher, $back, $userId) {
            Costs::lock((string) $voucher->business_id);
            $old = Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'event_use')->lockForUpdate()->with('lines')->findOrFail($voucher->getKey());
            $old->isPosted() || throw new EventCostException('gone', [], 'back');
            Costs::mayUndo($old, $userId) || throw new EventCostException('not_yours', [], 'back');
            [$rows, $any] = [[], false];

            foreach ($old->lines->where('line_kind', VoucherLine::ITEM) as $line) {
                $qty = Num::parse((string) $line->qty, Num::QTY);
                $came = Num::parse((string) ($back[(string) $line->getKey()] ?? '0'), Num::QTY);
                $came <= $qty && $came >= 0 || throw new EventCostException('back_more', ['item' => Item::query()->withoutGlobalScope('business')->whereKey($line->item_id)->value('name')], 'back.'.$line->getKey());
                $any = $any || $came > 0;
                $factor = Num::parse((string) ($line->factor ?? '1'), Num::FACTOR);

                if ($came < $qty) {
                    $rows[] = ['item_id' => (string) $line->item_id, 'unit_id' => (string) $line->unit_id, 'factor' => $factor, 'qty' => $qty - $came, 'base' => $came === 0 ? Num::parse((string) $line->qty_base, Num::QTY) : Num::toBase($qty - $came, $factor), 'store' => (string) $line->stock_location_id];
                }
            }

            $any || throw new EventCostException('back_none', [], 'back');
            Vouchers::reverse($old, (string) __('event_costs.use.back_reason', [], 'bn'), $userId);

            return $rows === [] ? null : self::voucher(Business::query()->findOrFail($old->business_id), (string) $old->operation_id, ['voucher_date' => $old->voucher_date->toDateString(), 'notes' => $old->notes, 'ref_voucher_id' => (string) $old->getKey()], $rows, $userId);
        });
    }

    /** What of the own stock can be used, with its units. @return array{items: array<string, string>, units: array<string, string>, of: array<string, list<string>>} of: item => unit ids */
    public static function goods(Business $business): array
    {
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('track_stock', true)->where('status', Item::ACTIVE)->with(['baseUnit', 'packUnit'])->orderBy('name')->limit(2000)->get();
        [$units, $of] = [[], []];

        foreach ($items as $item) {
            $mine = ItemUnits::options($item, $business);
            $units += array_map(fn (array $u) => (string) $u['label'], $mine);
            $of[(string) $item->getKey()] = array_map(strval(...), array_keys($mine));
        }

        return ['items' => $items->mapWithKeys(fn (Item $i) => [(string) $i->getKey() => $i->name.' ('.$i->unitSymbol().')'])->all(), 'units' => $units, 'of' => $of];
    }

    /** @param array<string, mixed> $header @param list<array{item_id: string, unit_id: string, factor: int, qty: int, base: int, store: string}> $rows */
    private static function voucher(Business $business, string $operationId, array $header, array $rows, string $userId): Voucher
    {
        SystemAccounts::ensure($business, Costs::KINDS[Costs::BAZAR]);
        $costs = OutCosts::preview($business, array_map(fn (array $r) => ['item_id' => $r['item_id'], 'qty_base' => $r['base']], $rows));

        return Vouchers::create($business, 'event_use', $header + ['operation_id' => $operationId], array_map(fn (array $r, int $cost) => [
            'line_kind' => VoucherLine::ITEM, 'item_id' => $r['item_id'], 'stock_location_id' => $r['store'], 'qty' => Num::format($r['qty'], Num::QTY), 'unit_id' => $r['unit_id'], 'factor' => Num::format($r['factor'], Num::FACTOR), 'qty_base' => Num::format($r['base'], Num::QTY),
            'amount_paisa' => $cost, 'rate_paisa' => OutCosts::rate($cost, $r['qty']), 'meta' => ['expense_code' => Costs::KINDS[Costs::BAZAR]],
        ], $rows, $costs), $userId);
    }
}
