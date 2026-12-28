<?php

namespace App\Modules\SmallGoods\Support;

use App\Models\Business;
use App\Models\Unit;
use App\Modules\BookGoods\Support\BookException;
use App\Modules\BookGoods\Support\BookSettings;
use App\Modules\BookGoods\Support\BookShelf;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\SmallGoods\Models\SmallKey;
use App\Modules\Stock\Support\ItemUnits;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M66.02 The only writer of small_keys: the quick keys of the counter. A key
 * holds no price and no stock; the counter takes both from the good, as when
 * it is scanned. Added by hand (batch 39).
 */
final class SmallKeys
{
    /** @param array{unit_id: string, outlet_id?: ?string, label?: ?string, colour?: ?string, place?: ?int} $data @throws BookException item, key_unit, key_there, keys_many */
    public static function save(Business $b, ?SmallKey $key, Item $item, array $data, ?string $userId): SmallKey
    {
        return DB::transaction(function () use ($b, $key, $item, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $all = fn () => SmallKey::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());
            $loose = $key?->loose ?? $item->item_type === 'service';
            ((string) $item->business_id === (string) $b->getKey() && $item->status === Item::ACTIVE) || throw new BookException('item', [], 'item_id');
            ItemUnits::factor($item, $b, (string) $data['unit_id']) === null && throw new BookException('key_unit', ['name' => $item->name], 'unit_id');
            $outlet = ($data['outlet_id'] ?? null) ?: null;
            $all()->where('item_id', $item->getKey())->where('unit_id', $data['unit_id'])->when($outlet, fn ($q) => $q->where('outlet_id', $outlet), fn ($q) => $q->whereNull('outlet_id'))->when($key, fn ($q) => $q->whereKeyNot($key->getKey()))->exists() && throw new BookException('key_there', ['name' => $item->name], 'unit_id');
            $key === null && $all()->count() >= BookSettings::get('keys_max') && throw new BookException('keys_many', ['n' => \App\Support\Display::number(BookSettings::get('keys_max'))]);

            $new = $key === null;
            $key ??= (new SmallKey)->forceFill(['business_id' => $b->getKey(), 'created_by' => $userId]);
            $key->forceFill([
                'item_id' => $item->getKey(), 'unit_id' => $data['unit_id'], 'outlet_id' => $outlet, 'label' => ($data['label'] ?? null) ?: null, 'loose' => $loose,
                'colour' => in_array($data['colour'] ?? null, SmallKey::COLOURS, true) ? $data['colour'] : 'gray', 'place' => ($data['place'] ?? null) ?: (int) $all()->max('place') + 1,
            ])->save();
            $key->setRelation('item', $item);
            Audit::record('commerce.book_shop.key.'.($new ? 'created' : 'updated'), $key, summary: (string) __('small_keys.audit.'.($new ? 'created' : 'updated'), ['name' => $key->words()], 'bn'), business: $b);

            return $key;
        });
    }

    /** The key for what is not worth a good of its own: a service without a price, the person at the counter types the sum. Once. */
    public static function loose(Business $b, ?string $userId): SmallKey
    {
        return DB::transaction(function () use ($b, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();

            if (($there = SmallKey::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('loose', true)->with('item')->first()) !== null) {
                return $there;
            }

            $name = (string) __('small_keys.loose.name', [], 'bn');
            $unit = (string) Unit::query()->where('key', 'piece')->value('id');
            $item = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_type', 'service')->where('status', Item::ACTIVE)->where('base_unit_id', $unit)->where('name', $name)->first()
                ?? ItemBook::create(['item_type' => 'service', 'track_stock' => false, 'name' => $name, 'name_en' => (string) __('small_keys.loose.name', [], 'en'), 'category_id' => BookShelf::categoryId(), 'base_unit_id' => $unit]);

            return self::save($b, null, $item, ['unit_id' => $unit, 'colour' => 'amber'], $userId);
        });
    }

    public static function remove(Business $b, SmallKey $key): void
    {
        DB::transaction(function () use ($b, $key) {
            $key->delete();
            Audit::record('commerce.book_shop.key.removed', $key, summary: (string) __('small_keys.audit.removed', ['name' => $key->words()], 'bn'), business: $b);
        });
    }

    /** All keys of a shop in their order. @return Collection<int, SmallKey> */
    public static function all(Business $b): Collection
    {
        return SmallKey::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with(['item.baseUnit', 'item.packUnit', 'unit', 'outlet'])->orderBy('place')->orderBy('created_at')->orderBy('id')->get();
    }

    /**
     * The keys one counter shows, for its page and its catalogue (Pos): goods
     * in use only, by what they are.
     *
     * @return list<array{item_id: string, unit_id: string, label: string, unit: string, colour: string, group: string, loose: bool}>
     */
    public static function forCounter(Business $b, Outlet $outlet): array
    {
        if (! ModuleSwitch::on($b, 'M66')) {
            return [];
        }

        $keys = SmallKey::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where(fn ($q) => $q->whereNull('outlet_id')->orWhere('outlet_id', $outlet->getKey()))
            ->with(['item.baseUnit', 'unit'])->orderBy('place')->orderBy('created_at')->orderBy('id')->get()->filter(fn (SmallKey $k) => $k->item?->status === Item::ACTIVE);
        $kinds = BookShelf::of($b, $keys->pluck('item_id')->unique()->values()->all());
        $en = app()->getLocale() === 'en';

        return $keys->map(fn (SmallKey $k) => [
            'item_id' => (string) $k->item_id, 'unit_id' => (string) $k->unit_id, 'label' => $k->label ?? (string) (($en ? $k->item->name_en : null) ?: $k->item->name), 'unit' => (string) $k->unit_id === (string) $k->item->base_unit_id ? '' : (string) ($en ? $k->unit?->name_en : $k->unit?->name_bn),
            'colour' => $k->colour, 'group' => $k->loose ? 'loose' : ($kinds->get((string) $k->item_id)?->kind ?? 'other'), 'loose' => $k->loose,
        ])->values()->all();
    }
}
