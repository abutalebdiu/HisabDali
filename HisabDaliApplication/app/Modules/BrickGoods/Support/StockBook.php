<?php

namespace App\Modules\BrickGoods\Support;

use App\Models\Business;
use App\Modules\BrickGoods\Models\BrickGood;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSales\Support\SoldBricks;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M72.04 The stock by class as the pages show it: sorted in the season, in the store now, sold in the season. Everything is read from the sortings, the stock and the sales. Added by hand (batch 43). */
final class StockBook
{
    /**
     * @param  Collection<string, BrickGood>  $classes
     * @return array<string, array{sorted: int, left: int, sold: int, worth: int}> by id of the class; pieces, and worth in paisa
     */
    public static function rows(Business $b, Collection $classes, ?BrickSeason $season): array
    {
        $sorted = $season === null ? [] : DB::table('brick_sorting_lines as l')->join('brick_sortings as s', 's.id', '=', 'l.sorting_id')->where('s.season_id', $season->getKey())->whereNull('s.undone_at')->groupBy('l.brick_good_id')->selectRaw('l.brick_good_id as id, sum(l.qty) as qty')->pluck('qty', 'id')->all();
        $sold = $season === null ? [] : SoldBricks::byItem($b, $season->starts_on->toDateString(), $season->closed_on?->toDateString());

        return $classes->map(fn (BrickGood $g, string $id) => [
            'sorted' => (int) ($sorted[$id] ?? 0), 'left' => intdiv(Num::parse(number_format($g->item->stockQty(), 3, '.', ''), Num::QTY), 1000), 'sold' => (int) ($sold[(string) $g->item_id] ?? 0), 'worth' => (int) ($g->item->stockCost?->value_paisa ?? 0),
        ])->all();
    }
}
