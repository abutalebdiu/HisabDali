<?php

namespace App\Modules\Serials\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Serials\Requests\NumbersRequest;
use App\Modules\Serials\Support\Missing;
use App\Modules\Serials\Support\SerialBook;
use App\Modules\Serials\Support\Serials;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M63.01 Writing the numbers: of a purchase by good, of what stands in the
 * shop already, of a sale that went out without them; and which piece came
 * back with a return that did not say. Written by hand (batch 38).
 */
class SerialPaperController extends Controller
{
    use SerialRefuses;

    public function purchase(string $purchase): View
    {
        $paper = $this->paper($purchase, 'purchase');

        return view('serials::serials.purchase', ['purchase' => $paper, 'rows' => Missing::ofPurchase($paper), 'units' => SerialUnit::query()->where('purchase_voucher_id', $paper->getKey())->where('state', '!=', SerialUnit::DROPPED)->orderBy('created_at')->orderBy('number')->get()->groupBy('item_id')]);
    }

    public function savePurchase(NumbersRequest $request, string $purchase, string $item): RedirectResponse
    {
        return $this->doing(function () use ($request, $purchase, $item) {
            $paper = $this->paper($purchase, 'purchase');
            $good = $this->good($item);
            $n = Serials::add(CurrentBusiness::get(), $good->item, $request->rows($good), $paper, (string) $request->user()->getKey())->count();

            return redirect()->route('panel.serials.purchase', $purchase)->with('success', __('serials.saved', ['n' => Display::number($n), 'name' => $good->item->name]));
        });
    }

    public function opening(string $item): View
    {
        $good = $this->good($item);

        return view('serials::serials.opening', ['good' => $good, 'missing' => Missing::inStock(CurrentBusiness::get(), $item)]);
    }

    public function saveOpening(NumbersRequest $request, string $item): RedirectResponse
    {
        return $this->doing(function () use ($request, $item) {
            $good = $this->good($item);
            $n = Serials::add(CurrentBusiness::get(), $good->item, $request->rows($good), null, (string) $request->user()->getKey())->count();

            return redirect()->route('panel.serials.opening', $item)->with('success', __('serials.saved', ['n' => Display::number($n), 'name' => $good->item->name]));
        });
    }

    public function sale(string $sale): View
    {
        $paper = $this->paper($sale, 'sale');
        $lines = Missing::ofSale($paper);

        return view('serials::serials.sale', ['sale' => $paper, 'lines' => $lines, 'backs' => SerialBook::backOpen($paper),
            'stock' => SerialUnit::query()->where('state', SerialUnit::IN_STOCK)->whereIn('item_id', array_map(fn (array $r) => $r['line']->item_id, $lines))->orderBy('created_at')->orderBy('number')->limit(300)->get()->groupBy('item_id')]);
    }

    public function saveSale(NumbersRequest $request, string $sale, string $line): RedirectResponse
    {
        return $this->doing(function () use ($request, $sale, $line) {
            $paper = $this->paper($sale, 'sale');
            $row = VoucherLine::query()->where('voucher_id', $paper->getKey())->where('line_kind', VoucherLine::ITEM)->findOrFail($line);
            $n = SerialBook::tie(CurrentBusiness::get(), $paper, $row, $request->rows($this->good((string) $row->item_id)), (string) $request->user()->getKey());

            return redirect()->route('panel.sales.show', $sale)->with('success', __('serials.tied', ['n' => Display::number($n)]));
        });
    }

    public function saveBack(Request $request, string $sale, string $line): RedirectResponse
    {
        $ids = $request->validate(['serials' => ['required', 'array', 'max:500'], 'serials.*' => ['uuid']], ['serials.required' => __('serials.errors.tick')])['serials'];

        return $this->doing(function () use ($ids, $sale, $line) {
            $paper = $this->paper($sale, 'sale');
            SerialBook::cameBack(CurrentBusiness::get(), $paper, VoucherLine::query()->where('voucher_id', $paper->getKey())->findOrFail($line), $ids);

            return redirect()->route('panel.sales.show', $sale)->with('success', __('serials.back_done'));
        });
    }

    private function paper(string $id, string $type): Voucher
    {
        return Voucher::query()->where('voucher_type', $type)->findOrFail($id);
    }

    private function good(string $itemId): PhoneGood
    {
        return PhoneGood::query()->where('item_id', $itemId)->where('number_kind', '!=', 'none')->with('item')->firstOrFail();
    }
}
