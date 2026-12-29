<?php

namespace App\Modules\FurnitureMakes\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\FurnitureGoods\Models\FurnitureGood;
use App\Modules\FurnitureGoods\Support\FurnitureBook;
use App\Modules\FurnitureGoods\Support\FurnitureException;
use App\Modules\FurnitureGoods\Support\FurnitureSettings;
use App\Modules\FurnitureGoods\Support\WoodMeasure;
use App\Modules\FurnitureMakes\Models\FurnitureMake;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\StockSettings;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\Shared;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageException;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M71.02, M71.04 The only writer of furniture_makes.
 *
 *  - Sawing (furniture_run, FU): logs out, planks in, what is left over in at
 *    the worth that was typed. The planks are worth exactly what is left of
 *    the worth of the logs, shared by cubic feet to the last paisa.
 *  - For the showroom (furniture_run, FU): wood, board and hardware out, some
 *    pieces of one kind of furniture in, worth what went in.
 *  - For an order (furniture_use, FM): goods out, a cost of that order.
 *  - Not enough in the store: refused, unless the business lets its stock go
 *    below zero (the common rule of the stock).
 *  - Locks: the business (as every voucher does), the entry, then the stock in
 *    the order of StockService.
 *
 * Added by hand (batch 42) after FactoryRuns.
 */
final class Makes
{
    /** States of an order (FurnitureOrders) on which goods can be used. */
    public const OPEN_ORDER = ['ordered', 'making', 'ready'];

    /**
     * One entry. $data: form_key (uuid), day, note, store_id (null: the main
     * store), out (rows of goods), and
     *   saw: in (rows of planks), left (rows item_id, qty, taka), more_ok
     *   show: item_id, qty (pieces, as typed)
     *   use: operation_id
     * A row: item_id, qty as typed in the item's own unit (or in unit_id), or
     * for wood in cubic feet m: length, girth or width and thick, pieces. The
     * same form_key once more gives the entry that is there.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FurnitureException day_ahead, store, no_order, order_closed, no_rows, no_planks, not_wood, not_made, item, same_item, same_both, unit, qty, whole, measure, pieces, too_small, more_out, left_taka, left_more, short; and those of Stock and Vouchers
     */
    public static function write(Business $given, string $kind, array $data, ?string $userId): FurnitureMake
    {
        return DB::transaction(function () use ($given, $kind, $data, $userId) {
            $b = Business::query()->whereKey($given->getKey())->lockForUpdate()->firstOrFail();
            $key = strtolower((string) $data['form_key']);
            $again = FurnitureMake::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $key)->first();

            if ($again !== null) {
                return $again;
            }

            (string) $data['day'] > FurnitureSettings::today() && throw self::no('day_ahead', [], 'day');
            $store = self::store($b, $data['store_id'] ?? null);
            $order = $kind === FurnitureMake::USE ? self::order($b, $data['operation_id'] ?? null) : null;
            $out = self::rows($b, (array) ($data['out'] ?? []), 'out');
            $out === [] && throw self::no($kind === FurnitureMake::SAW ? 'no_logs' : 'no_rows', [], 'out');
            [$in, $left, $item] = [[], [], null];

            if ($kind === FurnitureMake::SAW) {
                self::kinds($b, $out, FurnitureGood::TIMBER, 'out');
                $in = self::rows($b, (array) ($data['in'] ?? []), 'in');
                $in === [] && throw self::no('no_planks', [], 'in');
                self::kinds($b, $in, [FurnitureGood::WOOD], 'in');
                $left = self::left($b, (array) ($data['left'] ?? []));
                self::apart($out, $in, 'in');
                self::apart($out + $in, $left, 'left');
                [$wood, $planks] = [array_sum(array_column($out, 'base')), array_sum(array_column($in, 'base'))];
                $planks > $wood && empty($data['more_ok']) && throw self::no('more_out', ['out' => Display::quantity(Num::format($wood, Num::QTY)), 'in' => Display::quantity(Num::format($planks, Num::QTY))], 'more_ok');
            } elseif ($kind === FurnitureMake::SHOW) {
                $item = self::made($b, $data['item_id'] ?? null);
                $in = self::rows($b, [['item_id' => (string) $item->getKey(), 'qty' => $data['qty'] ?? null]], 'in');
                $in === [] && throw self::no('qty', ['name' => $item->name], 'qty');
                self::apart($in, $out, 'out');
            }

            self::enough($b, $out, [...array_values($in), ...array_values($left)], $store);

            $make = new FurnitureMake;
            $make->forceFill([
                'business_id' => $b->getKey(), 'kind' => $kind, 'day' => $data['day'], 'operation_id' => $order?->getKey(), 'item_id' => $item?->getKey(),
                'words' => blank($data['note'] ?? null) ? null : mb_substr(trim((string) $data['note']), 0, 200), 'form_key' => $key, 'state' => FurnitureMake::DONE, 'created_by' => $userId,
            ])->save();
            $make->forceFill(['voucher_id' => self::voucher($b, $make, array_values($out), array_values($in), array_values($left), $store, $userId)->getKey()])->save();
            Audit::record('commerce.furniture.make.created', $make->load('voucher'), summary: (string) __('furniture_makes.audit.created.'.$kind, ['number' => $make->voucher->number, 'item' => $item?->name, 'order' => $order?->code], 'bn'), business: $b);

            return $make;
        });
    }

    /** Written wrongly: what went in comes back into the store and what was made goes out again. @throws FurnitureException undone; and those of Stock, Vouchers and WorkWages (reckoned already) */
    public static function undo(FurnitureMake $given, string $reason, ?string $userId): FurnitureMake
    {
        return DB::transaction(function () use ($given, $reason, $userId) {
            $make = self::lock($given);
            $make->isDone() || throw self::no('undone', [], 'reason');
            // First the mark: then MakeKeeper has nothing left to do.
            self::cross($make, $reason, $userId);
            $make->voucher?->isPosted() && Vouchers::reverse($make->voucher, $reason, $userId);

            return $make;
        });
    }

    /**
     * Who made the pieces for the showroom, by their shares or for an agreed
     * sum; the wages are theirs in WorkWages (source furniture_run).
     *
     * @param  list<array{id: string, step: ?string, share: int, paisa: ?int}>  $rows  Shared::rows(); none = nobody is written
     *
     * @throws FurnitureException undone, not_made|WageException reckoned, hr_off, person
     */
    public static function who(FurnitureMake $given, array $rows, string $userId): void
    {
        DB::transaction(function () use ($given, $rows, $userId) {
            $make = self::lock($given);
            $make->isDone() || throw self::no('undone', [], 'people');
            $make->kind === FurnitureMake::SHOW || throw self::no('not_made', [], 'people');
            $made = MakeFigures::of([$make])[(string) $make->getKey()]['in'][0];
            Shared::write(Business::query()->findOrFail($make->business_id), Trades::FURNITURE, ['type' => 'furniture_run', 'id' => (string) $make->getKey(), 'day' => $make->day->toDateString(), 'item_id' => (string) $make->item_id, 'qty' => (string) $made->qty], $rows, $userId);
            Audit::record('commerce.furniture.make.workers', $make, summary: (string) __('furniture_makes.audit.workers', ['number' => $make->voucher?->number, 'n' => Display::digits((string) count($rows))], 'bn'), business: (string) $make->business_id);
        });
    }

    /** The voucher was reversed on the general page: its entry follows. */
    public static function voucherGone(Voucher $voucher): void
    {
        $make = self::ofVoucher($voucher);
        $make !== null && $make->isDone() && self::cross(self::lock($make), (string) $voucher->reversal_reason, $voucher->reversed_by === null ? null : (string) $voucher->reversed_by);
    }

    public static function ofVoucher(Voucher $voucher): ?FurnitureMake
    {
        return FurnitureMake::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
    }

    /** The business, then the entry. */
    public static function lock(FurnitureMake $make): FurnitureMake
    {
        Business::query()->whereKey($make->business_id)->lockForUpdate()->first();

        return FurnitureMake::query()->withoutGlobalScope('business')->with(['voucher', 'item', 'operation'])->whereKey($make->getKey())->lockForUpdate()->firstOrFail();
    }

    /** Orders for furniture that are open: operation id => code and what is made. @return array<string, string> */
    public static function orders(Business $b): array
    {
        if (! Schema::hasTable('furniture_orders')) {
            return [];
        }

        $rows = DB::table('operations as o')->join('furniture_orders as f', 'f.operation_id', '=', 'o.id')->where('o.business_id', $b->getKey())->where('o.operation_type', Operation::FURNITURE_ORDER)->whereIn('f.state', self::OPEN_ORDER)->orderByDesc('o.created_at')->limit(300)->pluck('o.code', 'o.id');
        $what = DB::table('furniture_order_pieces')->whereIn('order_id', DB::table('furniture_orders')->whereIn('operation_id', $rows->keys())->select('id'))->join('furniture_orders as f', 'f.id', '=', 'furniture_order_pieces.order_id')->orderBy('furniture_order_pieces.position')->get(['f.operation_id', 'furniture_order_pieces.what'])->groupBy('operation_id');

        return $rows->mapWithKeys(fn ($code, $id) => [(string) $id => Str::limit(implode(': ', array_filter([Display::digits((string) $code), ($what[$id] ?? collect())->pluck('what')->implode(', ')])), 80)])->all();
    }

    /** Whole numbers that add up to $total, by weight, to the last paisa (largest remainder; the first of equals). @param list<int> $weights @return list<int> */
    public static function share(int $total, array $weights): array
    {
        while ($total > 0 && max($weights) > intdiv(PHP_INT_MAX, $total)) {
            $weights = array_map(fn (int $w) => max(1, intdiv($w, 1000)), $weights);
        }

        $sum = array_sum($weights);
        $out = array_map(fn (int $w) => intdiv($total * $w, $sum), $weights);
        $rest = array_map(fn (int $w) => ($total * $w) % $sum, $weights);
        arsort($rest);

        foreach (array_slice(array_keys($rest), 0, $total - array_sum($out)) as $i) {
            $out[$i]++;
        }

        return $out;
    }

    /** @param array<string, mixed> $values */
    public static function no(string $reason, array $values = [], string $field = 'form'): FurnitureException
    {
        return new FurnitureException($reason, $values, $field, 'furniture_makes');
    }

    // ------------------------------------------------------------------ steps

    /**
     * Typed rows as lines; rows with nothing in them are left out.
     *
     * @param  array<int|string, mixed>  $rows
     * @return array<string, array{item: Item, unit_id: string, factor: int, qty: string, base: int, at: int|string}> by item id
     */
    private static function rows(Business $b, array $rows, string $field): array
    {
        $rows = array_filter($rows, fn ($r) => is_array($r) && filled($r['item_id'] ?? null));
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->whereIn('id', array_filter(array_column($rows, 'item_id'), fn ($v) => is_string($v) && Str::isUuid($v)))->with(['baseUnit', 'packUnit', 'stockCost'])->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $logs = FurnitureGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('item_id', $items->keys())->pluck('kind', 'item_id');
        $out = [];

        foreach ($rows as $i => $r) {
            $at = $field.'.'.$i;
            $item = $items[strtolower((string) $r['item_id'])] ?? null;
            $item === null || $item->item_type === 'service' || ! $item->track_stock ? throw self::no('item', [], $at.'.item_id') : null;
            $id = (string) $item->getKey();
            isset($out[$id]) && throw self::no('same_item', ['name' => $item->name], $at.'.item_id');

            if (blank($r['qty'] ?? null) && WoodMeasure::filled($r['m'] ?? null)) {
                in_array($logs[$id] ?? null, FurnitureGood::TIMBER, true) || throw self::no('not_measured', ['name' => $item->name], $at.'.qty');
                $milli = WoodMeasure::row((array) $r['m'], $logs[$id] === FurnitureGood::LOG, $at.'.m')['cft'];
                [$unitId, $factor] = [(string) $item->base_unit_id, 1000000];
            } else {
                $milli = blank($r['qty'] ?? null) ? 0 : Num::parse((string) $r['qty'], Num::QTY);
                $unitId = blank($r['unit_id'] ?? null) ? (string) $item->base_unit_id : strtolower((string) $r['unit_id']);
                $factor = $unitId === (string) $item->base_unit_id ? 1000000 : (ItemUnits::options($item, $b)[$unitId]['factor'] ?? 0);
                $factor > 0 || throw self::no('unit', ['name' => $item->name], $at.'.unit_id');
            }

            $base = Num::toBase($milli, $factor);
            $milli > 0 && $base > 0 || throw self::no('qty', ['name' => $item->name], $at.'.qty');
            $item->baseUnit?->key === 'piece' && $base % 1000 !== 0 && throw self::no('whole', ['name' => $item->name], $at.'.qty');
            $out[$id] = ['item' => $item, 'unit_id' => $unitId, 'factor' => $factor, 'qty' => Num::format($milli, Num::QTY), 'base' => $base, 'at' => $i];
        }

        return $out;
    }

    /** Offcuts and sawdust that are kept, each with its worth. @param array<int|string, mixed> $rows @return array<string, array<string, mixed>> */
    private static function left(Business $b, array $rows): array
    {
        $out = self::rows($b, $rows, 'left');

        foreach ($out as $id => $l) {
            $paisa = blank($rows[$l['at']]['taka'] ?? null) ? 0 : Num::parse((string) $rows[$l['at']]['taka'], 2);
            $paisa > 0 || throw self::no('left_taka', ['name' => $l['item']->name], 'left.'.$l['at'].'.taka');
            $out[$id]['paisa'] = $paisa;
        }

        return $out;
    }

    /** @param array<string, array<string, mixed>> $lines @param list<string> $kinds */
    private static function kinds(Business $b, array $lines, array $kinds, string $field): void
    {
        $ok = FurnitureGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('item_id', array_keys($lines))->whereIn('kind', $kinds)->pluck('item_id')->map(strval(...))->all();

        foreach ($lines as $id => $l) {
            in_array((string) $id, $ok, true) || throw self::no('not_wood', ['name' => $l['item']->name], $field.'.'.$l['at'].'.item_id');
        }
    }

    /** The same good cannot go in and come out. @param array<string, array<string, mixed>> $first @param array<string, array<string, mixed>> $second */
    private static function apart(array $first, array $second, string $field): void
    {
        foreach ($second as $id => $l) {
            isset($first[$id]) && throw self::no('same_both', ['name' => $l['item']->name], $field.'.'.$l['at'].'.item_id');
        }
    }

    private static function made(Business $b, mixed $itemId): Item
    {
        $good = FurnitureBook::find($b, $itemId);

        return $good !== null && $good->kind === FurnitureGood::MADE && $good->item->status === Item::ACTIVE ? $good->item : throw self::no('not_made', [], 'item_id');
    }

    private static function order(Business $b, mixed $id): Operation
    {
        $op = is_string($id) && Str::isUuid($id) ? Operation::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('operation_type', Operation::FURNITURE_ORDER)->find($id) : null;
        $op === null && throw self::no('no_order', [], 'operation_id');
        in_array($op->status, ['planned', 'active'], true) && DB::table('furniture_orders')->where('operation_id', $op->getKey())->whereIn('state', self::OPEN_ORDER)->exists() || throw self::no('order_closed', ['code' => $op->code], 'operation_id');

        return $op;
    }

    private static function store(Business $b, mixed $id): StockLocation
    {
        if (blank($id)) {
            return Stores::ensureDefault($b);
        }

        return (Str::isUuid((string) $id) ? StockLocation::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->active()->find($id) : null) ?? throw self::no('store', [], 'store_id');
    }

    /** @param array<string, array<string, mixed>> $lines @param list<array<string, mixed>> $in */
    private static function enough(Business $b, array $lines, array $in, StockLocation $store): void
    {
        StockAccounts::ensureBooks($b);
        $held = StockService::lockBalances($b, array_map(fn (array $l) => [(string) $l['item']->getKey(), (string) $store->getKey()], [...array_values($lines), ...$in]));

        if (StockSettings::allowsNegative($b)) {
            return;
        }

        // All that is missing at once, not only the first one the stock stumbles on.
        $short = [];

        foreach ($lines as $id => $l) {
            $have = $held[$id.'|'.$store->getKey()] ?? 0;
            $l['base'] > $have && $short[$l['at']] = (string) __('furniture_makes.short_line', ['item' => $l['item']->name, 'need' => StockQty::text($l['item'], Num::format($l['base'], Num::QTY), $b), 'have' => StockQty::text($l['item'], Num::format(max(0, $have), Num::QTY), $b)]);
        }

        $short === [] || throw self::no('short', ['list' => implode('; ', $short)], 'out.'.array_key_first($short).'.qty');
    }

    /** @param list<array<string, mixed>> $out @param list<array<string, mixed>> $in @param list<array<string, mixed>> $left */
    private static function voucher(Business $b, FurnitureMake $make, array $out, array $in, array $left, StockLocation $store, ?string $userId): Voucher
    {
        $costs = OutCosts::preview($b, array_map(fn (array $l) => ['item_id' => (string) $l['item']->getKey(), 'qty_base' => $l['base']], $out));
        $line = fn (array $l, int $paisa, array $meta) => [
            'line_kind' => VoucherLine::ITEM, 'item_id' => (string) $l['item']->getKey(), 'stock_location_id' => (string) $store->getKey(), 'description' => mb_substr((string) $l['item']->name, 0, 200), 'qty' => $l['qty'], 'unit_id' => $l['unit_id'], 'factor' => Num::format($l['factor'], Num::FACTOR),
            'qty_base' => Num::format($l['base'], Num::QTY), 'amount_paisa' => $paisa, 'rate_paisa' => OutCosts::rate($paisa, Num::parse($l['qty'], Num::QTY)), 'meta' => $meta,
        ];
        $head = ['voucher_date' => $make->day->toDateString(), 'operation_id' => $make->operation_id, 'notes' => $make->words, 'meta' => ['furniture_make_id' => (string) $make->getKey(), 'kind' => $make->kind]];

        if ($make->kind === FurnitureMake::USE) {
            return Vouchers::create($b, 'furniture_use', $head, array_map(fn (array $l, int $cost) => $line($l, $cost, ['expense_code' => '5010']), $out, $costs), $userId);
        }

        // What came out carries all that went in but the worth of what is left over.
        $rest = array_sum($costs) - array_sum(array_column($left, 'paisa'));
        $rest < 0 && throw self::no('left_more', [], 'left');
        $worth = self::share($rest, array_column($in, 'base'));

        return Vouchers::create($b, 'furniture_run', $head, [
            ...array_map(fn (array $l, int $cost) => $line($l, $cost, ['side' => FurnitureRunType::OUT]), $out, $costs),
            ...array_map(fn (array $l, int $paisa) => $line($l, $paisa, ['side' => FurnitureRunType::IN]), $in, $worth),
            ...array_map(fn (array $l) => $line($l, $l['paisa'], ['side' => FurnitureRunType::IN, 'left' => true]), $left),
        ], $userId);
    }

    /** $make as lock() gives it. Who worked on it no longer has it on his list; refused when that is reckoned already. */
    private static function cross(FurnitureMake $make, string $reason, ?string $userId): void
    {
        try {
            Entries::drop(Business::query()->findOrFail($make->business_id), 'furniture_run', (string) $make->getKey());
        } catch (WageException $e) {
            // Also on the general page of vouchers, which knows only its own refusals.
            throw new VoucherException('wages_reckoned', $e->userMessage());
        }

        $make->forceFill(['state' => FurnitureMake::UNDONE, 'undo_reason' => mb_substr($reason, 0, 300), 'undone_at' => now(), 'undone_by' => $userId])->save();
        Audit::record('commerce.furniture.make.undone', $make, summary: (string) __('furniture_makes.audit.undone', ['number' => $make->voucher?->number, 'reason' => $reason], 'bn'), business: (string) $make->business_id);
    }

    /** The owner deletes the account: words go, the figures stay in the books. */
    public static function forget(string $userId): void
    {
        DB::table('furniture_makes')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))->update(['words' => null, 'undo_reason' => null, 'updated_at' => now()]);
    }
}
