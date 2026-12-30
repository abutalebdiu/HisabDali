<?php

namespace App\Modules\DishUses\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\RestMenu\Models\RestDishSize;
use App\Modules\RestMenu\Support\Menu;
use App\Modules\RestMenu\Support\MenuSettings;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M82.03 What food was sold without its raw material going out of the stock: because the stock had none, or because there is no recipe. Added by hand (batch 46). */
final class WaitList
{
    /** By material. @return Collection<int, object{item: Item, qty: string, sales: int, since: string, why: string, held: int}> */
    public static function materials(Business $b): Collection
    {
        $rows = DB::table('rest_use_lines as l')->join('rest_uses as u', 'u.id', '=', 'l.use_id')->where('l.business_id', $b->getKey())->where('l.state', 'wait')->groupBy('l.item_id')
            ->selectRaw("l.item_id, sum(l.qty_base) as qty, count(distinct l.use_id) as sales, min(u.day) as since, max(case when l.why = 'recipe' then 'recipe' when l.why = 'lot' then 'lot' when l.why = 'books' then 'books' else 'stock' end) as why")->get();
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', $rows->pluck('item_id'))->with(['baseUnit', 'packUnit', 'stockCost'])->get()->keyBy(fn (Item $i) => (string) $i->getKey());

        return $rows->filter(fn ($r) => $items->has((string) $r->item_id))->map(fn ($r) => (object) ['item' => $items[(string) $r->item_id], 'qty' => (string) $r->qty, 'sales' => (int) $r->sales, 'since' => (string) $r->since, 'why' => (string) $r->why, 'held' => Num::parse((string) $items[(string) $r->item_id]->stockQty(), Num::QTY)])->sortBy(fn ($r) => mb_strtolower((string) $r->item->name))->values();
    }

    /** Lines that wait, for a button or a first look. */
    public static function count(Business $b): int
    {
        return DB::table('rest_use_lines')->where('business_id', $b->getKey())->where('state', 'wait')->distinct()->count('item_id');
    }

    /** Cooked dishes sold in the last days that have no recipe now, most sold first. @return Collection<int, array{size: RestDishSize, plates: int}> plates in thousandths, all sizes of a dish together */
    public static function withoutRecipe(Business $b): Collection
    {
        $from = CarbonImmutable::parse(Menu::today())->subDays((int) MenuSettings::get('without_days'))->toDateString();
        $rows = DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->join('rest_dish_sizes as z', 'z.item_id', '=', 'l.item_id')->join('rest_dishes as d', 'd.id', '=', 'z.dish_id')
            ->where('v.business_id', $b->getKey())->where('v.voucher_type', 'sale')->where('v.status', 'posted')->where('v.voucher_date', '>=', $from)->where('d.kind', 'cooked')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bake_recipes as r')->join('rest_dish_sizes as z2', 'z2.item_id', '=', 'r.item_id')->whereColumn('z2.dish_id', 'd.id')->where('r.state', 'used'))
            ->groupBy('d.id')->selectRaw('d.id, sum(l.qty_base) as plates')->orderByDesc('plates')->limit(100)->pluck('plates', 'id');
        $sizes = RestDishSize::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('dish_id', $rows->keys())->with('dish')->orderBy('sort')->get()->unique('dish_id')->keyBy(fn (RestDishSize $s) => (string) $s->dish_id);

        return $rows->map(fn ($plates, $id) => ['size' => $sizes[(string) $id], 'plates' => Num::parse((string) $plates, Num::QTY)])->values();
    }
}
