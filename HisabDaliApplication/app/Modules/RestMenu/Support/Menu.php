<?php

namespace App\Modules\RestMenu\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\RestMenu\Models\RestDish;
use App\Modules\RestMenu\Models\RestDishSize;
use App\Modules\RestMenu\Models\RestSection;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M82.01 The menu to read, for the order page, the bill and the reports; what
 * writes it is MenuBook. A size is sold as its item: item_id, the unit is the
 * item's base unit, the price Menu::price(). Added by hand (batch 46).
 */
final class Menu
{
    /** Sizes in the order of the menu, each with dish, dish.section and item (with its unit). Five questions to the database, however long the menu. @return Collection<int, RestDishSize> */
    public static function sizes(Business $b, bool $onlyOn = true): Collection
    {
        return RestDishSize::query()->withoutGlobalScope('business')->select('rest_dish_sizes.*')
            ->join('rest_dishes as d', 'd.id', '=', 'rest_dish_sizes.dish_id')->join('rest_sections as s', 's.id', '=', 'd.section_id')->join('items as i', 'i.id', '=', 'rest_dish_sizes.item_id')
            ->where('rest_dish_sizes.business_id', $b->getKey())
            ->when($onlyOn, fn ($q) => $q->where('d.state', 'on')->where('rest_dish_sizes.in_use', true)->where('i.status', Item::ACTIVE))
            ->with(['dish.section', 'item.baseUnit'])
            ->orderBy('s.sort')->orderBy('s.name')->orderBy('s.id')->orderBy('d.sort')->orderByRaw('lower(d.name)')->orderBy('d.id')->orderBy('rest_dish_sizes.sort')->orderBy('rest_dish_sizes.created_at')->orderBy('rest_dish_sizes.id')->get();
    }

    /** The size an item of this house is, on or off the menu, or null. */
    public static function find(Business $b, string $itemId): ?RestDishSize
    {
        return Str::isUuid($itemId) ? RestDishSize::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_id', $itemId)->with(['dish.section', 'item.baseUnit'])->first() : null;
    }

    /** The item's own selling price in paisa; 0 while none was typed. */
    public static function price(RestDishSize $size): int
    {
        return $size->item?->sell_price === null ? 0 : Money::toPaisa(Num::format(Num::parse((string) $size->item->sell_price, 2), 2));
    }

    /** "আজ শেষ": over by itself the next day. */
    public static function isOut(RestDish $dish): bool
    {
        return $dish->out_on !== null && $dish->out_on->toDateString() === self::today();
    }

    /** What an order or a slip calls it: the dish, with its size where that is not the full one. */
    public static function name(RestDishSize $size): string
    {
        return $size->size === RestDishSize::FULL ? $size->dish->title() : $size->dish->title().' ('.$size->sizeWord().')';
    }

    /** @return Collection<int, RestSection> */
    public static function sections(Business $b): Collection
    {
        return RestSection::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->orderBy('sort')->orderBy('name')->orderBy('id')->get();
    }

    /** Item ids of everything on the menu, also what is off it now. @return list<string> */
    public static function itemIds(Business $b): array
    {
        return RestDishSize::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->pluck('item_id')->map(strval(...))->all();
    }

    /** " (আজ শেষ)" behind the name at the counter, which can sell it still. @return array<string, string> by item id; empty for every business without a menu */
    public static function forCounter(Business $b): array
    {
        return ! ModuleSwitch::on($b, 'M82') ? [] : DB::table('rest_dish_sizes as z')->join('rest_dishes as d', 'd.id', '=', 'z.dish_id')->where('z.business_id', $b->getKey())->where('d.out_on', self::today())
            ->pluck('z.item_id')->mapWithKeys(fn ($id) => [(string) $id => ' ('.__('rest_menu.out').')'])->all();
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
