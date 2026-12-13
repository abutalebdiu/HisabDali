<?php

namespace App\Modules\Stock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Requests\StockMoveRequest;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * M09.02 Change stock (PG stock movement): transfer, found more, found
 * less, damaged or count, one item at a time. Written by hand (batch 3).
 */
class StockMoveController extends Controller
{
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $kind = in_array($request->query('kind'), StockEntry::KINDS, true) ? $request->query('kind') : 'transfer';
        $items = OpeningStockController::itemChoices($business);

        // On hand per item and store, for the "now holds" hint and the count preview.
        $onHand = [];
        foreach (DB::table('stock_balances')->where('business_id', $business->id)->get() as $b) {
            $onHand[$b->item_id][$b->stock_location_id] = (string) $b->qty_base;
        }

        return view('stock::move.create', [
            'kind' => $kind,
            'items' => $items,
            'stores' => Stores::options($business),
            'defaultStore' => (string) ($request->query('store') ?: Stores::ensureDefault($business)->id),
            'preset' => (string) $request->query('item', ''),
            'onHand' => $onHand,
        ]);
    }

    public function store(StockMoveRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $data = $request->validated();
        $data['date'] = $data['entry_date'];

        try {
            $entry = Adjustments::create($business, $data['kind'], $data);
        } catch (StockException $e) {
            $field = match ($e->reason) {
                StockException::COST_REQUIRED => 'rate',
                StockException::SAME_STORE, StockException::STORE_ARCHIVED => 'to_store_id',
                StockException::NO_DIFFERENCE, StockException::INSUFFICIENT_STOCK => 'qty',
                default => 'item_id',
            };

            return back()->withInput()->withErrors([$field => $e->userMessage()]);
        } catch (PostingException $e) {
            return back()->withInput()->with('error', $e->message());
        }

        $line = $entry->lines()->with('item.baseUnit', 'item.packUnit')->first();

        return redirect()->route('panel.stock.paper', $entry)->with('success', __('stock.movement.saved', [
            'kind' => __('stock.kinds.'.$entry->kind),
            'item' => $line->item->name,
            'qty' => StockQty::text($line->item, $line->qty_base, $business),
        ]));
    }
}
