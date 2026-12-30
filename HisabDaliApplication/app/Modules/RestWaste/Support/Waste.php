<?php

namespace App\Modules\RestWaste\Support;

use App\Models\Business;
use App\Modules\DishUses\Support\Wasted;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Lots\Support\LotException;
use App\Modules\RestMarket\Support\MarketSettings;
use App\Modules\RestMarket\Support\Things;
use App\Modules\RestMenu\Models\RestDish;
use App\Modules\RestMenu\Models\RestDishSize;
use App\Modules\RestMenu\Support\Menu;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Models\RestOrderLine;
use App\Modules\RestWaste\Models\RestWaste;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M82.04 The only writer of rest_wastes. A row is one dish or one raw
 * material:
 *
 *  - cooked: so many plates. Its raw material leaves the stock by the recipe
 *    (DishUses\Support\Wasted, Dr 5230); a dish without a recipe is only
 *    counted, no sum is guessed for it.
 *  - raw: an ordinary stock paper "damage" (Stock\Support\Adjustments,
 *    Dr 5230), with the rules of lots as they are; so is a bottle that is
 *    bought and sold as it is.
 *
 * The food of the staff is no waste and stands on a line of its own in every
 * report. The books have no heading for it, so its raw material is on 5230 as
 * well. [To confirm with the accountant.]
 *
 * Whether a row stands is read from its paper: taken back on the page of the
 * stock or of vouchers, it is gone here too. Added by hand (batch 46).
 */
final class Waste
{
    public const STAFF = 'staff';

    public const OTHER = 'other';

    public const REASONS = ['left', 'spoilt', 'dropped', 'returned', self::STAFF, self::OTHER];

    /**
     * @param  array<string, mixed>  $data  day, form_key, reason, reason_words, dishes: rows of item_id (a size), qty (plates); goods: rows of item_id, qty as typed, unit_id; order_id
     * @return Collection<int, RestWaste>
     *
     * @throws WasteException|StockException
     */
    public static function write(Business $b, array $data, string $userId): Collection
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $key = strtolower((string) $data['form_key']);
            $sent = self::query($b)->where('form_key', $key)->orderBy('line_no')->get();

            if ($sent->isNotEmpty()) {
                return $sent;
            }

            $reason = in_array($data['reason'] ?? null, self::REASONS, true) ? (string) $data['reason'] : throw new WasteException('reason', [], 'reason');
            $words = Str::squish((string) ($data['reason_words'] ?? ''));
            $reason === self::OTHER && $words === '' && throw new WasteException('reason_words', [], 'reason_words');
            $rows = [...self::dishes($b, (array) ($data['dishes'] ?? [])), ...self::goods($b, (array) ($data['goods'] ?? []), (string) $data['day'])];
            $rows === [] && throw new WasteException('empty', [], 'form');
            Posting::assertOpen($b, (string) $data['day'], Posting::ONLINE); // food of a day whose books are closed would else cost something today

            return self::put($b, $rows, $reason, $words, $data, $userId);
        });
    }

    /**
     * RestOrders: a dish was called off after it was cooked. A bottle that is
     * bought and kept goes off the stock by the piece; where the stock has
     * none, it is only counted, so that calling off never waits for the stock.
     */
    public static function fromOrder(RestOrder $order, RestOrderLine $line, int $qty, string $reason, string $userId): RestWaste
    {
        $b = Business::query()->findOrFail($order->business_id);
        $size = Menu::find($b, (string) $line->item_id);
        $bought = $size?->dish->kind === RestDish::BOUGHT && $size->item->track_stock;
        $row = ['kind' => RestWaste::COOKED, 'item_id' => (string) $line->item_id, 'name' => (string) $line->name, 'qty' => (string) $qty];
        $words = (string) __('rest_waste.from_order', ['reason' => Str::squish($reason)], 'bn');
        $write = fn (array $r): RestWaste => DB::transaction(fn () => self::put($b, [$r], self::OTHER, $words, ['day' => MarketSettings::today(), 'form_key' => (string) Str::uuid(), 'order_id' => (string) $order->getKey()], $userId)->first());

        try {
            return $write($bought ? ['kind' => RestWaste::RAW, 'typed' => (string) $qty, 'unit_id' => (string) $size->item->base_unit_id] + $row : $row);
        } catch (StockException|LotException $e) {
            return $bought ? $write($row) : throw $e;
        }
    }

    /** Written wrongly: what left the stock comes back. @throws WasteException gone|\App\Modules\Stock\Support\StockException|\App\Modules\Vouchers\Support\VoucherException */
    public static function undo(RestWaste $waste, string $reason, string $userId): void
    {
        DB::transaction(function () use ($waste, $reason, $userId) {
            $b = Business::query()->whereKey($waste->business_id)->lockForUpdate()->firstOrFail();
            $row = RestWaste::query()->withoutGlobalScope('business')->whereKey($waste->getKey())->lockForUpdate()->firstOrFail();
            $row->stands() || throw new WasteException('gone', [], 'reason');
            $row->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => mb_substr($reason, 0, 200)])->save();
            $row->kind === RestWaste::COOKED ? Wasted::undo($b, (string) $row->getKey(), $reason, $userId) : Adjustments::reverse($row->entry, $reason, userId: $userId);
            Audit::record('service.restaurant.waste.undone', $row, summary: (string) __('rest_waste.audit.undone', ['what' => $row->name], 'bn'), meta: ['reason' => $reason], business: $b);
        });
    }

    /** @return Builder<RestWaste> */
    public static function query(Business $b): Builder
    {
        return RestWaste::query()->withoutGlobalScope('business')->where('rest_wastes.business_id', $b->getKey());
    }

    /** One of this house, or 404. */
    public static function find(Business $b, string $id): RestWaste
    {
        return (Str::isUuid($id) ? self::query($b)->find($id) : null) ?? abort(404);
    }

    /** Cost in paisa of what was wasted in these days, and of the food of the staff beside it; only for who may see what a plate costs. @return array{waste: int, staff: int} */
    public static function sums(Business $b, string $from, string $to): array
    {
        $row = self::query($b)->standing()->whereBetween('rest_wastes.day', [$from, $to])->toBase()
            ->selectRaw('coalesce(sum(case when rest_wastes.reason = ? then 0 else '.RestWaste::costSql().' end), 0) as waste, coalesce(sum(case when rest_wastes.reason = ? then '.RestWaste::costSql().' else 0 end), 0) as staff', [self::STAFF, self::STAFF])->first();

        return ['waste' => (int) $row->waste, 'staff' => (int) $row->staff];
    }

    /** Who sees what a plate costs sees what a wasted one did. */
    public static function seesCost(): bool
    {
        return Access::allows('service.restaurant.recipe.view');
    }

    /** Sizes that are cooked here, for the form. @return array<string, string> item id => name */
    public static function cooked(Business $b): array
    {
        return Menu::sizes($b)->filter(fn (RestDishSize $s) => $s->dish->isCooked())->mapWithKeys(fn (RestDishSize $s) => [(string) $s->item_id => Menu::name($s)])->all();
    }

    // ------------------------------------------------------------------ steps

    /** @param list<array<string, mixed>> $rows as dishes() and goods() give them @param array<string, mixed> $data day, form_key, order_id @return Collection<int, RestWaste> */
    private static function put(Business $b, array $rows, string $reason, string $words, array $data, string $userId): Collection
    {
        $said = mb_substr((string) __('rest_waste.paper', ['reason' => (string) __('rest_waste.reasons.'.$reason, [], 'bn').($words === '' ? '' : ': '.$words)], 'bn'), 0, 160);
        $done = collect();

        foreach ($rows as $n => $r) {
            $id = (string) Str::uuid7();
            $entry = null;

            if ($r['kind'] === RestWaste::COOKED) {
                Wasted::write($b, [$r['item_id'] => $r['qty']], (string) $data['day'], $said, $userId, $id);
            } else {
                $entry = Adjustments::create($b, 'damage', ['item_id' => $r['item_id'], 'store_id' => Stores::ensureDefault($b)->getKey(), 'qty' => $r['typed'], 'unit_id' => $r['unit_id'], 'reason' => $said, 'date' => (string) $data['day']], userId: $userId);
            }

            $row = new RestWaste;
            $row->forceFill([
                'id' => $id, 'business_id' => $b->getKey(), 'day' => $data['day'], 'kind' => $r['kind'], 'item_id' => $r['item_id'], 'name' => mb_substr($r['name'], 0, 200), 'qty' => $r['qty'], 'reason' => $reason, 'reason_words' => $words === '' ? null : mb_substr($words, 0, 60),
                'stock_entry_id' => $entry?->getKey(), 'order_id' => $data['order_id'] ?? null, 'form_key' => strtolower((string) $data['form_key']), 'line_no' => $n + 1, 'created_by' => $userId,
            ])->save();
            $done->push($row);
        }

        Audit::record('service.restaurant.waste.created', $done->first(), summary: (string) __('rest_waste.audit.created', ['what' => mb_substr($done->map(fn (RestWaste $w) => $w->name)->implode(', '), 0, 200), 'reason' => __('rest_waste.reasons.'.$reason, [], 'bn')], 'bn'), meta: ['rows' => $done->count(), 'reason' => $reason], business: $b);

        return $done;
    }

    /** @param array<int, array<string, mixed>> $rows @return list<array<string, mixed>> */
    private static function dishes(Business $b, array $rows): array
    {
        $rows = array_filter($rows, fn (array $r) => filled($r['item_id'] ?? null) || filled($r['qty'] ?? null));
        $sizes = $rows === [] ? collect() : Menu::sizes($b, false)->filter(fn (RestDishSize $s) => $s->dish->isCooked())->keyBy(fn (RestDishSize $s) => (string) $s->item_id);
        $out = [];

        foreach ($rows as $n => $r) {
            $size = $sizes->get(strtolower((string) ($r['item_id'] ?? ''))) ?? throw new WasteException('dish', [], "dishes.$n.item_id");
            [$qty] = Things::read((string) ($r['qty'] ?? ''), collect()) ?? throw new WasteException('qty', ['name' => Menu::name($size)], "dishes.$n.qty");
            $out[] = ['kind' => RestWaste::COOKED, 'item_id' => (string) $size->item_id, 'name' => $size->item->name, 'qty' => $qty];
        }

        return $out;
    }

    /** @param array<int, array<string, mixed>> $rows @return list<array<string, mixed>> */
    private static function goods(Business $b, array $rows, string $day): array
    {
        $rows = array_filter($rows, fn (array $r) => filled($r['item_id'] ?? null) || filled($r['qty'] ?? null));
        $things = $rows === [] ? collect() : Things::all($b);
        $units = Things::units($things);
        $out = [];

        foreach ($rows as $n => $r) {
            /** @var Item $item */
            $item = $things->first(fn (Item $i) => (string) $i->getKey() === strtolower((string) ($r['item_id'] ?? ''))) ?? throw new WasteException('thing', [], "goods.$n.item_id");
            [$qty, $said] = Things::read((string) ($r['qty'] ?? ''), $units) ?? throw new WasteException('qty', ['name' => $item->name], "goods.$n.qty");
            $unit = $said ?? (filled($r['unit_id'] ?? null) ? strtolower((string) $r['unit_id']) : (string) $item->base_unit_id);
            $factor = ItemUnits::factor($item, $b, $unit, $day) ?? throw new WasteException('unit', ['name' => $item->name], "goods.$n.unit_id");
            $base = Num::toBase(Num::parse($qty, Num::QTY), $factor);
            $base > 0 || throw new WasteException('qty', ['name' => $item->name], "goods.$n.qty");
            $out[] = ['kind' => RestWaste::RAW, 'item_id' => (string) $item->getKey(), 'name' => $item->name, 'qty' => Num::format($base, Num::QTY), 'typed' => $qty, 'unit_id' => $unit];
        }

        return $out;
    }
}
