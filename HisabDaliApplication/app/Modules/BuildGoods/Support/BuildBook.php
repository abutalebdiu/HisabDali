<?php

namespace App\Modules\BuildGoods\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\PriceChanges\Support\PriceNow;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\Stores;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M64.01 The only writer of build_goods. The item is made by
 * Items\Support\ItemBook, its units by BuildUnits, the first stock is an
 * ordinary opening paper; quantities and prices are read from M09 each time.
 * Added by hand (batch 38).
 */
final class BuildBook
{
    /** Goods whose item is in use, by kind, size and name; with item. @return Builder<BuildGood> */
    public static function query(Business $b): Builder
    {
        return BuildGood::query()->withoutGlobalScope('business')->select('build_goods.*')->join('items', 'items.id', '=', 'build_goods.item_id')->where('build_goods.business_id', $b->getKey())->where('items.status', Item::ACTIVE)
            ->with(['item.baseUnit', 'item.packUnit', 'item.stockCost'])->orderByRaw(self::kindOrder())->orderByRaw("case when build_goods.kind = 'rod' and build_goods.size ~ '^[0-9]+([.][0-9]+)?$' then build_goods.size::numeric end")->orderByRaw('lower(items.name)')->orderBy('build_goods.id');
    }

    /** $f: kind, q. @param array<string, string> $f @return Builder<BuildGood> */
    public static function filtered(Business $b, array $f): Builder
    {
        $like = '%'.addcslashes(mb_strtolower($f['q'] ?? ''), '%_\\').'%';

        return self::query($b)->when(($f['kind'] ?? '') !== '', fn ($q) => $q->where('build_goods.kind', $f['kind']))
            ->when($like !== '%%', fn ($q) => $q->where(fn ($w) => $w->whereRaw('lower(items.name) like ?', [$like])->orWhereRaw('lower(items.name_en) like ?', [$like])->orWhereRaw('lower(items.code) like ?', [$like])->orWhereRaw('lower(build_goods.brand) like ?', [$like])->orWhereRaw('lower(build_goods.size) like ?', [$like])));
    }

    /** By the item, or 404. */
    public static function find(Business $b, string $itemId): BuildGood
    {
        Str::isUuid($itemId) || abort(404);

        return BuildGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $itemId)->with(['item.baseUnit', 'item.packUnit', 'item.stockCost'])->first() ?? abort(404);
    }

    /** Items of the shop that are not on this list yet: id => name. @return array<string, string> */
    public static function others(Business $b): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')
            ->whereNotIn('id', BuildGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->select('item_id'))->orderBy('name')->limit(500)->pluck('name', 'id')->all();
    }

    /**
     * A new item with its units. $good: kind, size, brand, note and the
     * figures; $item: name (empty: made of kind, size and brand), base (unit
     * key; empty: the usual one), per (unit key of the prices and the first
     * stock; empty: the usual one), buy_price, sell_price, low_stock_qty,
     * code; $opening: null, or qty and date.
     *
     * @param  array<string, mixed>  $good
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>|null  $opening
     *
     * @throws BuildException name_taken, base, per and those of Stock
     */
    public static function create(Business $b, array $good, array $item, ?array $opening, ?string $userId): BuildGood
    {
        return DB::transaction(function () use ($b, $good, $item, $opening, $userId) {
            // Two with the same name at once: the second waits and is refused.
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $good = self::usualFigures($good);
            $name = trim((string) ($item['name'] ?? '')) ?: self::name($good, 'bn');
            self::taken($b, $name) && throw new BuildException('name_taken', ['name' => $name], 'name');
            $base = (string) (($item['base'] ?? null) ?: BuildUnits::BASES[$good['kind']][0]);
            in_array($base, BuildUnits::BASES[$good['kind']], true) || throw new BuildException('base', ['name' => $name, 'units' => BuildUnits::names(BuildUnits::BASES[$good['kind']])], 'base');
            $factors = BuildUnits::factors($good['kind'], $base, $good) + [$base => '1'];
            $per = (string) (($item['per'] ?? null) ?: BuildUnits::priceUnit($good['kind'], $base, array_map(strval(...), array_keys($factors))));
            isset($factors[$per]) || throw new BuildException('per', ['unit' => BuildUnits::word($per)], 'per');
            $units = Unit::query()->whereIn('key', array_keys($factors))->pluck('id', 'key');
            $each = fn (mixed $taka) => filled($taka) ? Num::taka(Num::mulDiv(Num::parse((string) $taka, 2), 1000000, Num::parse($factors[$per], Num::FACTOR))) : null;

            // Batch 51: the price of a ton stays what was typed.
            $sell = PriceNow::typedSell(filled($item['sell_price'] ?? null) ? Num::parse((string) $item['sell_price'], 2) : null, Num::parse($factors[$per], Num::FACTOR));

            $made = ItemBook::create([
                'item_type' => 'goods', 'name' => mb_substr($name, 0, 120), 'name_en' => ($item['name'] ?? '') ? null : mb_substr(self::name($good, 'en'), 0, 120), 'category_id' => self::categoryId(), 'code' => ($item['code'] ?? null) ?: null,
                'base_unit_id' => (string) $units[$base], 'buy_price' => $each($item['buy_price'] ?? null), 'sell_price' => $sell['sell_price'], 'track_stock' => true, 'low_stock_qty' => ($item['low_stock_qty'] ?? null) ?: null, 'brand' => ($good['brand'] ?? null) ?: null,
            ]);
            $sell['sell_unit_paisa'] === null || $made->forceFill($sell)->save();
            $row = self::attach($b, $made, $good, $userId);

            if ($opening !== null) {
                StockAccounts::ensureBooks($b);
                OpeningStock::create($b, [['item_id' => (string) $made->getKey(), 'store_id' => (string) Stores::ensureDefault($b)->id, 'qty' => (string) $opening['qty'], 'unit_id' => (string) $units[$per], 'rate' => (string) (($item['buy_price'] ?? null) ?: '0')]], (string) $opening['date'], userId: $userId);
            }

            return $row;
        });
    }

    /**
     * The usual goods of such a shop with one press; what has its name
     * already is left as it is. $picks: list of [good, item] as create()
     * takes them.
     *
     * @param  list<array{0: array<string, mixed>, 1: array<string, mixed>}>  $picks
     * @return array{made: int, there: list<string>}
     */
    public static function many(Business $b, array $picks, ?string $userId): array
    {
        return DB::transaction(function () use ($b, $picks, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $out = ['made' => 0, 'there' => []];

            foreach ($picks as [$good, $item]) {
                $name = self::name($good, 'bn');

                if (self::taken($b, $name)) {
                    $out['there'][] = $name;

                    continue;
                }

                self::create($b, $good, $item, null, $userId);
                $out['made']++;
            }

            return $out;
        });
    }

    /** An item the shop has already, put on this list. @param array<string, mixed> $good @throws BuildException item, already, base */
    public static function adopt(Business $b, string $itemId, array $good, ?string $userId): BuildGood
    {
        return DB::transaction(function () use ($b, $itemId, $good, $userId) {
            $item = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->whereKey($itemId)->lockForUpdate()->first();
            $item !== null && $item->track_stock && $item->item_type !== 'service' || throw new BuildException('item', [], 'item_id');
            BuildGood::query()->withoutGlobalScope('business')->where('item_id', $itemId)->exists() && throw new BuildException('already', ['name' => $item->name], 'item_id');

            return self::attach($b, $item, self::usualFigures($good), $userId);
        });
    }

    /** What is left empty stays as it was: a unit something was written in does not go away. @param array<string, mixed> $good @throws BuildException kind, base */
    public static function change(Business $b, BuildGood $row, array $good, ?string $userId): void
    {
        DB::transaction(function () use ($b, $row, $good, $userId) {
            $row = BuildGood::query()->withoutGlobalScope('business')->whereKey($row->getKey())->lockForUpdate()->with(['item.baseUnit', 'item.packUnit'])->firstOrFail();

            foreach (BuildGood::FIGURES as $key) {
                $good[$key] = filled($good[$key] ?? null) ? $good[$key] : $row->{$key};
            }

            $row->forceFill(self::fields($good));
            $changed = array_keys($row->getDirty());
            $row->save();
            BuildUnits::write($b, $row->item, $row, $userId);
            $changed === [] || Audit::record('commerce.hardware.good.updated', $row, summary: (string) __('build_goods.audit.updated', ['name' => $row->item->name], 'bn'), meta: ['fields' => $changed], business: $b);
        });
    }

    /** Off this list; the item, its stock and its units stay. */
    public static function remove(Business $b, BuildGood $row): void
    {
        $row->delete();
        Audit::record('commerce.hardware.good.removed', $row, summary: (string) __('build_goods.audit.removed', ['name' => $row->item->name], 'bn'), business: $b);
    }

    /** "রড ১২ মিমি (ব্র্যান্ড)". @param array<string, mixed> $good */
    public static function name(array $good, string $locale): string
    {
        $size = trim((string) ($good['size'] ?? ''));
        $digits = fn (string $s) => $locale === 'bn' ? strtr($s, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']) : $s;
        $said = $size === '' ? '' : ($good['kind'] === 'rod' ? (string) __('build_goods.mm', ['n' => $digits($size)], $locale) : \App\Support\Display::code($size, $digits));
        $brand = trim((string) ($good['brand'] ?? ''));

        return trim((string) __('build_goods.options.kind.'.$good['kind'], [], $locale).' '.$said).($brand === '' ? '' : ' ('.$brand.')');
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    // ------------------------------------------------------------------ steps

    /** Kilos of a metre of rod out of the book and of a bag of cement, when nothing was typed. @param array<string, mixed> $good @return array<string, mixed> */
    private static function usualFigures(array $good): array
    {
        if ($good['kind'] === 'rod' && blank($good['kg_metre'] ?? null)) {
            $good['kg_metre'] = BuildSettings::rodWeight($good['size'] ?? null);
        }
        if ($good['kind'] === 'cement' && blank($good['kg_bag'] ?? null)) {
            $good['kg_bag'] = BuildSettings::get('cement_kg_bag');
        }

        return $good;
    }

    /** @param array<string, mixed> $good */
    private static function attach(Business $b, Item $item, array $good, ?string $userId): BuildGood
    {
        $row = new BuildGood;
        $row->forceFill(['business_id' => $b->getKey(), 'item_id' => $item->getKey(), 'created_by' => $userId] + self::fields($good))->save();
        $row->setRelation('item', $item);
        BuildUnits::write($b, $item, $row, $userId);
        Audit::record('commerce.hardware.good.created', $row, summary: (string) __('build_goods.audit.created', ['name' => $item->name], 'bn'), meta: ['kind' => $row->kind], business: $b);

        return $row;
    }

    /** @param array<string, mixed> $good @return array<string, mixed> */
    private static function fields(array $good): array
    {
        return array_map(fn ($v) => filled($v) ? $v : null, array_merge(array_fill_keys(['size', 'brand', 'note', ...BuildGood::FIGURES], null), array_intersect_key($good, array_flip(['kind', 'size', 'brand', 'note', ...BuildGood::FIGURES]))));
    }

    private static function taken(Business $b, string $name): bool
    {
        $key = Item::normalizeName($name);

        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->get(['name'])->contains(fn (Item $i) => Item::normalizeName($i->name) === $key);
    }

    private static function categoryId(): ?string
    {
        return ProductCategory::query()->active()->where('key', 'hardware')->value('id') ?? ProductCategory::query()->active()->value('id');
    }

    private static function kindOrder(): string
    {
        return 'case build_goods.kind '.implode(' ', array_map(fn (int $i, string $k) => "when '$k' then $i", array_keys(BuildGood::KINDS), BuildGood::KINDS)).' end';
    }
}
