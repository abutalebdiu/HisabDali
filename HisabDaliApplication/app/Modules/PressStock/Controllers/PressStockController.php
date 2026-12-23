<?php

namespace App\Modules\PressStock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PressRates\Models\PressPaper;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressStock\Models\PressGood;
use App\Modules\PressStock\Requests\GoodRequest;
use App\Modules\PressStock\Requests\PaperItemRequest;
use App\Modules\PressStock\Support\PaperStock;
use App\Modules\PressStock\Support\PressGoods;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use App\Support\Fields\CustomFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M46.04 Paper and ink of a press: what is there and what is short, making the items, prices of papers after the last purchase. Added by hand (batch 29). */
class PressStockController extends Controller
{
    use RefusesPaper;

    public function index(): View
    {
        $business = CurrentBusiness::get();
        $needs = PaperStock::needs($business);
        $on = CustomFields::modulesOn($business);

        return view('press_stock::index', [
            'rows' => PaperStock::rows($business), 'papers' => PaperStock::withoutItem($business), 'needs' => $needs['papers'], 'sees' => PaperStock::seesValue(), 'ream' => (int) PressSettings::get('ream'),
            'makes' => Access::allows('core.inventory.item.create'), 'buys' => in_array('M11', $on, true) && Access::allows('core.purchase.purchase.create'), 'stocks' => in_array('M09', $on, true),
        ]);
    }

    /** Ink, plates, chemicals. */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $kind = old('kind', $request->query('kind'));
        $kind = in_array($kind, PressGood::KINDS, true) ? (string) $kind : 'ink';
        $samples = (array) (((array) PressSettings::get('goods_samples'))[$kind] ?? []);

        return view('press_stock::good', ['kind' => $kind, 'names' => (array) ($samples[app()->getLocale() === 'en' ? 'en' : 'bn'] ?? []), 'unit' => (string) ($samples['unit'] ?? 'piece'), 'units' => (array) PressSettings::get('goods_units'), 'others' => PressGoods::others($business)]);
    }

    public function store(GoodRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $item = PressGoods::add(CurrentBusiness::get(), $request->validated());

            return redirect()->route('panel.press_stock.index')->with('success', __('press_stock.done.good', ['name' => $item->name]));
        });
    }

    /** The item of a paper, with one press. */
    public function paper(PaperItemRequest $request): RedirectResponse
    {
        $paper = PressPaper::query()->findOrFail($request->validated('paper_id'));

        return $this->trying(function () use ($request, $paper) {
            $low = $request->validated('low');
            $item = PressGoods::ofPaper(CurrentBusiness::get(), $paper, (int) $request->validated('ream'), $low === null ? null : (int) $low);

            return redirect()->route('panel.press_stock.index')->with('success', __('press_stock.done.paper', ['name' => $item->name]));
        });
    }

    public function prices(): View
    {
        return view('press_stock::prices', ['rows' => PressGoods::prices(CurrentBusiness::get())]);
    }

    public function takePrices(Request $request): RedirectResponse
    {
        $picked = array_filter((array) $request->input('papers'), is_string(...));
        $seen = array_filter((array) $request->input('new'), fn ($v) => is_string($v) && ctype_digit($v) && strlen($v) < 16);

        return $this->trying(function () use ($picked, $seen) {
            $n = PressGoods::takePrices(CurrentBusiness::get(), array_map(intval(...), array_intersect_key($seen, array_flip($picked))));

            return redirect()->route('panel.press_stock.index')->with('success', __('press_stock.done.prices', ['n' => Display::number($n)]));
        });
    }
}
