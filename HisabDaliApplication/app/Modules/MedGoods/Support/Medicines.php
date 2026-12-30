<?php

namespace App\Modules\MedGoods\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Models\VoucherLine;
use App\Modules\BuildGoods\Support\BuildUnits;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\FeedGoods\Support\Goods;
use App\Modules\Items\Models\Item;
use App\Modules\MedGoods\Models\MedDetail;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M83.01, M83.03 The only writer of med_details. A medicine is an ordinary
 * item (M09, base unit always the piece) with a row in feed_goods (kind,
 * company, keep cool, lots by expiry; written by FeedGoods\Support\Goods) and
 * its row here (brand, generic, strength, form, shelf, strip, box, prices).
 * Page address and every id below is the ITEM id.
 *
 * For other modules (part F):
 *  find(Business $b, string $itemId): MedDetail           with item, good.company; 404 when it is not one
 *  of(Business $b, array $itemIds): Collection            rows by item id, at once; what is no medicine is missing
 *  options(Business $b): array                            item id => name and company, for a select
 *  query(Business $b, array $f = []): Builder             $f: q, kind, form, company, shelf; by name
 *  search(Business $b, string $q, int $most = 30): Collection   brand, generic or company, what is in stock on top
 *  create(Business $b, array $data, ?array $opening, ?string $userId): MedDetail
 *      $data: brand, generic, strength, form, kind (medicine|vaccine|supplement|tool), company_party_id or company_name,
 *      keep_cool, expiry_days, note, shelf, strip_pieces, box_count (strips, or pieces without a strip), sale_unit
 *      (piece|strip|box), code, low_stock_qty (pieces), buy_price and buy_per (piece|strip|box), sell_piece, sell_strip,
 *      sell_box (taka; one is enough). Only brand is a must.
 *      $opening: null, or qty, unit (piece|strip|box), rate (taka of that unit), date, lot_no, expires_on.
 *  unitChoices(MedDetail $m): array                       unit id => ['key' => 'strip', 'label' => 'পাতা (১০ পিস)', 'pieces' => 10]
 *  unitId(string $key): string                            id of the common unit piece, strip or box
 *  say(MedDetail $m, mixed $pieces): string               "২ পাতা ৩ পিস"
 *  packWords(MedDetail $m): string                        "১ পাতা = ১৪ পিস, ১ বক্স = ১০ পাতা"
 *  UnitPrices::of(MedDetail $m, string $unit): ?int       paisa of one piece, strip or box
 *
 * Added by hand (batch 46).
 */
final class Medicines
{
    /** A thing that is no medicine goes to "other"; everything else to the closed category. */
    public const CLOSED = 'medicine';

    /** By the item, or 404. */
    public static function find(Business $b, string $itemId): MedDetail
    {
        Str::isUuid($itemId) || abort(404);

        return self::rows($b)->where('item_id', $itemId)->first() ?? abort(404);
    }

    /** @param list<string> $itemIds @return Collection<string, MedDetail> by item id */
    public static function of(Business $b, array $itemIds): Collection
    {
        return $itemIds === [] ? collect() : self::rows($b)->whereIn('item_id', $itemIds)->get()->keyBy(fn (MedDetail $m) => (string) $m->item_id);
    }

    /** Item id => name and company. @return array<string, string> */
    public static function options(Business $b): array
    {
        return self::query($b)->get()->mapWithKeys(fn (MedDetail $m) => [(string) $m->item_id => $m->item->name.($m->companyLabel() === '' ? '' : ' · '.$m->companyLabel())])->all();
    }

    /** Medicines in use, by name. @param array<string, mixed> $f q, kind, form, company (party id, or 'n:' and a name), shelf @return Builder<MedDetail> */
    public static function query(Business $b, array $f = []): Builder
    {
        $company = (string) ($f['company'] ?? '');
        $q = MedWords::plain((string) ($f['q'] ?? ''));

        return self::rows($b)->select('med_details.*')->join('items', 'items.id', '=', 'med_details.item_id')->leftJoin('feed_goods', 'feed_goods.item_id', '=', 'med_details.item_id')->where('items.status', Item::ACTIVE)
            ->when(filled($f['kind'] ?? null), fn ($w) => $w->where('feed_goods.kind', $f['kind']))
            ->when(filled($f['form'] ?? null), fn ($w) => $w->where('med_details.form', $f['form']))
            ->when(filled($f['shelf'] ?? null), fn ($w) => $w->whereRaw('lower(med_details.shelf) = ?', [mb_strtolower((string) $f['shelf'])]))
            ->when(Str::isUuid($company), fn ($w) => $w->where('feed_goods.company_party_id', $company))
            ->when(str_starts_with($company, 'n:'), fn ($w) => $w->whereNull('feed_goods.company_party_id')->whereRaw('lower(feed_goods.company_name) = ?', [mb_strtolower(mb_substr($company, 2))]))
            ->when($q !== '', fn ($w) => self::matching($w, $b, $q))
            ->orderByRaw('lower(items.name)')->orderBy('med_details.id');
    }

    /** Few letters are enough; what is in the shop stands on top, a name that starts so before one that only has it. @return Collection<int, MedDetail> */
    public static function search(Business $b, string $q, int $most = 30): Collection
    {
        $plain = MedWords::plain($q);

        return $plain === '' ? collect() : self::query($b, ['q' => $q])->reorder()->orderByRaw('case when '.Item::onHandSql().' > 0 then 0 else 1 end')
            ->orderByRaw('case when lower(items.name) like ? then 0 when med_details.generic_key like ? then 1 else 2 end', [$like = addcslashes($plain, '%_\\').'%', $like])->orderByRaw('lower(items.name)')->orderBy('med_details.id')->limit($most)->get();
    }

    /** Everything of some generics, for "other brands". @param list<string> $keys generic_key @return Collection<int, MedDetail> */
    public static function ofGeneric(Business $b, array $keys): Collection
    {
        return $keys === [] ? collect() : self::query($b)->whereIn('med_details.generic_key', $keys)->get();
    }

    /** Things of the shop that are not on this list yet: id => name. @return array<string, string> */
    public static function others(Business $b): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')
            ->whereNotIn('id', MedDetail::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->select('item_id'))->orderBy('name')->limit(500)->pluck('name', 'id')->all();
    }

    /**
     * A new medicine with its item, in one go.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $opening
     *
     * @throws MedException already, name_taken, code_taken and those of Goods, Lots and Stock
     */
    public static function create(Business $b, array $data, ?array $opening, ?string $userId): MedDetail
    {
        return DB::transaction(function () use ($b, $data, $opening, $userId) {
            self::lock($b);

            return self::make($b, $data, $opening, $userId, self::taken($b));
        });
    }

    /**
     * Many at once (pasted lines, M26.10): what is on the list already, or
     * twice among the rows, is left out and told.
     *
     * @param  list<array<string, mixed>>  $rows  each as create() takes it
     * @return array{made: int, left: list<string>}
     */
    public static function many(Business $b, array $rows, ?string $userId): array
    {
        return DB::transaction(function () use ($b, $rows, $userId) {
            self::lock($b);
            $names = self::taken($b);
            $have = MedDetail::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->pluck('same_key')->flip()->all();
            $made = 0;
            $left = [];

            foreach ($rows as $data) {
                $key = self::words($data)['same_key'];

                if (isset($have[$key])) {
                    $left[] = trim($data['brand'].' '.($data['strength'] ?? ''));

                    continue;
                }

                $row = self::make($b, $data, null, $userId, $names, false);
                $names[Item::normalizeName($row->item->name)] = true;
                $have[$key] = true;
                $made++;
            }

            return ['made' => $made, 'left' => $left];
        });
    }

    /** An item the shop has already, put on this list; its name, stock and prices stay. @param array<string, mixed> $data @throws MedException item, base, already */
    public static function adopt(Business $b, string $itemId, array $data, ?string $userId): MedDetail
    {
        return DB::transaction(function () use ($b, $itemId, $data, $userId) {
            self::lock($b);
            $item = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->whereKey($itemId)->with('baseUnit')->lockForUpdate()->first();
            ($item === null || ! $item->track_stock || $item->item_type === 'service') && throw new MedException('item', [], 'item_id');
            $item->baseUnit?->key === 'piece' || throw new MedException('base', ['name' => $item->name], 'item_id');
            MedDetail::query()->withoutGlobalScope('business')->where('item_id', $itemId)->exists() && throw new MedException('already', ['name' => $item->name], 'item_id');
            self::free($b, $data);
            self::codeFree($b, $data, $itemId);

            $good = FeedGood::query()->withoutGlobalScope('business')->where('item_id', $itemId)->with('item')->first();
            $good === null ? Goods::adopt($b, $itemId, self::good($data), $userId) : Goods::change($b, $good, self::good($data), $userId);
            $item->refresh();
            $item->forceFill(self::category($data['kind'] ?? 'medicine'))->save();

            return self::attach($b, $item, $data, $userId);
        });
    }

    /**
     * What is told of it is changed. A strip or box of another size: the stock
     * is kept by the piece, so it stays as it is, and what was bought and sold
     * keeps the size it had. Pieces already in the shop would be counted as
     * strips of the new size, so that is asked first ($data['pack_ok']); a unit
     * it was bought or sold in cannot be taken away.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws MedException already, pack_stock, pack_used, code_taken and those of Goods
     */
    public static function change(Business $b, MedDetail $row, array $data, ?string $userId): MedDetail
    {
        return DB::transaction(function () use ($b, $row, $data, $userId) {
            self::lock($b);
            $row = MedDetail::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereKey($row->getKey())->lockForUpdate()->firstOrFail();
            $item = Item::query()->withoutGlobalScope('business')->whereKey($row->item_id)->with(['baseUnit', 'stockCost'])->lockForUpdate()->firstOrFail();
            $row->setRelation('item', $item);
            $was = $row->replicate(['id']);
            $words = self::words($data);
            $words['same_key'] === $row->same_key || self::free($b, $data, (string) $row->getKey());
            self::codeFree($b, $data, (string) $item->getKey());
            self::packMayChange($b, $row, $item, $words, ! empty($data['pack_ok']));

            // The name on bills follows brand and strength, unless somebody gave the item a name of its own.
            $names = self::taken($b, (string) $item->getKey());
            $item->name === self::name($was->only(['brand', 'strength', 'form']), $names) && $item->forceFill(['name' => self::name($words, $names)]);
            $item->forceFill(['code' => ($data['code'] ?? null) ?: null, 'low_stock_qty' => ($data['low_stock_qty'] ?? null) ?: null]);
            $item->forceFill(self::category($data['kind'] ?? 'medicine'));
            $item->save();
            Goods::change($b, FeedGood::query()->withoutGlobalScope('business')->where('item_id', $item->getKey())->with('item')->firstOrFail(), self::good($data), $userId);
            $item->refresh()->load(['baseUnit', 'packUnit', 'stockCost']);

            return self::attach($b, $item, $data, $userId, $row);
        });
    }

    /** Off this list, and off the list of goods that go out of date; the item, its stock and its papers stay. @throws MedException stock */
    public static function remove(Business $b, MedDetail $row): void
    {
        DB::transaction(function () use ($b, $row) {
            self::lock($b);
            // As long as it lies in the shop its days are watched and it stays closed for the online shop.
            abs((float) $row->item->stockQty()) > 0.0005 && throw new MedException('stock', ['name' => $row->item->name, 'qty' => self::say($row, $row->item->stockQty())]);
            $good = FeedGood::query()->withoutGlobalScope('business')->where('item_id', $row->item_id)->with('item')->first();
            \App\Modules\Sellers\Support\ClosedGoods::remember($b, (string) $row->item_id); // batch 48: also when it is on no other list
            $good === null || Goods::remove($b, $good);
            $row->delete();
            Audit::record('commerce.pharmacy.medicine.removed', $row, summary: (string) __('med_goods.audit.removed', ['name' => $row->item->name], 'bn'), business: $b);
        });
    }

    // ------------------------------------------------------------------ units

    /** Units to choose for this medicine, the smallest first. @return array<string, array{key: string, label: string, pieces: int}> */
    public static function unitChoices(MedDetail $m): array
    {
        $ids = self::unitIds();
        $out = [];

        foreach ($m->units() as $key) {
            $n = (int) $m->pieces($key);
            $out[$ids[$key]] = ['key' => $key, 'label' => __('med_goods.units.'.$key).($n > 1 ? ' ('.__('med_goods.n_pieces', ['n' => Display::number($n)]).')' : ''), 'pieces' => $n];
        }

        return $out;
    }

    public static function unitId(string $key): string
    {
        return self::unitIds()[$key];
    }

    /** Pieces as whole strips and what is over: "২ পাতা ৩ পিস"; no strip: only pieces. */
    public static function say(MedDetail $m, mixed $pieces): string
    {
        $milli = Num::parse($pieces === null ? '0' : (string) $pieces, Num::QTY);
        $strip = ($m->strip_pieces ?? 0) * 1000;
        $whole = $strip > 0 ? intdiv(abs($milli), $strip) : 0;
        $rest = abs($milli) - $whole * $strip;

        return ($milli < 0 ? '−' : '').implode(' ', array_filter([$whole > 0 ? Display::number($whole).' '.__('med_goods.units.strip') : null, $rest > 0 || $whole === 0 ? Display::quantity(Num::format($rest, 3)).' '.__('med_goods.units.piece') : null]));
    }

    /** How it is packed: "১ পাতা = ১৪ পিস, ১ বক্স = ১০ পাতা"; '' when it is only a piece. */
    public static function packWords(MedDetail $m): string
    {
        $one = fn (string $unit, int $n, string $of) => Display::number(1).' '.__('med_goods.units.'.$unit).' = '.Display::number($n).' '.__('med_goods.units.'.$of);

        return implode(', ', array_filter([$m->strip_pieces === null ? null : $one('strip', $m->strip_pieces, 'piece'), $m->box_count === null ? null : $one('box', $m->box_count, $m->strip_pieces === null ? 'piece' : 'strip')]));
    }

    public static function categoryId(string $kind): ?string
    {
        return ProductCategory::query()->active()->where('key', self::closed($kind) ? self::CLOSED : 'other')->value('id') ?? ProductCategory::query()->active()->value('id');
    }

    /** Brand, strength and form in one: two rows with the same are the same medicine. @param array<string, mixed> $data */
    public static function sameKey(array $data): string
    {
        return self::words($data)['same_key'];
    }

    public static function closed(string $kind): bool
    {
        return $kind !== 'tool';
    }

    // ------------------------------------------------------------------ steps

    /** The category of an item that is there already, as ItemBook gives it to a new one. @return array<string, mixed> */
    private static function category(string $kind): array
    {
        $id = self::categoryId($kind);

        return ['category_id' => $id, 'is_restricted' => (bool) ProductCategory::query()->find($id)?->is_restricted];
    }

    /** @return Builder<MedDetail> */
    private static function rows(Business $b): Builder
    {
        return MedDetail::query()->withoutGlobalScope('business')->where('med_details.business_id', $b->getKey())->with(['item.baseUnit', 'item.packUnit', 'item.stockCost', 'good.company']);
    }

    /** @param Builder<MedDetail> $w */
    private static function matching(Builder $w, Business $b, string $q): void
    {
        $like = '%'.addcslashes($q, '%_\\').'%';
        $generic = MedWords::generic($q);
        $w->where(function ($o) use ($b, $like, $generic) {
            foreach (['items.name', 'items.code', 'med_details.brand', 'med_details.generic', 'feed_goods.company_name'] as $column) {
                $o->orWhereRaw('lower('.$column.') like ?', [$like]);
            }
            $generic === null || $o->orWhere('med_details.generic_key', 'like', '%'.addcslashes($generic, '%_\\').'%');
            $o->orWhereIn('feed_goods.company_party_id', Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereRaw('lower(name) like ?', [$like])->select('id'));
        });
    }

    /** @param array<string, mixed> $data @param array<string, mixed>|null $opening @param array<string, true> $names @throws MedException */
    private static function make(Business $b, array $data, ?array $opening, ?string $userId, array $names, bool $checks = true): MedDetail
    {
        $checks && self::free($b, $data);
        self::codeFree($b, $data, null);
        $words = self::words($data);
        $name = self::name($words, $names);
        isset($names[Item::normalizeName($name)]) && throw new MedException('name_taken', ['name' => $name], 'brand');
        $kind = $data['kind'] ?? 'medicine';
        $pieces = self::pieces($words);
        $prices = UnitPrices::work(self::typed($data), $pieces);
        $ids = self::unitIds();

        if ($opening !== null) {
            isset($pieces[$opening['unit']]) || throw new MedException('no_unit', [], 'opening_unit');
            $opening = ['unit_id' => $ids[$opening['unit']]] + $opening;
        }

        // The box is a unit the item says itself (attach), and the first stock may be typed in it: so the item first, its stock last.
        $good = Goods::create($b, [
            'item_type' => 'goods', 'name' => $name, 'category_id' => self::categoryId($kind), 'code' => ($data['code'] ?? null) ?: null, 'base_unit_id' => $ids['piece'],
            'pack_unit_id' => $words['strip_pieces'] === null ? null : $ids['strip'], 'pack_factor' => $words['strip_pieces'],
            'buy_price' => self::buy($data, $pieces), 'sell_price' => isset($prices['piece']) ? Num::taka($prices['piece']) : null, 'track_stock' => true, 'low_stock_qty' => ($data['low_stock_qty'] ?? null) ?: null,
        ], self::good($data), null, $userId, true);
        $good->item->load(['baseUnit', 'packUnit']);
        $row = self::attach($b, $good->item, $data, $userId);
        $opening === null || Goods::open($b, $good, $opening, $userId);
        $row->item->unsetRelation('stockCost');

        return $row;
    }

    /** The row itself, the units of the item and its prices. @param array<string, mixed> $data */
    private static function attach(Business $b, Item $item, array $data, ?string $userId, ?MedDetail $row = null): MedDetail
    {
        $new = $row === null;
        $row ??= (new MedDetail)->forceFill(['business_id' => $b->getKey(), 'item_id' => $item->getKey(), 'created_by' => $userId]);
        $words = self::words($data);
        $pieces = self::pieces($words);
        $row->forceFill($words);
        $row->forceFill(['sale_unit' => isset($pieces[$data['sale_unit'] ?? 'piece']) ? ($data['sale_unit'] ?? 'piece') : 'piece']);

        $typed = array_filter(array_intersect_key(self::typed($data), $pieces));
        $prices = UnitPrices::work($typed, $pieces);

        if ($prices !== []) {
            $apart = fn (string $unit) => isset($prices[$unit]) && $prices[$unit] !== $prices['piece'] * $pieces[$unit] ? $prices[$unit] : null;
            $row->forceFill(['piece_paisa' => $prices['piece'], 'strip_paisa' => $apart('strip'), 'box_paisa' => $apart('box'), 'price_typed' => implode(',', array_keys($typed))]);
            $item->forceFill(['sell_price' => Num::taka($prices['piece'])]);
        } elseif (array_key_exists('sell_piece', $data)) {
            $row->forceFill(['piece_paisa' => null, 'strip_paisa' => null, 'box_paisa' => null, 'price_typed' => null]);
            $item->forceFill(['sell_price' => null]);
        }

        $ids = self::unitIds();
        $strip = $words['strip_pieces'];
        // A larger unit of another kind that an old item has stays its own.
        if ($strip !== null || (string) $item->pack_unit_id === $ids['strip']) {
            $item->forceFill(['pack_unit_id' => $strip === null ? null : $ids['strip'], 'pack_factor' => $strip]);
        }
        $item->isDirty() && $item->save();
        $item->load(['baseUnit', 'packUnit']);

        if (isset($pieces['box'])) {
            BuildUnits::conversion($b, $item, Unit::query()->findOrFail($ids['box']), number_format($pieces['box'], 6, '.', ''), $userId);
        } else {
            UnitConversion::query()->where('scope', 'item')->where('business_id', $b->getKey())->where('item_id', $item->getKey())->where('from_unit_id', $ids['box'])->delete();
        }

        $changed = array_values(array_diff(array_keys($row->getDirty()), ['generic_key', 'strength_key', 'same_key', 'price_typed']));
        $row->save();
        $row->setRelation('item', $item);
        $row->unsetRelation('good');
        $changed === [] || Audit::record('commerce.pharmacy.medicine.'.($new ? 'created' : 'updated'), $row, summary: (string) __('med_goods.audit.'.($new ? 'created' : 'updated'), ['name' => $item->name], 'bn'), meta: $new ? [] : ['fields' => $changed], business: $b);

        return $row;
    }

    /** @param array<string, mixed> $words @throws MedException pack_used, pack_stock */
    private static function packMayChange(Business $b, MedDetail $row, Item $item, array $words, bool $ok): void
    {
        $now = self::pieces($row->only(['strip_pieces', 'box_count']));
        $then = self::pieces($words);

        foreach (array_keys(array_diff_key($now, $then)) as $unit) {
            VoucherLine::withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $item->getKey())->where('unit_id', self::unitId($unit))->exists()
                && throw new MedException('pack_used', ['unit' => __('med_goods.units.'.$unit)], $unit === 'strip' ? 'strip_pieces' : 'box_count');
        }

        $other = array_filter(array_intersect_key($now, $then), fn (int $n, string $unit) => $then[$unit] !== $n, ARRAY_FILTER_USE_BOTH);

        if ($other !== [] && ! $ok && abs((float) $item->stockQty()) > 0.0005) {
            throw new MedException('pack_stock', ['qty' => Display::quantity($item->stockQty()), 'n' => Display::number((int) reset($other)), 'unit' => __('med_goods.units.'.array_key_first($other))], array_key_first($other) === 'strip' ? 'strip_pieces' : 'box_count');
        }
    }

    /** Brand and strength; with the form where the shop has another of that name. @param array<string, mixed> $words @param array<string, true> $names */
    private static function name(array $words, array $names): string
    {
        $name = mb_substr(trim($words['brand'].' '.($words['strength'] ?? '')), 0, 120);

        return isset($names[Item::normalizeName($name)]) && filled($words['form'] ?? null) ? mb_substr($name, 0, 100).' ('.__('med_goods.options.form.'.$words['form'], [], 'bn').')' : $name;
    }

    /** Names of the things in use. @return array<string, true> */
    private static function taken(Business $b, ?string $but = null): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->when($but !== null, fn ($q) => $q->whereKeyNot($but))->toBase()->pluck('name')->mapWithKeys(fn (string $n) => [Item::normalizeName($n) => true])->all();
    }

    /** @param array<string, mixed> $data @throws MedException already */
    private static function free(Business $b, array $data, ?string $but = null): void
    {
        $of = MedDetail::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('same_key', self::words($data)['same_key'])->when($but !== null, fn ($q) => $q->whereKeyNot($but))->with('item')->first();
        $of === null || throw new MedException($of->item->status === Item::ACTIVE ? 'already' : 'already_off', ['name' => $of->item->name], 'brand');
    }

    /** One barcode finds one thing. @param array<string, mixed> $data @throws MedException code_taken */
    private static function codeFree(Business $b, array $data, ?string $itemId): void
    {
        $of = blank($data['code'] ?? null) ? null : Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->whereRaw('lower(code) = ?', [mb_strtolower((string) $data['code'])])->when($itemId !== null, fn ($q) => $q->whereKeyNot($itemId))->value('name');
        $of === null || throw new MedException('code_taken', ['name' => $of], 'code');
    }

    /** Two pages at once: the second waits. */
    private static function lock(Business $b): void
    {
        Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
    }

    /** The columns out of what was typed. @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(array $data): array
    {
        $text = fn (string $key, int $most) => filled($data[$key] ?? null) ? mb_substr((string) preg_replace('/\s+/u', ' ', trim((string) $data[$key])), 0, $most) : null;
        $many = fn (string $key) => (int) ($data[$key] ?? 0) > 1 ? (int) $data[$key] : null;
        $form = in_array($data['form'] ?? null, MedDetail::FORMS, true) ? $data['form'] : null;
        $brand = (string) $text('brand', 100);
        $strength = MedWords::strength($text('strength', 60), $text('generic', 200));

        return [
            'brand' => $brand, 'generic' => $text('generic', 200), 'generic_key' => MedWords::generic($text('generic', 200)), 'strength' => $text('strength', 60), 'strength_key' => $strength, 'form' => $form,
            // Written in the order it was typed: the same brand with another generic in the field is still that medicine.
            'same_key' => MedWords::same($brand, MedWords::strength($text('strength', 60)), $form), 'shelf' => $text('shelf', 40), 'strip_pieces' => $many('strip_pieces'), 'box_count' => $many('box_count'),
        ];
    }

    /** Pieces by unit. @param array<string, mixed> $words @return array<string, int> */
    private static function pieces(array $words): array
    {
        $strip = $words['strip_pieces'] ?? null;
        $box = $words['box_count'] ?? null;

        return ['piece' => 1] + ($strip === null ? [] : ['strip' => (int) $strip]) + ($box === null ? [] : ['box' => (int) $box * (int) ($strip ?? 1)]);
    }

    /** @param array<string, mixed> $data @return array<string, ?int> */
    private static function typed(array $data): array
    {
        return array_map(fn (string $key) => (float) ($data[$key] ?? 0) > 0 ? Num::parse((string) $data[$key], 2) : null, ['piece' => 'sell_piece', 'strip' => 'sell_strip', 'box' => 'sell_box']);
    }

    /** Taka of a piece out of the price of what was bought, to the nearest paisa; only a hint, the cost is worked out from the purchases. @param array<string, mixed> $data @param array<string, int> $pieces */
    private static function buy(array $data, array $pieces): ?string
    {
        return filled($data['buy_price'] ?? null) ? Num::taka(Num::mulDiv(Num::parse((string) $data['buy_price'], 2), 1, $pieces[$data['buy_per'] ?? 'piece'] ?? 1)) : null;
    }

    /** What Goods takes. @param array<string, mixed> $data @return array<string, mixed> */
    private static function good(array $data): array
    {
        return ['kind' => $data['kind'] ?? 'medicine'] + array_intersect_key($data, array_flip(['company_party_id', 'company_name', 'keep_cool', 'note', 'expiry_days']));
    }

    /** @return array{piece: string, strip: string, box: string} */
    private static function unitIds(): array
    {
        return once(fn () => Unit::query()->whereIn('key', MedDetail::UNITS)->pluck('id', 'key')->map(strval(...))->all());
    }
}
