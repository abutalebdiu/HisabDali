<?php

namespace App\Modules\ClothGoods\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\ClothGoods\Models\ClothGood;
use App\Modules\ClothGoods\Models\ClothVariant;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\StockAccounts;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M62.01 The only writer of cloth_goods and cloth_variants. Each size,
 * colour and design is an ordinary item made by Items\Support\ItemBook with
 * a name of the same pattern ("পাঞ্জাবি · লাল · 42"), so stock, counter,
 * barcode, price, purchase and return work by themselves; nothing of these
 * is kept here. Every step holds the row of the business or of the good, so
 * two people cannot make the same size twice. Added by hand (batch 37).
 */
final class ClothBook
{
    private const WORDS = ['name', 'kind', 'brand', 'unit_id', 'buy_price', 'sell_price', 'note'];

    /**
     * A new good with the sizes that were left ticked (none: old items will
     * be tied to it). $extra: category_id, low_stock_qty, codes (bool),
     * size_sell (size => taka).
     *
     * @param  array<string, mixed>  $good
     * @param  list<array{size: string, colour: string, design: string}>  $cells
     * @param  array<string, mixed>  $extra
     *
     * @throws ClothException
     */
    public static function create(Business $b, array $good, array $cells, array $extra, ?string $userId): ClothGood
    {
        return DB::transaction(function () use ($b, $good, $cells, $extra, $userId) {
            self::lock($b);
            self::freeName($b, (string) $good['name']);
            Unit::query()->itemBase()->whereKey($good['unit_id'] ?? null)->exists() || throw new ClothException('unit', [], 'unit_id');
            $row = new ClothGood;
            $row->forceFill(['business_id' => $b->getKey(), 'created_by' => $userId] + self::words($good))->save();
            $made = self::make($b, $row, $cells, $extra);
            Audit::record('commerce.tailoring.good.created', $row, summary: (string) __('cloth_goods.audit.created', ['name' => $row->name, 'n' => $made->count()], 'bn'), meta: ['items' => $made->count()], business: $b);

            return $row;
        });
    }

    /** More sizes, colours or designs; one that was taken out of use comes back. @param list<array{size: string, colour: string, design: string}> $cells @param array<string, mixed> $extra @return int how many */
    public static function add(Business $b, ClothGood $good, array $cells, array $extra): int
    {
        return DB::transaction(function () use ($b, $good, $cells, $extra) {
            self::lock($b);
            $made = self::make($b, $good, $cells, $extra);
            $made->isEmpty() || Audit::record('commerce.tailoring.good.added', $good, summary: (string) __('cloth_goods.audit.added', ['name' => $good->name, 'n' => $made->count()], 'bn'), meta: ['items' => $made->count()], business: $b);

            return $made->count();
        });
    }

    /** An item the shop has already becomes a size of this good, and takes the name of the pattern. @param array{size: string, colour: string, design: string} $cell @throws ClothException */
    public static function tie(Business $b, ClothGood $good, string $itemId, array $cell): ClothVariant
    {
        return DB::transaction(function () use ($b, $good, $itemId, $cell) {
            self::lock($b);
            $item = self::others($b)->whereKey($itemId)->first() ?? throw new ClothException('item', [], 'item_id');
            self::cell($good, $cell) === null || throw new ClothException('cell_taken', ['words' => self::say($cell)], 'form');
            (string) $item->base_unit_id === (string) $good->unit_id || throw new ClothException('other_unit', ['name' => $item->name], 'item_id');
            $was = $item->name;
            self::rename($b, $good, collect([[$item, $cell]]));
            $row = self::row($good, $item, $cell);
            Audit::record('commerce.tailoring.good.tied', $good, summary: (string) __('cloth_goods.audit.tied', ['was' => $was, 'name' => $item->name], 'bn'), business: $b);

            return $row;
        });
    }

    /** Off the grid again; the item stays in the shop as it is. */
    public static function untie(Business $b, ClothVariant $variant): void
    {
        $variant->delete();
        Audit::record('commerce.tailoring.good.untied', $variant->good, summary: (string) __('cloth_goods.audit.untied', ['name' => $variant->item->name], 'bn'), business: $b);
    }

    /** Name, kind, brand and note; the items take the new name. @param array<string, mixed> $data @throws ClothException */
    public static function change(Business $b, ClothGood $good, array $data): void
    {
        DB::transaction(function () use ($b, $good, $data) {
            self::lock($b);
            self::freeName($b, (string) $data['name'], (string) $good->getKey());
            $good->forceFill(self::words(array_intersect_key($data, array_flip(['name', 'kind', 'brand', 'note'])) + $good->only(['unit_id', 'buy_price', 'sell_price'])));
            $changed = array_keys($good->getDirty());
            $good->save();

            if (array_intersect($changed, ['name', 'brand']) !== []) {
                $variants = self::variants($good);
                self::rename($b, $good, $variants->map(fn (ClothVariant $v) => [$v->item, $v->only(['size', 'colour', 'design'])]));
            }

            $changed === [] || Audit::record('commerce.tailoring.good.updated', $good, summary: (string) __('cloth_goods.audit.updated', ['name' => $good->name], 'bn'), meta: ['fields' => $changed], business: $b);
        });
    }

    /** New prices for all sizes, or for one size over that; null = as it is. @param array<string, string|null> $bySize size => taka @return int items changed */
    public static function price(Business $b, ClothGood $good, ?string $buy, ?string $sell, array $bySize = []): int
    {
        return DB::transaction(function () use ($b, $good, $buy, $sell, $bySize) {
            ClothGood::query()->withoutGlobalScope('business')->whereKey($good->getKey())->lockForUpdate()->first();
            $n = 0;

            foreach (self::variants($good) as $v) {
                $to = $bySize[$v->size] ?? $sell;
                $v->item->forceFill(($buy === null ? [] : ['buy_price' => $buy]) + ($to === null ? [] : ['sell_price' => $to]));
                $n += $v->item->isDirty() ? 1 : 0;
                $v->item->save();
            }

            $good->forceFill(($buy === null ? [] : ['buy_price' => $buy]) + ($sell === null ? [] : ['sell_price' => $sell]))->save();
            $n === 0 || Audit::record('commerce.tailoring.good.priced', $good, summary: (string) __('cloth_goods.audit.priced', ['name' => $good->name, 'n' => $n], 'bn'), meta: ['items' => $n], business: $b);

            return $n;
        });
    }

    /** Taken out of use: not sold and not bought any more; what was written stays. @throws ClothException in_store */
    public static function archive(Business $b, ClothVariant $variant): void
    {
        DB::transaction(function () use ($b, $variant) {
            BooksLock::take((string) $b->getKey());
            // The balance is read behind the lock of the row a sale would change; that row first, as a sale does.
            $left = DB::table('item_costs')->where('item_id', $variant->item_id)->lockForUpdate()->value('qty_on_hand');
            $item = Item::query()->withoutGlobalScope('business')->findOrFail($variant->item_id);
            abs((float) ($left ?? $item->stockQty())) > 0 && throw new ClothException('in_store', ['name' => $item->name]);

            if ($item->status === Item::ACTIVE) {
                $item->forceFill(['status' => Item::ARCHIVED, 'archived_at' => now()])->save();
                Audit::record('commerce.tailoring.good.archived', $item, summary: (string) __('cloth_goods.audit.archived', ['name' => $item->name], 'bn'), business: $b);
            }
        });
    }

    /** @throws ClothException name_taken, code_taken */
    public static function restore(Business $b, ClothVariant $variant): void
    {
        DB::transaction(function () use ($b, $variant) {
            self::lock($b);
            self::back($b, $variant->item()->firstOrFail());
        });
    }

    /** A number for the barcode label for all that have none. @return int how many */
    public static function codes(Business $b, ClothGood $good): int
    {
        return DB::transaction(function () use ($b, $good) {
            self::lock($b);
            $bare = self::variants($good)->filter(fn (ClothVariant $v) => $v->active() && blank($v->item->code));
            $next = self::nextCode($b);

            foreach ($bare as $v) {
                $v->item->forceFill(['code' => self::code($next++)])->save();
            }

            return $bare->count();
        });
    }

    /**
     * What is in the shop already, at one price of a piece. Only for sizes
     * nothing was written of yet, so that a form sent twice counts once.
     *
     * @param  array<string, string>  $qty  variant id => quantity
     *
     * @throws ClothException nothing, moved
     */
    public static function opening(Business $b, ClothGood $good, array $qty, string $rate, string $day, string $storeId, ?string $userId): int
    {
        return DB::transaction(function () use ($b, $good, $qty, $rate, $day, $storeId, $userId) {
            ClothGood::query()->withoutGlobalScope('business')->whereKey($good->getKey())->lockForUpdate()->first();
            $fresh = self::fresh($good);
            $lines = [];

            foreach (self::variants($good) as $v) {
                if ((float) ($qty[(string) $v->getKey()] ?? 0) <= 0) {
                    continue;
                }

                $v->active() && $fresh->contains((string) $v->item_id) || throw new ClothException('moved', ['name' => $v->item->name]);
                $lines[] = ['item_id' => (string) $v->item_id, 'store_id' => $storeId, 'qty' => (string) $qty[(string) $v->getKey()], 'unit_id' => (string) $good->unit_id, 'rate' => $rate];
            }

            $lines !== [] || throw new ClothException('nothing');
            StockAccounts::ensureBooks($b);
            OpeningStock::create($b, $lines, $day, userId: $userId);

            return count($lines);
        });
    }

    // ------------------------------------------------------------- reading

    /** Of this business, or 404. */
    public static function find(Business $b, string $id): ClothGood
    {
        Str::isUuid($id) || abort(404);

        return ClothGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with('unit')->find($id) ?? abort(404);
    }

    public static function variant(Business $b, string $id): ClothVariant
    {
        Str::isUuid($id) || abort(404);

        return ClothVariant::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with(['good', 'item'])->find($id) ?? abort(404);
    }

    /** With item, unit and stock, in the order they were made. @return Collection<int, ClothVariant> */
    public static function variants(ClothGood $good): Collection
    {
        return $good->variants()->with(['item.baseUnit', 'item.stockCost'])->get()->each(fn (ClothVariant $v) => $v->setRelation('good', $good));
    }

    /** Item ids of a good of which nothing went in or out of the store yet. @return Collection<int, string> */
    public static function fresh(ClothGood $good): Collection
    {
        return DB::table('cloth_variants as v')->where('v.cloth_good_id', $good->getKey())->whereNotExists(fn ($q) => $q->from('stock_movements as m')->whereColumn('m.item_id', 'v.item_id')->selectRaw('1'))->pluck('v.item_id')->map(strval(...));
    }

    /** Items kept in stock that stand on no grid yet. @return \Illuminate\Database\Eloquent\Builder<Item> */
    public static function others(Business $b): \Illuminate\Database\Eloquent\Builder
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')
            ->whereNotIn('id', ClothVariant::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->select('item_id'))->orderBy('name');
    }

    public static function categoryId(): ?string
    {
        return ProductCategory::query()->active()->where('key', 'clothing')->value('id') ?? ProductCategory::query()->active()->value('id');
    }

    /** "পাঞ্জাবি · ফুল · লাল · 42" @param array{size: string, colour: string, design: string} $cell */
    public static function itemName(string $good, array $cell): string
    {
        return implode(' · ', array_filter([$good, $cell['design'], $cell['colour'], $cell['size']], fn ($w) => $w !== ''));
    }

    // --------------------------------------------------------------- steps

    /** @param list<array{size: string, colour: string, design: string}> $cells @param array<string, mixed> $extra @return Collection<int, Item> */
    private static function make(Business $b, ClothGood $good, array $cells, array $extra): Collection
    {
        count($cells) <= ClothSettings::most() || throw new ClothException('many', ['n' => (string) ClothSettings::most()], 'take');
        $made = collect();
        $names = self::names($b);
        $next = empty($extra['codes']) ? null : self::nextCode($b);
        $have = self::variants($good)->keyBy(fn (ClothVariant $v) => ClothGrid::key($v->size, $v->colour, $v->design));

        foreach ($cells as $cell) {
            $old = $have[ClothGrid::key($cell['size'], $cell['colour'], $cell['design'])] ?? null;

            if ($old !== null) {
                // It was here before: used again, not made twice.
                if (! $old->active()) {
                    self::back($b, $old->item);
                    $made->push($old->item);
                }

                continue;
            }

            $name = self::itemName($good->name, $cell);
            isset($names[Item::normalizeName($name)]) && throw new ClothException('name_taken', ['name' => $name], 'name');
            $names[Item::normalizeName($name)] = true;
            $item = ItemBook::create([
                'item_type' => 'goods', 'name' => $name, 'category_id' => $extra['category_id'] ?? self::categoryId(), 'base_unit_id' => (string) $good->unit_id, 'buy_price' => $extra['buy_price'] ?? $good->buy_price,
                'sell_price' => $extra['size_sell'][$cell['size']] ?? $extra['sell_price'] ?? $good->sell_price, 'track_stock' => true, 'low_stock_qty' => $extra['low_stock_qty'] ?? null, 'brand' => $good->brand, 'code' => $next === null ? null : self::code($next++),
            ]);
            self::row($good, $item, $cell);
            $made->push($item);
        }

        return $made;
    }

    /** @param array{size: string, colour: string, design: string} $cell */
    private static function row(ClothGood $good, Item $item, array $cell): ClothVariant
    {
        $row = new ClothVariant;
        $row->forceFill(['business_id' => $good->business_id, 'cloth_good_id' => $good->getKey(), 'item_id' => $item->getKey(), 'size' => $cell['size'], 'colour' => $cell['colour'], 'design' => $cell['design']])->save();
        $row->setRelation('item', $item);

        return $row;
    }

    /** @param Collection<int, array{0: Item, 1: array{size: string, colour: string, design: string}}> $pairs @throws ClothException name_taken */
    private static function rename(Business $b, ClothGood $good, Collection $pairs): void
    {
        $names = self::names($b, $pairs->map(fn ($p) => (string) $p[0]->getKey())->all());

        foreach ($pairs as [$item, $cell]) {
            $name = self::itemName($good->name, $cell);
            isset($names[Item::normalizeName($name)]) && throw new ClothException('name_taken', ['name' => $name], 'name');
            $names[Item::normalizeName($name)] = true;
            $item->forceFill(['name' => $name, 'details' => array_filter(['brand' => $good->brand] + (array) $item->details, fn ($v) => $v !== null && $v !== '') ?: null])->save();
        }
    }

    private static function back(Business $b, Item $item): void
    {
        if ($item->status === Item::ACTIVE) {
            return;
        }

        isset(self::names($b)[Item::normalizeName($item->name)]) && throw new ClothException('name_taken', ['name' => $item->name], 'name');
        filled($item->code) && Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->whereRaw('lower(code) = ?', [mb_strtolower($item->code)])->exists() && throw new ClothException('code_taken', ['name' => $item->name]);
        $item->forceFill(['status' => Item::ACTIVE, 'archived_at' => null])->save();
        Audit::record('commerce.tailoring.good.restored', $item, summary: (string) __('cloth_goods.audit.restored', ['name' => $item->name], 'bn'), business: $b);
    }

    /** Names in use, as the item form compares them. @param list<string> $but @return array<string, true> */
    private static function names(Business $b, array $but = []): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('item_type', 'goods')->whereNotIn('id', $but)->pluck('name')->mapWithKeys(fn ($n) => [Item::normalizeName((string) $n) => true])->all();
    }

    /** @param array{size: string, colour: string, design: string} $cell */
    private static function cell(ClothGood $good, array $cell): ?ClothVariant
    {
        $key = ClothGrid::key($cell['size'], $cell['colour'], $cell['design']);

        return $good->variants()->get()->first(fn (ClothVariant $v) => ClothGrid::key($v->size, $v->colour, $v->design) === $key);
    }

    /** @throws ClothException good_taken */
    private static function freeName(Business $b, string $name, ?string $but = null): void
    {
        ClothGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereRaw('lower(name) = lower(?)', [trim($name)])->when($but, fn ($q) => $q->whereKeyNot($but))->exists() && throw new ClothException('good_taken', ['name' => $name], 'name');
    }

    /** Codes of this module run C00001, C00002 ... in the shop. */
    private static function nextCode(Business $b): int
    {
        return 1 + (int) Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereRaw("code ~ '^C[0-9]{5,9}$'")->selectRaw('max(cast(substr(code, 2) as bigint)) as n')->value('n');
    }

    private static function code(int $n): string
    {
        return 'C'.str_pad((string) $n, 5, '0', STR_PAD_LEFT);
    }

    private static function lock(Business $b): void
    {
        Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
    }

    /** @param array{size: string, colour: string, design: string} $cell */
    private static function say(array $cell): string
    {
        return self::itemName('', $cell) ?: (string) __('cloth_goods.no_words');
    }

    /** @param array<string, mixed> $good @return array<string, mixed> */
    private static function words(array $good): array
    {
        return array_map(fn ($v) => $v === '' ? null : $v, array_intersect_key($good, array_flip(self::WORDS)));
    }
}
