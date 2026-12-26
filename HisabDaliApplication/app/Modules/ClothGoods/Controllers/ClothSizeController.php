<?php

namespace App\Modules\ClothGoods\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ClothGoods\Requests\MoreSizesRequest;
use App\Modules\ClothGoods\Requests\TieClothRequest;
use App\Modules\ClothGoods\Support\ClothBook;
use App\Modules\ClothGoods\Support\ClothGrid;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M62.01 Sizes, colours and designs of one good: more of them, an old item tied to it, one taken out of use, barcode numbers. Added by hand (batch 37). */
class ClothSizeController extends Controller
{
    use ClothRefuses;

    public function more(string $good): View
    {
        $row = ClothBook::find(CurrentBusiness::get(), $good);
        $variants = ClothBook::variants($row);

        return view('cloth_goods::cloth_goods.sizes', [
            'good' => $row, 'have' => $variants->filter(fn ($v) => $v->active())->map(fn ($v) => ClothGrid::key($v->size, $v->colour, $v->design))->values()->all(),
            'start' => ['sizes' => ClothGrid::sorted($variants->pluck('size')->filter()->unique()->values()->all()), 'colours' => $variants->pluck('colour')->filter()->unique()->implode(', '), 'designs' => $variants->pluck('design')->filter()->unique()->implode(', ')],
        ]);
    }

    public function storeMore(MoreSizesRequest $request, string $good): RedirectResponse
    {
        if ($request->mustShow()) {
            return back()->withInput()->with('cloth_grid', true);
        }

        return $this->doing(function () use ($request, $good) {
            $business = CurrentBusiness::get();
            $n = ClothBook::add($business, $row = ClothBook::find($business, $good), $request->cells(), $request->extra());

            return $n === 0
                ? back()->withInput()->with('cloth_grid', true)->withErrors(['take' => __('cloth_goods.errors.take')])
                : redirect()->route('panel.cloth_goods.show', $row)->with('success', __('cloth_goods.sizes.done', ['n' => Display::number($n)]));
        });
    }

    public function tie(string $good): View
    {
        $business = CurrentBusiness::get();
        $row = ClothBook::find($business, $good);

        return view('cloth_goods::cloth_goods.tie', ['good' => $row, 'items' => ClothBook::others($business)->where('base_unit_id', $row->unit_id)->limit(1000)->pluck('name', 'id')->all()]);
    }

    public function storeTie(TieClothRequest $request, string $good): RedirectResponse
    {
        return $this->doing(function () use ($request, $good) {
            $business = CurrentBusiness::get();
            $row = ClothBook::find($business, $good);
            $variant = ClothBook::tie($business, $row, (string) $request->validated('item_id'), $request->cell());

            return redirect()->route('panel.cloth_goods.tie', $row)->with('success', __('cloth_goods.tie.done', ['name' => $variant->item->name]));
        });
    }

    public function untie(string $variant): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $row = ClothBook::variant($business, $variant);
        ClothBook::untie($business, $row);

        return redirect()->route('panel.cloth_goods.show', $row->cloth_good_id)->with('success', __('cloth_goods.untied', ['name' => $row->item->name]));
    }

    public function archive(string $variant): RedirectResponse
    {
        return $this->doing(function () use ($variant) {
            $business = CurrentBusiness::get();
            ClothBook::archive($business, $row = ClothBook::variant($business, $variant));

            return redirect()->route('panel.cloth_goods.show', $row->cloth_good_id)->with('success', __('cloth_goods.archived', ['name' => $row->item->name]));
        });
    }

    public function restore(string $variant): RedirectResponse
    {
        return $this->doing(function () use ($variant) {
            $business = CurrentBusiness::get();
            ClothBook::restore($business, $row = ClothBook::variant($business, $variant));

            return redirect()->route('panel.cloth_goods.show', $row->cloth_good_id)->with('success', __('cloth_goods.restored', ['name' => $row->item->name]));
        });
    }

    public function codes(string $good): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $n = ClothBook::codes($business, $row = ClothBook::find($business, $good));

        return redirect()->route('panel.cloth_goods.show', $row)->with('success', __('cloth_goods.labels.done', ['n' => Display::number($n)]));
    }
}
