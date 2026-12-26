<?php

namespace App\Modules\ClothGoods\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\ClothGoods\Models\ClothGood;
use App\Modules\ClothGoods\Requests\ClothQtyRequest;
use App\Modules\ClothGoods\Support\ClothBook;
use App\Modules\ClothGoods\Support\ClothException;
use App\Modules\ClothGoods\Support\ClothReport;
use App\Modules\ClothGoods\Support\ClothSettings;
use App\Modules\ClothGoods\Support\ClothSold;
use App\Modules\Purchases\Support\PurchaseSettings;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M62.01 Goods that came and what is there already, typed in the grid; what was sold; the way to change a size. Added by hand (batch 37). */
class ClothStockController extends Controller
{
    use ClothRefuses;

    public function arrived(string $good): View
    {
        $row = ClothBook::find(CurrentBusiness::get(), $good);

        return view('cloth_goods::cloth_goods.quantities', ['good' => $row, 'variants' => ClothBook::variants($row)->filter(fn ($v) => $v->active())->values(), 'opening' => false, 'stores' => []]);
    }

    /** The common purchase form opens with these lines; supplier, money and discount are written there. Nothing is saved here. */
    public function toPurchase(ClothQtyRequest $request, string $good): RedirectResponse
    {
        return $this->doing(function () use ($request, $good) {
            $row = ClothBook::find(CurrentBusiness::get(), $good);
            $qty = $request->quantities();
            $lines = [];

            foreach (ClothBook::variants($row) as $v) {
                isset($qty[(string) $v->getKey()]) && $v->active() && $lines[] = ['item_id' => (string) $v->item_id, 'unit_id' => (string) $row->unit_id, 'qty' => $qty[(string) $v->getKey()], 'rate' => (string) ($request->validated('rate') ?? $v->item->buy_price ?? '')];
            }

            $lines !== [] || throw new ClothException('nothing');
            count($lines) <= ($most = (int) PurchaseSettings::get('max_lines')) || throw new ClothException('lines', ['n' => Display::number($most)]);

            return redirect()->route('panel.purchases.create')->withInput(['lines' => $lines])->with('success', __('cloth_goods.arrived.next'));
        });
    }

    public function opening(string $good): View
    {
        $business = CurrentBusiness::get();
        $row = ClothBook::find($business, $good);
        $fresh = ClothBook::fresh($row);

        return view('cloth_goods::cloth_goods.quantities', ['good' => $row, 'variants' => ClothBook::variants($row)->filter(fn ($v) => $v->active() && $fresh->contains((string) $v->item_id))->values(), 'opening' => true, 'stores' => Stores::options($business)]);
    }

    public function storeOpening(ClothQtyRequest $request, string $good): RedirectResponse
    {
        return $this->doing(function () use ($request, $good) {
            $business = CurrentBusiness::get();
            $row = ClothBook::find($business, $good);
            $n = ClothBook::opening($business, $row, $request->quantities(), (string) $request->validated('rate'), (string) $request->validated('day'), (string) ($request->validated('store_id') ?? Stores::ensureDefault($business)->id), (string) $request->user()->getKey());

            return redirect()->route('panel.cloth_goods.show', $row)->with('success', __('cloth_goods.opening.done', ['n' => Display::number($n)]));
        });
    }

    public function sold(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $names = ClothGood::query()->orderByRaw('lower(name)')->pluck('name', 'id')->all();
        $goodId = is_string($request->query('good')) && isset($names[$request->query('good')]) ? $request->query('good') : null;
        $sold = ClothSold::of($business, $period, $goodId);

        if (is_string($format = $request->query('export')) && $format !== '') {
            return ClothReport::sold($business, $request->user(), $period, $sold, $goodId === null ? [] : [__('cloth_goods.singular') => $names[$goodId]], $format);
        }

        return view('cloth_goods::cloth_goods.sold', [
            'period' => $period, 'names' => $names, 'goodId' => $goodId, 'sold' => $sold, 'again' => ClothSold::again($sold['rows'])->take(50), 'slow' => ClothSold::slow($business, $goodId)->take(50), 'slowDays' => ClothSettings::slowDays(),
            'formats' => ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(ClothReport::SOLD)),
        ]);
    }

    /** Another size: the common return page of the memo opens, then a new sale. */
    public function exchange(Request $request): RedirectResponse
    {
        $number = is_string($request->query('memo')) ? trim((string) BanglaInput::digits($request->query('memo'))) : '';
        // The whole number, or the last digits as people say them.
        $sales = $number === '' ? collect() : Voucher::query()->ofType('sale')->posted()->where(fn ($q) => $q->whereRaw('lower(number) = ?', [mb_strtolower($number)])->when(ctype_digit($number) && ltrim($number, '0') !== '', fn ($w) => $w->orWhereRaw('number ~ ?', ['[^0-9]0*'.ltrim($number, '0').'$'])))->orderByDesc('voucher_date')->orderByDesc('created_at')->limit(2)->get();

        if ($sales->count() !== 1) {
            return redirect()->back(fallback: route('panel.cloth_goods.index'))->withInput(['memo' => Str::limit($number, 40, '')])->with('error', __($sales->isEmpty() ? 'cloth_goods.exchange.none' : 'cloth_goods.exchange.many'));
        }

        return redirect()->route('panel.sale_returns.create', ['sale' => $sales[0]->getKey()]);
    }
}
