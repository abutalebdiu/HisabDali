<?php

namespace App\Modules\RestMenu\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\RestMenu\Models\RestDish;
use App\Modules\RestMenu\Models\RestDishSize;
use App\Modules\RestMenu\Models\RestSection;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M82.01 The only writer of rest_sections, rest_dishes and rest_dish_sizes.
 * The item of a size is made by Items\Support\ItemBook and stays the common
 * one: its name, its price (sell_price, the only one there is) and its stock
 * are what the counter shows. A cooked dish keeps no stock; a bought one does.
 *
 * The items are goods, so that the income of food stands on the account of
 * goods sold of this chart and not on that of services. Added by hand
 * (batch 46).
 */
final class MenuBook
{
    // ------------------------------------------------------------------ sections

    /** @param array<string, mixed> $data name, kitchen, sort @throws MenuException section_taken */
    public static function saveSection(Business $b, array $data, ?RestSection $row = null): RestSection
    {
        return DB::transaction(function () use ($b, $data, $row) {
            self::lock($b);
            $name = trim((string) $data['name']);
            $same = Menu::sections($b)->first(fn (RestSection $s) => Item::normalizeName((string) $s->name) === Item::normalizeName($name) && (string) $s->getKey() !== (string) $row?->getKey());
            $same === null || throw new MenuException('section_taken', ['name' => $name], 'name');
            $row ??= (new RestSection)->forceFill(['business_id' => $b->getKey()]);
            $row->forceFill(['name' => $name, 'kitchen' => (bool) ($data['kitchen'] ?? true), 'sort' => blank($data['sort'] ?? null) ? ($row->exists ? $row->sort : 1 + (int) Menu::sections($b)->max('sort')) : (int) $data['sort']])->save();

            return $row;
        });
    }

    /** @throws MenuException section_used */
    public static function removeSection(RestSection $row): void
    {
        $row->dishes()->exists() && throw new MenuException('section_used', ['name' => $row->name]);
        $row->delete();
    }

    // ------------------------------------------------------------------ dishes

    /**
     * A new dish with its sizes and their items.
     *
     * @param  array<string, mixed>  $data  name, name_en, section_id or section_new, kind, unit (plate, piece), sort, note,
     *                                      sizes: list of size (full, half, other), word, share, price (taka)
     *
     * @throws MenuException section, name_taken, no_size, unit
     */
    public static function add(Business $b, array $data, ?string $userId): RestDish
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            // Two with the same name at once: the second waits and is refused.
            self::lock($b);
            $names = self::names($b);
            $dish = self::insert($b, $data, self::section($b, $data), $names, $userId);
            Audit::record('service.restaurant.menu.created', $dish, summary: (string) __('rest_menu.audit.created', ['name' => $dish->name], 'bn'), business: $b);

            return $dish;
        });
    }

    /** An item the business has already comes on the menu under its own name; one kept in the stock is a bought thing. @param array<string, mixed> $data item_id, section_id or section_new @throws MenuException item, already, section */
    public static function takeIn(Business $b, array $data, ?string $userId): RestDish
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            self::lock($b);
            $item = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('item_type', '!=', 'service')->find($data['item_id']) ?? throw new MenuException('item', [], 'item_id');
            Menu::find($b, (string) $item->getKey()) === null || throw new MenuException('already', ['name' => $item->name], 'item_id');
            $section = self::section($b, $data);
            $dish = self::dishRow($b, ['name' => $item->name, 'name_en' => $item->name_en, 'kind' => $item->track_stock ? RestDish::BOUGHT : RestDish::COOKED], $section, $userId);
            self::sizeRow($dish, $item, ['size' => RestDishSize::FULL, 'share' => '1'], 0);
            Audit::record('service.restaurant.menu.created', $dish, summary: (string) __('rest_menu.audit.created', ['name' => $dish->name], 'bn'), business: $b);

            return $dish;
        });
    }

    /**
     * Name, section, words, prices and sizes. A size without a price is left
     * out of the menu; its item and what was sold of it stay.
     *
     * @param  array<string, mixed>  $data  as add(), without kind and unit; sizes may carry id
     *
     * @throws MenuException section, name_taken, no_size
     */
    public static function change(RestDish $dish, array $data): void
    {
        DB::transaction(function () use ($dish, $data) {
            $b = Business::query()->findOrFail($dish->business_id);
            self::lock($b);
            $dish = RestDish::query()->withoutGlobalScope('business')->whereKey($dish->getKey())->lockForUpdate()->firstOrFail();
            $sizes = $dish->sizes()->with('item')->get();
            $names = self::names($b);
            $was = (string) $dish->name;
            $dish->forceFill(['name' => trim((string) $data['name']), 'name_en' => self::word($data['name_en'] ?? null), 'section_id' => self::section($b, $data)->getKey(), 'note' => self::word($data['note'] ?? null), 'sort' => blank($data['sort'] ?? null) ? $dish->sort : (int) $data['sort']]);
            $changed = array_keys($dish->getDirty());
            $dish->save();
            $rows = array_values(array_filter((array) $data['sizes'], fn (array $r) => filled($r['price'] ?? null)));
            $rows === [] && throw new MenuException('no_size', [], 'sizes');
            $unit = $sizes->first()?->item?->base_unit_id;
            $kept = [];

            foreach ($rows as $i => $r) {
                $size = filled($r['id'] ?? null) ? $sizes->first(fn (RestDishSize $s) => (string) $s->getKey() === $r['id']) : ($r['size'] === RestDishSize::OTHER ? null : $sizes->firstWhere('size', $r['size']));

                if ($size === null) {
                    $size = self::sizeRow($dish, self::item($b, $dish, $r, (string) $unit, $names, 'sizes.'.($r['at'] ?? $i).'.price'), $r, $i);
                    $changed[] = 'sizes';
                } else {
                    $old = clone $size;
                    $size->forceFill(['word' => $size->size === RestDishSize::OTHER ? trim((string) $r['word']) : null, 'share' => self::share($r), 'sort' => $i, 'in_use' => true]);
                    $changed = [...$changed, ...array_keys($size->getDirty())];
                    $size->save();
                    self::rename($b, $size, $was, $old, $dish, $names);
                    self::setPrice($size->item, (string) $r['price']) && $changed[] = 'price';
                }

                $kept[] = (string) $size->getKey();
            }

            foreach ($sizes->reject(fn (RestDishSize $s) => in_array((string) $s->getKey(), $kept, true))->where('in_use', true) as $left) {
                $left->forceFill(['in_use' => false])->save();
                $changed[] = 'sizes';
            }

            $changed === [] || Audit::record('service.restaurant.menu.updated', $dish, summary: (string) __('rest_menu.audit.updated', ['name' => $dish->name], 'bn'), meta: ['fields' => array_values(array_unique($changed))], business: $b);
        });
    }

    /** On the menu, or put away for a while. */
    public static function state(RestDish $dish, bool $on): void
    {
        $dish->forceFill(['state' => $on ? 'on' : 'off'])->save();
        $dish->wasChanged('state') && Audit::record('service.restaurant.menu.updated', $dish, summary: (string) __('rest_menu.audit.updated', ['name' => $dish->name], 'bn'), meta: ['fields' => ['state']], business: (string) $dish->business_id);
    }

    /** "আজ শেষ", or there is some again. */
    public static function out(RestDish $dish, bool $out): void
    {
        $dish->forceFill(['out_on' => $out ? Menu::today() : null])->save();
    }

    /** Written by mistake: off the list with its items put out of use. What was sold, ordered or has a recipe stays. @throws MenuException used */
    public static function remove(RestDish $dish): void
    {
        DB::transaction(function () use ($dish) {
            $ids = $dish->sizes()->pluck('item_id')->all();
            self::used($ids) && throw new MenuException('used', ['name' => $dish->name]);
            $dish->sizes()->delete();
            // One taken in from the stock may be needed there: only what never moved goes out of use.
            Item::query()->withoutGlobalScope('business')->whereIn('id', $ids)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('stock_movements as m')->whereColumn('m.item_id', 'items.id'))->get()->each(fn (Item $i) => $i->forceFill(['status' => Item::ARCHIVED])->save());
            $dish->delete();
            Audit::record('service.restaurant.menu.removed', $dish, summary: (string) __('rest_menu.audit.removed', ['name' => $dish->name], 'bn'), business: (string) $dish->business_id);
        });
    }

    /** Prices of many sizes at once; an empty one stays as it is. @param array<string, ?string> $prices size id => taka @return int how many changed */
    public static function prices(Business $b, array $prices): int
    {
        return DB::transaction(function () use ($b, $prices) {
            $prices = array_filter($prices, filled(...));
            $n = 0;

            foreach (RestDishSize::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', array_keys($prices))->with('item')->orderBy('id')->get() as $s) {
                $n += (int) self::setPrice($s->item, (string) $prices[(string) $s->getKey()]);
            }

            $n > 0 && Audit::record('service.restaurant.menu.prices', $b, summary: (string) __('rest_menu.audit.prices', [], 'bn'), meta: ['changed' => $n], business: $b);

            return $n;
        });
    }

    /** Many dishes at once out of Paste::read(); rows that are wrong or there already are left out. @param array<string, mixed> $data section_id or section_new, kind, unit, half_share @param list<array<string, mixed>> $rows @return int how many are new */
    public static function addMany(Business $b, array $data, array $rows, ?string $userId): int
    {
        return DB::transaction(function () use ($b, $data, $rows, $userId) {
            self::lock($b);
            $section = self::section($b, $data);
            $names = self::names($b);
            $n = 0;

            foreach ($rows as $r) {
                if ($r['why'] !== null) {
                    continue;
                }

                $sizes = [['size' => RestDishSize::FULL, 'price' => $r['full']], ...($r['half'] === null ? [] : [['size' => RestDishSize::HALF, 'price' => $r['half'], 'share' => $data['half_share']]])];
                self::insert($b, ['name' => $r['name'], 'kind' => $data['kind'], 'unit' => $data['unit'], 'sizes' => $sizes], $section, $names, $userId);
                $n++;
            }

            $n > 0 && Audit::record('service.restaurant.menu.pasted', $b, summary: (string) __('rest_menu.audit.pasted', ['n' => $n], 'bn'), meta: ['dishes' => $n], business: $b);

            return $n;
        });
    }

    /** Names of the items in use, normalised, => id. @return array<string, string> */
    public static function names(Business $b): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->toBase()->get(['id', 'name'])->mapWithKeys(fn ($i) => [Item::normalizeName((string) $i->name) => (string) $i->id])->all();
    }

    /** What the item of a size is called. @param array<string, mixed>|RestDishSize $size */
    public static function itemName(string $dish, array|RestDishSize $size, ?string $locale = null): string
    {
        return match ($size['size']) {
            RestDishSize::FULL => $dish,
            RestDishSize::HALF => $dish.' ('.__('rest_menu.sizes.half', [], $locale ?? app()->getLocale()).')',
            default => $dish.' ('.trim((string) $size['word']).')',
        };
    }

    // ------------------------------------------------------------------ steps

    private static function lock(Business $b): void
    {
        Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
    }

    /** @param array<string, mixed> $data */
    private static function section(Business $b, array $data): RestSection
    {
        if (filled($data['section_new'] ?? null)) {
            $have = Menu::sections($b)->first(fn (RestSection $s) => Item::normalizeName((string) $s->name) === Item::normalizeName((string) $data['section_new']));

            return $have ?? self::saveSection($b, ['name' => $data['section_new'], 'kitchen' => ($data['kind'] ?? null) !== RestDish::BOUGHT]);
        }

        return (Str::isUuid($data['section_id'] ?? null) ? RestSection::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->find($data['section_id']) : null) ?? throw new MenuException('section', [], 'section_id');
    }

    /** @param array<string, mixed> $data @param array<string, string> $names */
    private static function insert(Business $b, array $data, RestSection $section, array &$names, ?string $userId): RestDish
    {
        $rows = array_values(array_filter((array) $data['sizes'], fn (array $r) => filled($r['price'] ?? null)));
        $rows === [] && throw new MenuException('no_size', [], 'sizes');
        in_array($data['unit'] ?? null, (array) MenuSettings::get('units'), true) || throw new MenuException('unit', [], 'unit');
        $dish = self::dishRow($b, $data, $section, $userId);
        $key = (string) $data['unit'];
        $unit = once(fn () => (string) Unit::query()->where('key', $key)->value('id'));

        foreach ($rows as $i => $r) {
            self::sizeRow($dish, self::item($b, $dish, $r, $unit, $names, $i === 0 ? 'name' : 'sizes.'.($r['at'] ?? $i).'.price'), $r, $i);
        }

        return $dish;
    }

    /** @param array<string, mixed> $data */
    private static function dishRow(Business $b, array $data, RestSection $section, ?string $userId): RestDish
    {
        $dish = new RestDish;
        $dish->forceFill(['business_id' => $b->getKey(), 'section_id' => $section->getKey(), 'name' => trim((string) $data['name']), 'name_en' => self::word($data['name_en'] ?? null), 'kind' => $data['kind'], 'note' => self::word($data['note'] ?? null),
            'sort' => blank($data['sort'] ?? null) ? 1 + (int) RestDish::query()->withoutGlobalScope('business')->where('section_id', $section->getKey())->max('sort') : (int) $data['sort'], 'state' => 'on', 'created_by' => $userId])->save();

        return $dish;
    }

    /** @param array<string, mixed> $r */
    private static function sizeRow(RestDish $dish, Item $item, array $r, int $sort): RestDishSize
    {
        $size = new RestDishSize;
        $size->forceFill(['business_id' => $dish->business_id, 'dish_id' => $dish->getKey(), 'item_id' => $item->getKey(), 'size' => $r['size'], 'word' => $r['size'] === RestDishSize::OTHER ? trim((string) $r['word']) : null, 'share' => self::share($r), 'sort' => $sort, 'in_use' => true])->save();
        $size->setRelation('item', $item);

        return $size;
    }

    /** @param array<string, mixed> $r @param array<string, string> $names */
    private static function item(Business $b, RestDish $dish, array $r, string $unitId, array &$names, string $field): Item
    {
        $name = self::itemName((string) $dish->name, $r);
        isset($names[Item::normalizeName($name)]) && throw new MenuException('name_taken', ['name' => $name], $field);
        $category = once(fn () => (string) (ProductCategory::query()->active()->where('key', 'grocery')->value('id') ?? ProductCategory::query()->active()->value('id')));
        $item = ItemBook::create(['item_type' => 'goods', 'name' => $name, 'name_en' => $dish->name_en === null ? null : self::itemName((string) $dish->name_en, $r, 'en'), 'category_id' => $category, 'base_unit_id' => $unitId, 'track_stock' => ! $dish->isCooked(), 'sell_price' => $r['price']]);
        $names[Item::normalizeName($name)] = (string) $item->getKey();

        return $item;
    }

    /** The item follows the name of the dish, unless somebody gave it a name of its own. @param array<string, string> $names */
    private static function rename(Business $b, RestDishSize $size, string $was, RestDishSize $old, RestDish $dish, array &$names): void
    {
        $item = $size->item;
        $locale = collect(['bn', 'en'])->first(fn (string $l) => $item->name === self::itemName($was, $old, $l));
        $name = $locale === null ? (string) $item->name : self::itemName((string) $dish->name, $size, $locale);
        $en = $dish->name_en === null ? $item->name_en : self::itemName((string) $dish->name_en, $size, 'en');

        if ($name !== $item->name) {
            ($names[Item::normalizeName($name)] ?? (string) $item->getKey()) === (string) $item->getKey() || throw new MenuException('name_taken', ['name' => $name], 'name');
            unset($names[Item::normalizeName((string) $item->name)]);
            $names[Item::normalizeName($name)] = (string) $item->getKey();
        }

        $item->forceFill(['name' => $name, 'name_en' => $en])->save();
    }

    private static function setPrice(Item $item, string $price): bool
    {
        if ($item->sell_price !== null && Num::parse((string) $item->sell_price, 2) === Num::parse($price, 2)) {
            return false;
        }

        return $item->forceFill(['sell_price' => $price])->save();
    }

    /** Ordered, sold, wasted or with a recipe. @param list<string> $ids */
    private static function used(array $ids): bool
    {
        foreach (['voucher_lines' => 'item_id', 'bake_recipes' => 'item_id', 'rest_order_lines' => 'item_id'] as $table => $column) {
            if (Schema::hasTable($table) && DB::table($table)->whereIn($column, $ids)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $r */
    private static function share(array $r): string
    {
        return $r['size'] === RestDishSize::FULL || blank($r['share'] ?? null) ? '1.000' : Num::format(Num::parse((string) $r['share'], Num::QTY), Num::QTY);
    }

    private static function word(mixed $v): ?string
    {
        return blank($v) ? null : trim((string) $v);
    }
}
