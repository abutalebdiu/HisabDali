<?php

namespace App\Modules\MillRuns\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\MillRuns\Models\MillGood;
use App\Modules\MillRuns\Models\MillRun;
use App\Modules\PaddyBuys\Models\PaddyBuy;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M61.01 The only writer of mill_goods. The item is made by
 * Items\Support\ItemBook and counted in kilos; a maund comes by itself
 * (ItemUnits), a sack when he says how many kilos it holds. Added by hand
 * (batch 37).
 */
final class MillGoods
{
    /** The usual goods of a small mill, for one press; the wet paddy only when he keeps it apart. */
    public const USUAL = ['paddy', 'rice', 'bran', 'broken', 'husk'];

    public const START = ['wet_paddy', ...self::USUAL];

    /** By name, with the item. @return Builder<MillGood> */
    public static function query(Business $b): Builder
    {
        return MillGood::query()->withoutGlobalScope('business')->select('mill_goods.*')->join('items', 'items.id', '=', 'mill_goods.item_id')->where('mill_goods.business_id', $b->getKey())->where('items.status', Item::ACTIVE)
            ->with(['item.baseUnit', 'item.packUnit', 'item.stockCost'])
            ->orderByRaw("array_position(array['wet_paddy','paddy','rice','bran','broken','husk','other']::text[], mill_goods.kind::text)")->orderByRaw('lower(items.name)')->orderBy('mill_goods.id');
    }

    /** All that are in use. @param list<string>|null $kinds @return Collection<int, MillGood> */
    public static function all(Business $b, ?array $kinds = null): Collection
    {
        return self::query($b)->when($kinds !== null, fn ($q) => $q->whereIn('mill_goods.kind', $kinds))->get();
    }

    /** Item ids of these kinds, also of items that are out of use. @param list<string> $kinds @return list<string> */
    public static function ids(Business $b, array $kinds): array
    {
        return MillGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('kind', $kinds)->pluck('item_id')->map(strval(...))->all();
    }

    /** Item id => kind, of all. @return array<string, string> */
    public static function kinds(Business $b): array
    {
        return MillGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->pluck('kind', 'item_id')->all();
    }

    /** For a form: item id => name. @param list<string> $kinds @return array<string, string> */
    public static function options(Business $b, array $kinds): array
    {
        return self::all($b, $kinds)->mapWithKeys(fn (MillGood $g) => [(string) $g->item_id => $g->label()])->all();
    }

    /** One of this mill, or 404. */
    public static function find(Business $b, string $id): MillGood
    {
        abort_unless(Str::isUuid($id), 404);

        return MillGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with(['item.baseUnit', 'item.packUnit', 'item.stockCost'])->findOrFail($id);
    }

    /** One that is on the list and in use, by its item. @param list<string> $kinds @throws MillException good */
    public static function need(Business $b, mixed $itemId, array $kinds, string $field): MillGood
    {
        $good = is_string($itemId) && Str::isUuid($itemId) ? self::query($b)->where('mill_goods.item_id', $itemId)->whereIn('mill_goods.kind', $kinds)->first() : null;

        return $good ?? throw new MillException('good', [], $field);
    }

    /** Items of the business in kilos that are not on this list yet: id => name. @return array<string, string> */
    public static function others(Business $b): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')
            ->whereIn('base_unit_id', Unit::query()->where('key', 'kg')->select('id'))->whereNotIn('id', MillGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->select('item_id'))->orderBy('name')->limit(500)->pluck('name', 'id')->all();
    }

    /**
     * The usual goods in one go. A kind the mill has already is left alone, an
     * item of the same name is taken instead of making a second one.
     *
     * @param  list<string>  $kinds
     * @return int how many are new on the list
     */
    public static function start(Business $b, array $kinds, ?string $sackKg, ?string $userId): int
    {
        return DB::transaction(function () use ($b, $kinds, $sackKg, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $has = MillGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->pluck('kind')->all();
            $n = 0;

            foreach (array_intersect(self::START, $kinds) as $kind) {
                if (in_array($kind, $has, true)) {
                    continue;
                }

                $name = (string) __('mill_goods.options.kind.'.$kind);
                $old = self::named($b, $name);

                if ($old !== null && (! $old->track_stock || $old->baseUnit?->key !== 'kg' || MillGood::query()->withoutGlobalScope('business')->where('item_id', $old->getKey())->exists())) {
                    continue;
                }

                self::attach($b, $old ?? self::item($name, $kind, $sackKg), ['kind' => $kind], $userId);
                $n++;
            }

            return $n;
        });
    }

    /** A new item, or one the business has ($data['item_id']). @param array<string, mixed> $data kind, name, sack_kg, item_id, paddy_name, note @throws MillException name_taken, item, already */
    public static function add(Business $b, array $data, ?string $userId): MillGood
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            // Two with the same name at once: the second waits and is refused.
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();

            if (filled($data['item_id'] ?? null)) {
                $item = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->with('baseUnit')->find($data['item_id']);

                if ($item === null || ! $item->track_stock || $item->item_type === 'service' || $item->baseUnit?->key !== 'kg') {
                    throw new MillException('item', [], 'item_id');
                }
                if (MillGood::query()->withoutGlobalScope('business')->where('item_id', $item->getKey())->exists()) {
                    throw new MillException('already', ['name' => $item->name], 'item_id');
                }
            } else {
                $name = (string) $data['name'];
                self::named($b, $name) === null || throw new MillException('name_taken', ['name' => $name], 'name');
                $item = self::item($name, (string) $data['kind'], $data['sack_kg'] ?? null);
            }

            return self::attach($b, $item, $data, $userId);
        });
    }

    /** @param array<string, mixed> $data kind, paddy_name, note @throws MillException used_kind */
    public static function change(MillGood $row, array $data): void
    {
        DB::transaction(function () use ($row, $data) {
            // What was milled as paddy stays paddy in the lists.
            if ($data['kind'] !== $row->kind && self::used($row)) {
                throw new MillException('used_kind', ['name' => $row->item->name], 'kind');
            }

            $row->forceFill(self::words($data));
            $changed = array_keys($row->getDirty());
            $row->save();
            $changed === [] || Audit::record('agri.rice_mill.good.updated', $row, summary: (string) __('mill_goods.audit.updated', ['name' => $row->item->name], 'bn'), meta: ['fields' => $changed], business: (string) $row->business_id);
        });
    }

    /** Off this list; the item and its stock stay. @throws MillException used */
    public static function remove(MillGood $row): void
    {
        self::used($row) && throw new MillException('used', ['name' => $row->item->name]);
        $row->delete();
        Audit::record('agri.rice_mill.good.removed', $row, summary: (string) __('mill_goods.audit.removed', ['name' => $row->item->name], 'bn'), business: (string) $row->business_id);
    }

    /** Bought, dried, milled or come out of a mill already. */
    public static function used(MillGood $row): bool
    {
        return MillRun::query()->withoutGlobalScope('business')->where('item_id', $row->item_id)->exists() || PaddyBuy::query()->withoutGlobalScope('business')->where('item_id', $row->item_id)->exists()
            || DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->where('v.business_id', $row->business_id)->where('v.voucher_type', 'mill_run')->where('l.item_id', $row->item_id)->exists();
    }

    // ------------------------------------------------------------------ steps

    private static function item(string $name, string $kind, ?string $sackKg): Item
    {
        $unit = Unit::query()->whereIn('key', ['kg', 'bag'])->pluck('id', 'key');
        // Rice and paddy as grain, what is left over as feed: only how the lists of goods are sorted.
        $category = ProductCategory::query()->active()->where('key', in_array($kind, ['bran', 'husk'], true) ? 'feed' : ($kind === 'other' ? 'other' : 'rice_grain'))->value('id') ?? ProductCategory::query()->active()->value('id');

        return ItemBook::create(['item_type' => 'goods', 'name' => $name, 'category_id' => $category, 'base_unit_id' => $unit['kg'], 'pack_unit_id' => blank($sackKg) ? null : ($unit['bag'] ?? null), 'pack_factor' => blank($sackKg) ? null : $sackKg, 'track_stock' => true]);
    }

    private static function named(Business $b, string $name): ?Item
    {
        $name = Item::normalizeName($name);

        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->with('baseUnit')->get()->first(fn (Item $i) => Item::normalizeName($i->name) === $name);
    }

    /** @param array<string, mixed> $data */
    private static function attach(Business $b, Item $item, array $data, ?string $userId): MillGood
    {
        $row = new MillGood;
        $row->forceFill(['business_id' => $b->getKey(), 'item_id' => $item->getKey(), 'created_by' => $userId] + self::words($data))->save();
        $row->setRelation('item', $item);
        Audit::record('agri.rice_mill.good.created', $row, summary: (string) __('mill_goods.audit.created', ['name' => $item->name], 'bn'), business: $b);

        return $row;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(array $data): array
    {
        $text = fn (string $k) => ($v = trim((string) ($data[$k] ?? ''))) === '' ? null : $v;

        return ['kind' => $data['kind'], 'paddy_name' => $text('paddy_name'), 'note' => $text('note')];
    }
}
