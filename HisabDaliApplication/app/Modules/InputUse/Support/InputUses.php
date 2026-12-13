<?php

namespace App\Modules\InputUse\Support;

use App\Models\Activity;
use App\Models\Business;
use App\Models\Operation;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Support\LotTracker;
use App\Modules\Operations\Support\Operations;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\Vouchers\Support\VoucherSettings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M06.03 Input use from stock: the one way an activity's input_use voucher
 * is made, replaced and reversed (SRS R1 Part 4a FR-M06.03-02, -12, -13).
 * Added by hand (batch 8).
 *
 *     InputUses::save($activity, [
 *         ['item_id' => $urea->id, 'qty' => '20', 'unit_id' => $kg->id, 'stock_location_id' => $home->id],
 *         ['item_id' => $seed->id, 'qty' => '1', 'unit_id' => $bag->id, 'stock_location_id' => $home->id, 'lot_id' => $lot->id],
 *     ], $userId);
 *
 * save() in one transaction (a savepoint inside the caller's):
 *  - refuses inputs on other activity types (inputs_not_allowed), on a
 *    cancelled activity, more than input_use.max_lines lines, a service or
 *    unstocked item (MSG-M06.03-09), own crop outside seedbed / sowing /
 *    transplanting (MSG-M06.03-05), a unit without a factor; online also a
 *    completed or abandoned cycle (MSG-M41.01-05); through sync that is
 *    accepted and flagged closed_operation (FR-M06.03-15);
 *  - the same lines, date and cycle again: nothing changes;
 *  - otherwise reverses the old voucher (stock back at its own cost,
 *    BR-M13.07-10) and, when lines remain, makes a new one: costs each
 *    line with OutCosts (the moving average StockService will take),
 *    Vouchers::create('input_use') moves the stock (consume_out, lot-aware)
 *    and posts input_use.v1; a shortage (sync, or a business that allows
 *    negative stock) flags the voucher "shortage" (FR-M06.03-08);
 *  - stores the voucher on activities.input_voucher_id.
 *
 * onActivity() is called from the crop cycle hook (CropCycleHook) inside
 * the activity's own transaction: cancelling the activity reverses its
 * voucher; a new date replaces it with the same lines (FR-M06.03-12, -13).
 *
 * Errors: InputUseException (rules here), and the engine's VoucherException,
 * PostingException (PERIOD_LOCKED), StockException (INSUFFICIENT_STOCK) and
 * LotException, which reach the caller unchanged.
 */
final class InputUses
{
    /** Is the input section offered on this activity? */
    public static function offered(Activity $activity): bool
    {
        return InputUseSettings::takesInputs((string) $activity->activity_type) && self::ready();
    }

    /** The activities.input_voucher_id column exists (this module's migration ran). */
    public static function ready(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasColumn('activities', 'input_voucher_id');
    }

    /** The posted input_use voucher of an activity, or null. */
    public static function current(Activity $activity): ?Voucher
    {
        $id = $activity->getAttribute('input_voucher_id');

        if (! $id) {
            return null;
        }

        $voucher = Voucher::withoutGlobalScope('business')->where('business_id', $activity->business_id)->whereKey($id)->first();

        return $voucher && $voucher->isPosted() ? $voucher : null;
    }

    /**
     * Save the input lines of an activity: make, replace or reverse its voucher.
     *
     * @param  list<array{item_id?: ?string, qty?: mixed, unit_id?: ?string, stock_location_id?: ?string, lot_id?: ?string, confirm_expired?: bool}>  $inputs
     */
    public static function save(Activity $activity, array $inputs, ?string $userId = null, string $channel = Posting::ONLINE, string $origin = 'web'): ?Voucher
    {
        $userId ??= Auth::id();

        if ($activity->isCancelled()) {
            throw new InputUseException('activity_cancelled');
        }

        $type = (string) $activity->activity_type;
        $inputs = array_values(array_filter($inputs, fn ($row) => filled($row['item_id'] ?? null) || filled($row['qty'] ?? null)));

        if ($inputs !== [] && ! InputUseSettings::takesInputs($type)) {
            throw new InputUseException('inputs_not_allowed', [], 'inputs');
        }

        $max = (int) InputUseSettings::get('max_lines');
        if (count($inputs) > $max) {
            throw new InputUseException('too_many_lines', ['max' => \App\Support\Display::number($max)], 'inputs');
        }

        $business = Business::query()->findOrFail($activity->business_id);
        $operation = Operation::withoutGlobalScope('business')->withTrashed()->findOrFail($activity->operation_id);
        $closed = Operations::isClosed($operation);

        if ($closed && $channel === Posting::ONLINE && $inputs !== []) {
            throw new InputUseException('closed_cycle', ['name' => $operation->title], 'inputs');
        }

        $date = $activity->done_on->toDateString();
        $lines = self::normalise($business, $type, $inputs, $date);
        $current = self::current($activity);

        if ($current !== null && self::signature(self::linesOf($current), $current->voucher_date->toDateString(), (string) $current->operation_id)
            === self::signature($lines, $date, (string) $operation->getKey())) {
            return $current;
        }

        if ($current === null && $lines === []) {
            return null;
        }

        return DB::transaction(function () use ($activity, $business, $operation, $lines, $current, $date, $closed, $userId, $channel, $origin) {
            if ($current !== null) {
                Vouchers::reverse($current, self::reason((string) __('input_uses.reason_replace', [], 'bn')), $userId, $channel);
            }

            if ($lines === []) {
                $activity->forceFill(['input_voucher_id' => null])->save();

                return null;
            }

            $costs = OutCosts::preview($business, array_map(fn ($l) => ['item_id' => $l['item_id'], 'qty_base' => $l['qty_base']], $lines));
            $voucherLines = [];

            foreach ($lines as $i => $l) {
                $voucherLines[] = [
                    'line_kind' => VoucherLine::ITEM,
                    'item_id' => $l['item_id'],
                    'stock_location_id' => $l['stock_location_id'],
                    'qty' => Num::format($l['qty'], Num::QTY),
                    'unit_id' => $l['unit_id'],
                    'factor' => Num::format($l['factor'], Num::FACTOR),
                    'qty_base' => Num::format($l['qty_base'], Num::QTY),
                    'amount_paisa' => $costs[$i],
                    'rate_paisa' => OutCosts::rate($costs[$i], $l['qty']),
                    'operation_id' => $operation->getKey(),
                    'asset_id' => $operation->asset_id,
                    'meta' => array_filter([
                        'lot_id' => $l['lot_id'],
                        'confirm_expired' => $l['confirm_expired'] ?: null,
                        'expense_code' => $l['expense_code'],
                    ], fn ($v) => $v !== null),
                ];
            }

            $voucher = Vouchers::create($business, 'input_use', [
                'voucher_date' => $date,
                'operation_id' => $operation->getKey(),
                'asset_id' => $operation->asset_id,
                'notes' => mb_substr((string) __('input_uses.note', ['type' => __('activities.types.'.$activity->activity_type, [], 'bn'), 'cycle' => $operation->title], 'bn'), 0, 500),
                'meta' => ['activity_id' => $activity->getKey(), 'activity_type' => $activity->activity_type],
                'flags' => $closed ? ['closed_operation'] : [],
            ], $voucherLines, $userId, $origin, $channel);

            $movements = collect($voucher->getRelation('movements') ?? []);
            $flags = (array) $voucher->flags;

            if ($movements->contains(fn ($m) => (bool) $m->shortage)) {
                $flags[] = 'shortage';
            }
            if (class_exists(LotTracker::class) && LotTracker::ready() && $movements->isNotEmpty()
                && LotTracker::allocationsOf($movements->pluck('id')->all())->flatten()->contains(fn ($a) => (bool) $a->repicked)) {
                $flags[] = 'lot_repicked';
            }

            if ($flags !== (array) $voucher->flags) {
                $voucher->forceFill(['flags' => array_values(array_unique($flags))])->save();
            }

            $activity->forceFill(['input_voucher_id' => $voucher->getKey()])->save();

            return $voucher;
        });
    }

    /**
     * The activity's hook (CropCycleHook::onActivity): cancel reverses the
     * voucher; a new date or cycle replaces it with the same lines.
     */
    public static function onActivity(Operation $cycle, Activity $activity, string $event, ?string $oldDoneOn = null): void
    {
        if (! self::ready()) {
            return;
        }

        $current = self::current($activity);

        if ($current === null) {
            return;
        }

        if ($event === 'cancelled') {
            Vouchers::reverse($current, self::reason((string) __('input_uses.reason_cancel', ['reason' => (string) $activity->cancel_reason], 'bn')), $activity->cancelled_by);

            return;
        }

        if ($event === 'updated' && ($current->voucher_date->toDateString() !== $activity->done_on->toDateString()
            || (string) $current->operation_id !== (string) $activity->operation_id)) {
            self::save($activity, self::inputsOf($current));
        }
    }

    /** Input rows of a posted voucher, in the shape save() takes. */
    public static function inputsOf(Voucher $voucher): array
    {
        return VoucherLine::withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->orderBy('line_no')->get()
            ->map(fn (VoucherLine $l) => [
                'item_id' => (string) $l->item_id,
                'qty' => (string) $l->qty,
                'unit_id' => $l->unit_id ? (string) $l->unit_id : null,
                'stock_location_id' => (string) $l->stock_location_id,
                'lot_id' => data_get($l->meta, 'lot_id'),
                'confirm_expired' => (bool) data_get($l->meta, 'confirm_expired'),
            ])->all();
    }

    /**
     * Warnings that do not block the save (BR-M06.03-03, FR-M06.03-10):
     * MSG-M06.03-06 for an item outside the suggested categories, MSG-M06.03-12
     * for the same item from one store and lot twice.
     *
     * @return list<string>
     */
    public static function warnings(Activity $activity, array $inputs): array
    {
        $out = [];
        $seen = [];

        foreach ($inputs as $row) {
            if (blank($row['item_id'] ?? null)) {
                continue;
            }

            $item = Item::withoutGlobalScope('business')->where('business_id', $activity->business_id)->find($row['item_id']);

            if (! $item) {
                continue;
            }

            if (! InputHeadings::suggested($item, (string) $activity->activity_type)) {
                $out[] = (string) __('input_uses.msg.unusual_category', ['item' => $item->name, 'type' => __('activities.types.'.$activity->activity_type)]);
            }

            $key = $item->id.'|'.($row['stock_location_id'] ?? '').'|'.($row['lot_id'] ?? '');
            if (isset($seen[$key])) {
                $out[] = (string) __('input_uses.msg.same_item_twice', ['item' => $item->name]);
            }
            $seen[$key] = true;
        }

        return array_values(array_unique($out));
    }

    /**
     * FR-M06.03-17: items used on a cycle over its non-cancelled activities,
     * with the quantity and, for the caller to show only with
     * core.ledger.ledger.view, the cost; and the cost by heading.
     *
     * @return array{items: list<array{item: Item, qty_base: string, amount: int}>, headings: array<string, int>, total: int}
     */
    public static function forCycle(Operation $cycle): array
    {
        $rows = DB::table('voucher_lines as l')
            ->join('vouchers as v', 'v.id', '=', 'l.voucher_id')
            ->where('v.business_id', $cycle->business_id)
            ->where('v.voucher_type', 'input_use')
            ->where('v.status', Voucher::POSTED)
            ->where('v.operation_id', $cycle->getKey())
            ->groupBy('l.item_id')
            ->selectRaw('l.item_id, SUM(l.qty_base) AS qty, SUM(l.amount_paisa) AS amount')
            ->get();

        $items = Item::withoutGlobalScope('business')->with(['baseUnit', 'packUnit'])->whereIn('id', $rows->pluck('item_id')->all())->get()->keyBy('id');
        $out = [];

        foreach ($rows as $row) {
            if ($item = $items[$row->item_id] ?? null) {
                $out[] = ['item' => $item, 'qty_base' => (string) $row->qty, 'amount' => (int) $row->amount];
            }
        }

        usort($out, fn ($a, $b) => strcmp($a['item']->name, $b['item']->name));

        $headings = DB::table('ledger_lines as ll')
            ->join('ledger_entries as e', 'e.id', '=', 'll.entry_id')
            ->join('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->join('accounts as a', 'a.id', '=', 'll.account_id')
            ->where('v.business_id', $cycle->business_id)
            ->where('v.voucher_type', 'input_use')
            ->where('v.status', Voucher::POSTED)
            ->where('ll.operation_id', $cycle->getKey())
            ->groupBy('a.code', 'a.name_bn', 'a.name_en')
            ->selectRaw('a.code, a.name_bn, a.name_en, SUM(ll.debit) - SUM(ll.credit) AS net')
            ->orderBy('a.code')
            ->get()
            ->filter(fn ($r) => (int) $r->net !== 0)
            ->mapWithKeys(fn ($r) => [$r->code.' '.(app()->getLocale() === 'en' ? $r->name_en : $r->name_bn) => (int) $r->net])
            ->all();

        return ['items' => $out, 'headings' => $headings, 'total' => array_sum(array_column($out, 'amount'))];
    }

    // ------------------------------------------------------------------ steps

    /**
     * Check and resolve the rows: item, store, quantity in base thousandths, lot.
     *
     * @return list<array{item_id: string, stock_location_id: string, qty: int, unit_id: ?string, factor: int, qty_base: int, lot_id: ?string, confirm_expired: bool, expense_code: string}>
     */
    private static function normalise(Business $business, string $type, array $inputs, string $date): array
    {
        $out = [];

        foreach ($inputs as $i => $row) {
            $field = 'inputs.'.$i;
            $item = blank($row['item_id'] ?? null) ? null
                : Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->find($row['item_id']);

            if (! $item) {
                throw new InputUseException('item_required', [], $field.'.item_id');
            }

            if ($item->item_type === 'service' || ! $item->track_stock) {
                throw new InputUseException('not_stocked', ['item' => $item->name], $field.'.item_id');
            }

            if (StockAccounts::kindOf($item) === 'produce' && ! InputUseSettings::takesCrop($type)) {
                throw new InputUseException('crop_as_seed_only', [], $field.'.item_id');
            }

            $store = blank($row['stock_location_id'] ?? null) ? null
                : StockLocation::withoutGlobalScope('business')->where('business_id', $business->getKey())->find($row['stock_location_id']);

            if (! $store) {
                throw new InputUseException('store_required', [], $field.'.stock_location_id');
            }

            try {
                $qty = Num::parse((string) ($row['qty'] ?? ''), Num::QTY);
            } catch (\InvalidArgumentException) {
                $qty = 0;
            }

            if ($qty <= 0) {
                throw new InputUseException('qty_required', [], $field.'.qty');
            }

            $unitId = filled($row['unit_id'] ?? null) ? (string) $row['unit_id'] : ($item->base_unit_id ? (string) $item->base_unit_id : null);
            $factor = $unitId === null ? 1000000 : ItemUnits::factor($item, $business, $unitId, $date);

            if ($factor === null || $factor <= 0) {
                throw new InputUseException('bad_unit', ['item' => $item->name], $field.'.unit_id');
            }

            $qtyBase = Num::toBase($qty, $factor);

            if ($qtyBase <= 0) {
                throw new InputUseException('qty_required', [], $field.'.qty');
            }

            $lotId = filled($row['lot_id'] ?? null) ? (string) $row['lot_id'] : null;

            if ($lotId !== null && (! class_exists(Lot::class)
                || ! Lot::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('item_id', $item->id)->whereKey($lotId)->exists())) {
                throw new InputUseException('lot_not_found', [], $field.'.lot_id');
            }

            $out[] = [
                'item_id' => (string) $item->id,
                'stock_location_id' => (string) $store->id,
                'qty' => $qty,
                'unit_id' => $unitId,
                'factor' => $factor,
                'qty_base' => $qtyBase,
                'lot_id' => $lotId,
                'confirm_expired' => (bool) ($row['confirm_expired'] ?? false),
                'expense_code' => InputHeadings::code($business, $item),
            ];
        }

        return $out;
    }

    /** The saved lines of a voucher in the normalised shape (for the "nothing changed" check). */
    private static function linesOf(Voucher $voucher): array
    {
        return VoucherLine::withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->orderBy('line_no')->get()
            ->map(fn (VoucherLine $l) => [
                'item_id' => (string) $l->item_id,
                'stock_location_id' => (string) $l->stock_location_id,
                'qty_base' => Num::parse((string) $l->qty_base, Num::QTY),
                'unit_id' => $l->unit_id ? (string) $l->unit_id : null,
                'lot_id' => data_get($l->meta, 'lot_id'),
            ])->all();
    }

    private static function signature(array $lines, string $date, string $operationId): string
    {
        $parts = array_map(fn ($l) => implode('|', [$l['item_id'], $l['stock_location_id'], $l['qty_base'], (string) $l['unit_id'], (string) ($l['lot_id'] ?? '')]), $lines);

        return $date.'#'.$operationId.'#'.implode(';', $parts);
    }

    /** A reversal reason inside the engine's length rule. */
    private static function reason(string $text): string
    {
        [$min, $max] = VoucherSettings::range('reason');
        $text = trim($text);

        if (mb_strlen($text) < $min) {
            $text = str_pad($text, $min, '.');
        }

        return mb_substr($text, 0, max($min, $max));
    }
}
