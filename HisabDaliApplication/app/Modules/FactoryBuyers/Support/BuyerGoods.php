<?php

namespace App\Modules\FactoryBuyers\Support;

use App\Models\Business;
use App\Modules\FactoryGoods\Models\FactoryGood;
use App\Modules\Items\Models\Item;
use Illuminate\Support\Collection;

/** M70.05 What a factory sells to order: what it makes for sale first, then its parts and other goods; never raw materials or packing. Added by hand (batch 42). */
final class BuyerGoods
{
    /** @return Collection<string, Item> by id, with the base unit */
    public static function all(Business $b): Collection
    {
        $kinds = FactoryGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->get(['item_id', 'kind', 'sort'])->keyBy(fn (FactoryGood $g) => (string) $g->item_id);
        $place = fn (?FactoryGood $g) => match ($g?->kind) {
            FactoryGood::MADE => 0, FactoryGood::PART => 1, default => 2
        };

        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('item_type', '!=', 'service')
            ->whereNotIn('id', $kinds->whereIn('kind', FactoryGood::BOUGHT)->keys())->with('baseUnit')->orderBy('name')->limit((int) BuyerSettings::get('goods_max'))->get()
            ->sortBy(fn (Item $i) => [$place($g = $kinds->get((string) $i->getKey())), (int) $g?->sort, mb_strtolower((string) $i->name)])->keyBy(fn (Item $i) => (string) $i->getKey());
    }

    /** Which of these items are made here. @param list<string> $ids @return array<string, true> */
    public static function own(Business $b, array $ids): array
    {
        return $ids === [] ? [] : FactoryGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('kind', FactoryGood::OWN)->whereIn('item_id', array_values(array_unique($ids)))->pluck('item_id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
    }

    /** @param Collection<string, Item> $items @return array<string, string> id => "Bucket (pcs)" */
    public static function names(Collection $items): array
    {
        return $items->map(fn (Item $i) => $i->name.' ('.$i->unitSymbol().')')->all();
    }
}
