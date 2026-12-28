<?php

namespace App\Modules\BookGoods\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\BookGoods\Models\BookGood;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M66.01, M66.02 The only writer of book_goods. The item itself is made by
 * Items\Support\ItemBook and stays the common one: stock, prices, purchase
 * and sale are its own.
 *
 * For other modules: BookShelf::put($b, $item, ['kind' => 'book', 'publisher'
 * => 'নমুনা প্রকাশনী', 'class_key' => 'c6'], $userId) writes or changes what
 * is told of an item (what is left out stays as it is), BookShelf::create()
 * makes the item too, BookShelf::of($b, $itemIds) gives the rows of many
 * items at once. Added by hand (batch 39).
 */
final class BookShelf
{
    /** What put() takes. */
    public const FIELDS = ['kind', 'author', 'publisher', 'class_key', 'subject', 'edition', 'year', 'isbn', 'isbn_odd', 'printed_paisa'];

    /** @param array<string, mixed> $data some of FIELDS; isbn as Isbn::clean() gives it @throws BookException item, isbn_wrong, isbn_taken */
    public static function put(Business $b, Item $item, array $data, ?string $userId): BookGood
    {
        return DB::transaction(function () use ($b, $item, $data, $userId) {
            self::lock($b);
            $item = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_type', '!=', 'service')->whereKey($item->getKey())->lockForUpdate()->first() ?? throw new BookException('item', [], 'item_id');
            $row = BookGood::query()->withoutGlobalScope('business')->where('item_id', $item->getKey())->lockForUpdate()->first();
            $new = $row === null;
            $row ??= (new BookGood)->forceFill(['business_id' => $b->getKey(), 'item_id' => $item->getKey(), 'created_by' => $userId]);
            $row->forceFill(self::words($b, $row, array_intersect_key($data, array_flip(self::FIELDS))));
            $changed = array_keys($row->getDirty());
            $row->save();
            $row->setRelation('item', $item);
            $changed === [] || Audit::record('commerce.book_shop.good.'.($new ? 'created' : 'updated'), $row, summary: (string) __('book_goods.audit.'.($new ? 'created' : 'updated'), ['name' => $item->name], 'bn'), meta: $new ? ['kind' => $row->kind] : ['fields' => $changed], business: $b);

            return $row;
        });
    }

    /** A new item with what is told of it, in one go. @param array<string, mixed> $item as ItemBook takes it @param array<string, mixed> $good @throws BookException name_taken, code_taken and those of put() */
    public static function create(Business $b, array $item, array $good, ?string $userId): BookGood
    {
        return DB::transaction(function () use ($b, $item, $good, $userId) {
            // Two with the same name at once: the second waits and is refused.
            self::lock($b);
            $name = Item::normalizeName((string) $item['name']);
            $all = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE);
            (clone $all)->toBase()->pluck('name')->contains(fn (string $n) => Item::normalizeName($n) === $name) && throw new BookException('name_taken', ['name' => $item['name']], 'name');
            filled($item['code'] ?? null) && ($of = (clone $all)->whereRaw('lower(code) = ?', [mb_strtolower((string) $item['code'])])->value('name')) !== null && throw new BookException('code_taken', ['name' => $of], 'code');

            return self::put($b, ItemBook::create($item), $good, $userId);
        });
    }

    /** The next edition: a good of its own; the old one keeps its stock and points to the new one. @param array<string, mixed> $item @param array<string, mixed> $good @throws BookException has_newer and those of create() */
    public static function edition(Business $b, BookGood $old, array $item, array $good, ?string $userId): BookGood
    {
        return DB::transaction(function () use ($b, $old, $item, $good, $userId) {
            self::lock($b);
            $old = BookGood::query()->withoutGlobalScope('business')->whereKey($old->getKey())->with(['item', 'newer'])->lockForUpdate()->firstOrFail();
            $old->isOld() && throw new BookException('has_newer', ['name' => (string) $old->newer?->name]);
            // First without the number: the old one gives it up when it points to the new one.
            $new = self::create($b, $item, ['isbn' => null, 'isbn_odd' => false] + $good, $userId);
            $old->forceFill(['newer_item_id' => $new->item_id])->save();
            filled($good['isbn'] ?? null) && $new = self::put($b, $new->item, array_intersect_key($good, ['isbn' => 1, 'isbn_odd' => 1]), $userId);
            Audit::record('commerce.book_shop.good.edition', $new, summary: (string) __('book_goods.audit.edition', ['name' => $new->item->name, 'old' => $old->item->name], 'bn'), business: $b);

            return $new;
        });
    }

    /** The usual selling price of the item. */
    public static function price(Business $b, BookGood $row, string $sell): void
    {
        DB::transaction(function () use ($b, $row, $sell) {
            $item = Item::query()->withoutGlobalScope('business')->whereKey($row->item_id)->lockForUpdate()->firstOrFail();

            if ((float) $item->sell_price !== (float) $sell || $item->sell_price === null) {
                $item->forceFill(['sell_price' => $sell])->save();
                Audit::record('commerce.book_shop.good.priced', $row, summary: (string) __('book_goods.audit.priced', ['name' => $item->name], 'bn'), business: $b);
            }

            $row->setRelation('item', $item);
        });
    }

    /** Off this list; the item, its stock and its history stay. An edition before it points to the one after it again. @throws BookException isbn_taken */
    public static function remove(Business $b, BookGood $row): void
    {
        DB::transaction(function () use ($b, $row) {
            self::lock($b);
            $row->delete();
            $older = BookGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('newer_item_id', $row->item_id)->first();

            if ($older !== null) {
                $older->forceFill(['newer_item_id' => $row->newer_item_id]);
                $older->isbn === null || self::freeIsbn($b, $older, $older->isbn);
                $older->save();
            }

            Audit::record('commerce.book_shop.good.removed', $row, summary: (string) __('book_goods.audit.removed', ['name' => $row->item->name], 'bn'), business: $b);
        });
    }

    /**
     * Goods whose item is in use, by name. $f: kind, kinds (a list), class,
     * subject, publisher, state (new: without old editions, old, old_left: old
     * ones with stock), q (name, code, author, publisher, ISBN).
     *
     * @param  array<string, mixed>  $f
     * @return Builder<BookGood>
     */
    public static function query(Business $b, array $f = []): Builder
    {
        $q = trim((string) ($f['q'] ?? ''));
        $like = '%'.addcslashes(mb_strtolower($q), '%_\\').'%';
        $isbn = Isbn::clean($q);

        return BookGood::query()->withoutGlobalScope('business')->select('book_goods.*')->join('items', 'items.id', '=', 'book_goods.item_id')->where('book_goods.business_id', $b->getKey())->where('items.status', Item::ACTIVE)
            ->when(filled($f['kind'] ?? null), fn ($w) => $w->where('book_goods.kind', $f['kind']))
            ->when(isset($f['kinds']), fn ($w) => $w->whereIn('book_goods.kind', $f['kinds']))
            ->when(filled($f['class'] ?? null), fn ($w) => $w->where('book_goods.class_key', $f['class']))
            ->when(filled($f['subject'] ?? null), fn ($w) => $w->where('book_goods.subject', $f['subject']))
            ->when(filled($f['publisher'] ?? null), fn ($w) => $w->where('book_goods.publisher', $f['publisher']))
            ->when(($f['state'] ?? '') === 'new', fn ($w) => $w->whereNull('book_goods.newer_item_id'))
            ->when(in_array($f['state'] ?? '', ['old', 'old_left'], true), fn ($w) => $w->whereNotNull('book_goods.newer_item_id'))
            ->when(($f['state'] ?? '') === 'old_left', fn ($w) => $w->whereRaw(Item::onHandSql().' > 0'))
            ->when($q !== '', fn ($w) => $w->where(function ($o) use ($like, $isbn) {
                foreach (['items.name', 'items.name_en', 'items.code', 'book_goods.author', 'book_goods.publisher'] as $column) {
                    $o->orWhereRaw('lower('.$column.') like ?', [$like]);
                }
                preg_match('/^[\dX]{4,}$/D', $isbn) === 1 && $o->orWhere('book_goods.isbn', 'like', '%'.Isbn::keep($isbn).'%');
            }))
            ->with(['item.baseUnit', 'item.packUnit', 'item.stockCost', 'newer'])->orderByRaw('lower(items.name)')->orderBy('book_goods.id');
    }

    /** By the item, or 404. */
    public static function find(Business $b, string $itemId): BookGood
    {
        Str::isUuid($itemId) || abort(404);

        return BookGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $itemId)->with(['item.baseUnit', 'item.packUnit', 'item.stockCost', 'newer'])->first() ?? abort(404);
    }

    /** Rows of many items, by item id. @param list<string> $itemIds @return Collection<string, BookGood> */
    public static function of(Business $b, array $itemIds): Collection
    {
        return $itemIds === [] ? collect() : BookGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('item_id', $itemIds)->get()->keyBy(fn (BookGood $g) => (string) $g->item_id);
    }

    /** Items of the shop that are not on this list yet: id => name. @return array<string, string> */
    public static function others(Business $b): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')
            ->whereNotIn('id', BookGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->select('item_id'))->orderBy('name')->limit(500)->pluck('name', 'id')->all();
    }

    /** Words written before in a column (publisher, author, subject), the most used first. @return list<string> */
    public static function written(Business $b, string $column, int $most = 200): array
    {
        in_array($column, ['publisher', 'author', 'subject'], true) || throw new \InvalidArgumentException($column);

        return BookGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereNotNull($column)->groupBy($column)->orderByRaw('count(*) desc')->orderBy($column)->limit($most)->pluck($column)->all();
    }

    /**
     * What the counter shows and looks up beside the item (Pos\Support\PosForms):
     * the ISBN, and the year where the name does not say it.
     *
     * @return array<string, array{isbn: ?string, tail: string}> by item id; empty for every other business
     */
    public static function forCounter(Business $b): array
    {
        if (! ModuleSwitch::on($b, 'M66')) {
            return [];
        }

        return BookGood::query()->withoutGlobalScope('business')->join('items', 'items.id', '=', 'book_goods.item_id')->where('book_goods.business_id', $b->getKey())
            ->where(fn ($q) => $q->whereNotNull('book_goods.isbn')->orWhereNotNull('book_goods.year')->orWhereNotNull('book_goods.newer_item_id'))
            ->toBase()->get(['book_goods.item_id', 'book_goods.isbn', 'book_goods.year', 'book_goods.newer_item_id', 'items.name'])
            ->mapWithKeys(function ($r) {
                $named = $r->year === null || str_contains((string) \App\Support\BanglaInput::digits($r->name), (string) $r->year);
                $tail = implode(', ', array_filter([$named ? null : Display::digits((string) $r->year), $r->newer_item_id === null ? null : (string) __('book_goods.old')]));

                return [(string) $r->item_id => ['isbn' => $r->isbn, 'tail' => $tail === '' ? '' : ' ('.$tail.')']];
            })->all();
    }

    /** The category of books and stationery; "other" where the platform has none. */
    public static function categoryId(): ?string
    {
        return ProductCategory::query()->active()->where('key', 'stationery')->value('id') ?? ProductCategory::query()->active()->where('key', 'other')->value('id') ?? ProductCategory::query()->active()->value('id');
    }

    private static function lock(Business $b): void
    {
        Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(Business $b, BookGood $row, array $data): array
    {
        if (array_key_exists('kind', $data) && ! in_array($data['kind'], BookGood::KINDS, true)) {
            unset($data['kind']);
        }

        foreach (['author', 'publisher', 'class_key', 'subject', 'edition', 'year', 'isbn', 'printed_paisa'] as $key) {
            array_key_exists($key, $data) && $data[$key] = filled($data[$key]) ? $data[$key] : null;
        }

        if (isset($data['class_key']) && ! in_array($data['class_key'], BookGood::CLASSES, true)) {
            $data['class_key'] = null;
        }

        if (array_key_exists('isbn', $data)) {
            $isbn = $data['isbn'] === null ? null : Isbn::keep(Isbn::clean((string) $data['isbn']));
            $odd = $isbn !== null && ! Isbn::good($isbn);
            // One that was kept so before needs no new yes.
            $odd && ! ($data['isbn_odd'] ?? false) && $isbn !== $row->isbn && throw new BookException('isbn_wrong', [], 'isbn');
            $isbn === null || $isbn === $row->isbn || self::freeIsbn($b, $row, $isbn);
            $data = ['isbn' => $isbn, 'isbn_odd' => $odd] + $data;
        } else {
            unset($data['isbn_odd']);
        }

        return $data;
    }

    /** One number finds one good: no other current edition has it, and no other item has it as its code. @throws BookException isbn_taken */
    private static function freeIsbn(Business $b, BookGood $row, string $isbn): void
    {
        $of = $row->newer_item_id !== null ? null : BookGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('isbn', $isbn)->whereNull('newer_item_id')->where('item_id', '!=', $row->item_id)->with('item')->first()?->item;
        $of ??= Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('code', $isbn)->whereKeyNot($row->item_id)->first();
        $of === null || throw new BookException('isbn_taken', ['name' => $of->name], 'isbn');
    }
}
