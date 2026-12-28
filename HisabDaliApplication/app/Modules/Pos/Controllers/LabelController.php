<?php

namespace App\Modules\Pos\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Items\Models\Item;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Pos\Requests\LabelRequest;
use App\Modules\Pos\Support\Code128;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Pos\Support\PosPrices;
use App\Modules\Pos\Support\PosSettings;
use App\Modules\PriceLists\Support\PriceBook;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * M14.02 Barcode labels: pick items and copies, then a print page of
 * labels (business name, item name, price, Code 128 barcode of the item
 * code, the code in text) on an A4 sheet or a label roll. The barcode is
 * drawn as SVG by Code128 (no package). Only items with a code can be
 * printed; the code is the barcode the counter scans. Written by hand
 * (batch 9). Every route needs module M14 on.
 */
class LabelController extends Controller
{
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $userId = (string) Auth::id();

        $items = Item::query()->where('status', Item::ACTIVE)->whereNotNull('code')->where('code', '!=', '')
            ->orderBy('name')->get(['id', 'name', 'code'])
            ->filter(fn (Item $i) => Code128::supports((string) $i->code))
            ->mapWithKeys(fn (Item $i) => [(string) $i->id => $i->name.' · '.$i->code])->all();

        $preset = array_values(array_filter((array) $request->query('item', []), fn ($id) => is_string($id) && isset($items[$id])));
        // Batch 39 (M66.02): goods with how many labels of each (copies[item] = number), from the list of small goods.
        $copies = array_map(intval(...), array_filter((array) $request->query('copies', []), fn ($n, $id) => is_string($n) && isset($items[$id]) && (int) $n > 0, ARRAY_FILTER_USE_BOTH));
        $preset = array_values(array_unique([...$preset, ...array_map(strval(...), array_keys($copies))]));
        $outlets = PosOutlets::forUser($business, $userId);
        $last = PosOutlets::last($business, $userId);

        return view('pos::labels.create', [
            'items' => $items,
            'preset' => $preset,
            'copies' => $copies,
            'withoutCode' => Item::query()->where('status', Item::ACTIVE)->where(fn ($q) => $q->whereNull('code')->orWhere('code', ''))->count(),
            'outlets' => $outlets->mapWithKeys(fn (Outlet $o) => [(string) $o->id => $o->name])->all(),
            'outletId' => $last?->id ? (string) $last->id : (string) ($outlets->first()?->id ?? ''),
            'rows' => max((int) PosSettings::get('labels.rows'), count($preset)),
            'layouts' => (array) PosSettings::get('labels.layouts'),
            'kinds' => PosSettings::kinds(),
        ]);
    }

    public function print(LabelRequest $request): View
    {
        $business = CurrentBusiness::get();
        $v = $request->validated();
        $kind = $v['kind'] ?? 'retail';
        $showPrice = (bool) ($v['show_price'] ?? false);
        $today = PosSettings::today();

        $outlet = filled($v['outlet_id'] ?? null) ? Outlet::query()->find($v['outlet_id']) : null;
        if ($outlet && ! PosOutlets::maySell($business, $outlet, (string) Auth::id())) {
            $outlet = null;
        }

        $items = Item::query()->whereIn('id', array_column($v['items'], 'item_id'))->get()->keyBy(fn (Item $i) => (string) $i->id);
        $labels = [];
        $skipped = [];
        $module = (float) PosSettings::get('labels.module_px');
        $height = (int) PosSettings::get('labels.bar_height');

        foreach ($v['items'] as $row) {
            $item = $items->get((string) $row['item_id']);

            if (! $item) {
                continue;
            }

            $code = (string) $item->code;
            if (! Code128::supports($code)) {
                $skipped[] = $item->name;

                continue;
            }

            $price = null;
            if ($showPrice) {
                $found = $outlet
                    ? PosPrices::rate($business, $outlet, (string) $item->id, (string) $item->base_unit_id, null, $kind, $today)
                    : (PriceBook::rate($business, (string) $item->id, (string) $item->base_unit_id, null, $today, null, $kind)
                        ?? PosPrices::itemPrice($business, (string) $item->id, (string) $item->base_unit_id, $today));
                $price = $found['rate_paisa'] ?? null;
            }

            $svg = Code128::svg($code, $module, $height);
            for ($c = 0; $c < (int) $row['copies']; $c++) {
                $labels[] = ['name' => (string) $item->name, 'code' => $code, 'price' => $price, 'unit' => $item->unitSymbol(), 'svg' => $svg];
            }
        }

        Audit::record('commerce.pos.label.printed', null,
            summary: __('pos.labels.audit', ['count' => count($labels)], 'bn'),
            meta: ['items' => count($v['items']), 'labels' => count($labels), 'layout' => $v['layout'] ?? null],
            business: $business);

        return view('pos::labels.print', [
            'business' => $business,
            'labels' => $labels,
            'skipped' => $skipped,
            'layout' => $v['layout'] ?? (string) PosSettings::get('labels.default_layout'),
            'width' => (int) PosSettings::get('labels.width_mm'),
            'height' => (int) PosSettings::get('labels.height_mm'),
            'showBusiness' => (bool) PosSettings::get('labels.show_business'),
        ]);
    }
}
