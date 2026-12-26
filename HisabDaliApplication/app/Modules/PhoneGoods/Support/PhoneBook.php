<?php

namespace App\Modules\PhoneGoods\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Warranties\Models\ServiceCenter;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M63.01, M63.02 The only writer of phone_goods. The item itself is made by
 * Items\Support\ItemBook and stays the common one: stock, prices, purchase and
 * sale are its own.
 *
 * For other modules: PhoneBook::put($b, $item, ['kind' => 'phone', 'brand' =>
 * 'Samsung', 'model' => 'A54', 'number_kind' => 'imei', 'two_numbers' =>
 * false, 'warranty_by' => 'shop', 'warranty_months' => null, 'replace_days' =>
 * 7], $userId) writes or changes what is told of an item; what is left out
 * stays as it is (a new one: the values of the model). Added by hand (batch 38).
 */
final class PhoneBook
{
    /** What put() takes. */
    public const FIELDS = ['kind', 'brand', 'model', 'number_kind', 'two_numbers', 'warranty_by', 'warranty_months', 'replace_days', 'service_center_id', 'warranty_words'];

    /** @param array<string, mixed> $data some of FIELDS @throws PhoneGoodException item, has_numbers, center, months */
    public static function put(Business $b, Item $item, array $data, string $userId): PhoneGood
    {
        return DB::transaction(function () use ($b, $item, $data, $userId) {
            $item = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereKey($item->getKey())->lockForUpdate()->first() ?? throw new PhoneGoodException('item', [], 'item_id');
            $row = PhoneGood::query()->withoutGlobalScope('business')->where('item_id', $item->getKey())->lockForUpdate()->first();
            $new = $row === null;
            $row ??= (new PhoneGood)->forceFill(['business_id' => $b->getKey(), 'item_id' => $item->getKey(), 'created_by' => $userId]);
            $before = $row->number_kind;
            $row->forceFill(self::words($b, array_intersect_key($data, array_flip(self::FIELDS))));

            if ($row->numbered() && (! $item->track_stock || $item->item_type === 'service')) {
                throw new PhoneGoodException('item', [], 'number_kind');
            }
            if ($row->warranty_by !== 'none' && ! $row->warranty_months && ! $row->replace_days) {
                throw new PhoneGoodException('months', [], 'warranty_months');
            }
            if ($row->warranty_by === 'none') {
                $row->forceFill(['warranty_months' => null, 'replace_days' => null, 'service_center_id' => null, 'warranty_words' => null]);
            }
            if (! $new && $before !== $row->number_kind && SerialUnit::query()->withoutGlobalScope('business')->where('item_id', $item->getKey())->where('state', SerialUnit::IN_STOCK)->exists()) {
                throw new PhoneGoodException('has_numbers', ['name' => $item->name], 'number_kind');
            }

            $changed = array_keys($row->getDirty());
            $row->save();
            $row->setRelation('item', $item);
            $changed === [] || Audit::record('commerce.phone_shop.good.'.($new ? 'created' : 'updated'), $row, summary: (string) __('phone_goods.audit.'.($new ? 'created' : 'updated'), ['name' => $item->name], 'bn'), meta: $new ? ['kind' => $row->kind] : ['fields' => $changed], business: $b);

            return $row;
        });
    }

    /** A new item with what is told of it, in one go. @param array<string, mixed> $item as ItemBook takes it @param array<string, mixed> $good */
    public static function create(Business $b, array $item, array $good, string $userId): PhoneGood
    {
        return DB::transaction(function () use ($b, $item, $good, $userId) {
            // Two with the same name at once: the second waits and is refused.
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $name = Item::normalizeName((string) $item['name']);
            $taken = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->get(['name'])->contains(fn (Item $i) => Item::normalizeName($i->name) === $name);
            $taken && throw new PhoneGoodException('name_taken', ['name' => $item['name']], 'name');

            return self::put($b, ItemBook::create($item), $good, $userId);
        });
    }

    /** Off this list; the item, its stock and its history stay. @throws PhoneGoodException has_numbers */
    public static function remove(Business $b, PhoneGood $row): void
    {
        DB::transaction(function () use ($b, $row) {
            PhoneGood::query()->withoutGlobalScope('business')->whereKey($row->getKey())->lockForUpdate()->first();
            SerialUnit::query()->withoutGlobalScope('business')->where('item_id', $row->item_id)->where('state', SerialUnit::IN_STOCK)->exists() && throw new PhoneGoodException('has_numbers', ['name' => $row->item->name]);
            $row->delete();
            Audit::record('commerce.phone_shop.good.removed', $row, summary: (string) __('phone_goods.audit.removed', ['name' => $row->item->name], 'bn'), business: $b);
        });
    }

    /** Goods whose item is in use, by name. @param array<string, mixed> $f kind, numbers, q @return Builder<PhoneGood> */
    public static function query(Business $b, array $f = []): Builder
    {
        $like = '%'.addcslashes(mb_strtolower((string) ($f['q'] ?? '')), '%_\\').'%';

        return PhoneGood::query()->withoutGlobalScope('business')->select('phone_goods.*')->join('items', 'items.id', '=', 'phone_goods.item_id')->where('phone_goods.business_id', $b->getKey())->where('items.status', Item::ACTIVE)
            ->when(filled($f['kind'] ?? null), fn ($q) => $q->where('phone_goods.kind', $f['kind']))
            ->when($like !== '%%', fn ($q) => $q->where(fn ($w) => $w->whereRaw('lower(items.name) like ?', [$like])->orWhereRaw('lower(items.code) like ?', [$like])->orWhereRaw('lower(phone_goods.brand) like ?', [$like])->orWhereRaw('lower(phone_goods.model) like ?', [$like])))
            ->with(['item.baseUnit', 'item.packUnit', 'item.stockCost', 'center'])->orderByRaw('lower(items.name)')->orderBy('phone_goods.id');
    }

    /** By the item, or 404. */
    public static function find(Business $b, string $itemId): PhoneGood
    {
        Str::isUuid($itemId) || abort(404);

        return PhoneGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $itemId)->with(['item.baseUnit', 'item.packUnit', 'item.stockCost', 'center'])->first() ?? abort(404);
    }

    /** Old items of the shop that are not on this list yet: id => name. @return array<string, string> */
    public static function others(Business $b): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')
            ->whereNotIn('id', PhoneGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->select('item_id'))->orderBy('name')->limit(500)->pluck('name', 'id')->all();
    }

    /** The category of phones and electronics; "other" where the platform has none. */
    public static function categoryId(): ?string
    {
        return ProductCategory::query()->active()->where('key', 'electronics')->value('id') ?? ProductCategory::query()->active()->where('key', 'other')->value('id') ?? ProductCategory::query()->active()->value('id');
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(Business $b, array $data): array
    {
        foreach (['kind' => PhoneGood::KINDS, 'number_kind' => PhoneGood::NUMBERS, 'warranty_by' => PhoneGood::WARRANTY_BY] as $key => $options) {
            if (array_key_exists($key, $data) && ! in_array($data[$key], $options, true)) {
                unset($data[$key]);
            }
        }

        if (filled($data['service_center_id'] ?? null) && ! ServiceCenter::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereKey($data['service_center_id'])->exists()) {
            throw new PhoneGoodException('center', [], 'service_center_id');
        }

        foreach (['brand', 'model', 'warranty_words', 'service_center_id', 'warranty_months', 'replace_days'] as $key) {
            array_key_exists($key, $data) && $data[$key] = filled($data[$key]) ? $data[$key] : null;
        }

        return $data;
    }
}
