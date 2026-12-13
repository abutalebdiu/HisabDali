<?php

namespace App\Modules\Reports\Support\Cards;

use App\Models\Business;
use App\Models\User;
use App\Modules\Items\Models\Item;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportSettings;
use App\Support\Display;

/**
 * M23.03 Card "মজুদ কম" (FR-M23.03-09): active stock items whose quantity on
 * hand is at or below their low-stock level (low_stock_qty), by the Items
 * rule (Item::onHandSql, Item::stockState: "low" or "out"), lowest share of
 * the level first. At most dashboard.low_stock_max rows and "আরও n টি".
 * Each row reads MSG-M23.03-09. Hidden when nothing is low (empty: hide).
 * Quantities only, so the money switch changes nothing. Added by hand.
 */
final class LowStockCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $onHand = Item::onHandSql();
        $query = Item::query()->withoutGlobalScope('business')
            ->where('items.business_id', $b->getKey())
            ->where('status', Item::ACTIVE)
            ->where('track_stock', true)
            ->whereNotNull('low_stock_qty')
            ->whereRaw("{$onHand} <= items.low_stock_qty");

        $total = (clone $query)->count();
        $max = (int) ReportSettings::get('dashboard.low_stock_max');
        $items = $query->with(['baseUnit', 'stockCost'])
            ->orderByRaw("{$onHand} / NULLIF(items.low_stock_qty, 0)")
            ->orderBy('name')
            ->limit($max)
            ->get();

        $en = app()->getLocale() === 'en';
        $url = ReportAccess::holds($b, $u, 'core.inventory.item.view') && \Illuminate\Support\Facades\Route::has('panel.items.index')
            ? route('panel.items.index', ['filter' => 'low']) : null;

        $rows = $items->map(function (Item $item) use ($en) {
            $unit = $item->baseUnit ? (string) ($en ? ($item->baseUnit->symbol_en ?: $item->baseUnit->name_en) : ($item->baseUnit->symbol_bn ?: $item->baseUnit->name_bn)) : '';

            return [
                'title' => __('reports.cards.low_stock_row', [
                    'item' => $item->name,
                    'qty' => Display::quantity($item->stockQty()),
                    'level' => Display::quantity($item->low_stock_qty),
                    'unit' => $unit,
                ]),
                'sub' => $item->stockState() === 'out' ? __('reports.cards.out_of_stock') : null,
                'url' => null,
                'tone' => $item->stockState() === 'out' ? 'bad' : null,
            ];
        })->all();

        return [
            'rows' => $rows,
            'empty' => $total === 0,
            'more' => $total > count($rows) ? __('reports.cards.more', ['n' => Display::number($total - count($rows))]) : null,
            'more_url' => $url,
        ];
    }
}
