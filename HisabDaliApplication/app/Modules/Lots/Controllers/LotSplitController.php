<?php

namespace App\Modules\Lots\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Models\LotSplit;
use App\Modules\Lots\Requests\LotSplitRequest;
use App\Modules\Lots\Support\LotException;
use App\Modules\Lots\Support\LotSettings;
use App\Modules\Lots\Support\LotSplits;
use App\Modules\Lots\Support\LotTracker;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\StockQty;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * M08.02 Split part of a harvest lot into a new lot (FR-M08.02-10, -11)
 * and reverse a split (FR-M08.02-12). Added by hand (batch 7); the stock
 * moves go through StockService (LotSplits).
 */
class LotSplitController extends Controller
{
    public function create(Lot $lot): View|RedirectResponse
    {
        if (! $lot->isHarvestLot()) {
            return redirect()->route('panel.lots.show', $lot)->with('error', __('lots.errors.not_harvest_lot'));
        }

        $business = CurrentBusiness::get();
        $lot->load(['item.baseUnit', 'item.packUnit']);
        $balances = LotTracker::storeBalances($lot->id);
        $stores = StockLocation::query()->whereIn('id', array_keys(array_filter($balances, fn ($q) => $q > 0)))->get()
            ->mapWithKeys(fn (StockLocation $s) => [(string) $s->id => $s->label().' — '.StockQty::text($lot->item, Num::format($balances[(string) $s->id], 3), $business)])
            ->all();

        if ($stores === []) {
            return redirect()->route('panel.lots.show', $lot)->with('error', __('lots.split.nothing_left'));
        }

        $units = collect(ItemUnits::options($lot->item, $business))->map(fn ($u) => $u['label'])->all();

        return view('lots::lots.split', [
            'lot' => $lot,
            'stores' => $stores,
            'units' => $units,
            'defaultUnit' => ItemUnits::defaultUnit($lot->item, $business),
        ]);
    }

    public function store(LotSplitRequest $request, Lot $lot): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $data = $request->validated();
        $store = StockLocation::query()->findOrFail($data['stock_location_id']);

        try {
            $split = LotSplits::split($business, $lot, $store, (string) $data['qty'], (string) $data['unit_id'],
                $data['grade'] ?? null,
                isset($data['moisture_pct']) && $data['moisture_pct'] !== null ? (string) $data['moisture_pct'] : null,
                $data['notes'] ?? null,
                userId: $request->user()?->id);
        } catch (LotException $e) {
            return back()->withInput()->withErrors(['qty' => $e->userMessage()]);
        } catch (StockException $e) {
            return back()->withInput()->with('error', $e->userMessage());
        }

        $split->loadMissing(['toLot', 'item.baseUnit', 'item.packUnit']);

        return redirect()->route('panel.lots.show', $split->toLot)->with('success', __('lots.harvest.split_done', [
            'qty' => StockQty::text($split->item, $split->qty_base, $business),
            'lot_no' => $split->toLot->lot_no,
        ]));
    }

    public function reverse(Request $request, LotSplit $lotSplit): RedirectResponse
    {
        [$min, $max] = LotSettings::range('reverse_reason');
        $reason = trim((string) Validator::make($request->all(), [
            'reason' => ['required', 'string', "min:{$min}", "max:{$max}"],
        ], [], ['reason' => __('lots.split.reason')])->validate()['reason']);

        try {
            LotSplits::reverse($lotSplit, $reason, userId: $request->user()?->id);
        } catch (LotException|StockException $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('panel.lots.show', $lotSplit->lot_id)
            ->with('success', __('lots.split.reversed', ['number' => $lotSplit->number]));
    }
}
