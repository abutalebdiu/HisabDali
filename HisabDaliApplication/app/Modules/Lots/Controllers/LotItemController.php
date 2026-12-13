<?php

namespace App\Modules\Lots\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Support\LotException;
use App\Modules\Lots\Support\LotService;
use App\Modules\Lots\Support\LotSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M09.03 Which items keep lots and expiry dates (FR-M09.03-01, -02). The
 * item form belongs to the Items module, so the two switches have their own
 * page here (stand-in until the item form shows them). Added by hand
 * (batch 7).
 */
class LotItemController extends Controller
{
    public function index(Request $request): View
    {
        $search = (string) $request->query('q', '');

        $items = Item::query()
            ->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')
            ->when($search !== '', fn ($q) => $q->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($search), '%_\\').'%']))
            ->with(['baseUnit'])
            ->orderBy('name')
            ->paginate((int) LotSettings::get('per_page'))
            ->withQueryString();

        return view('lots::lot_items.index', ['items' => $items, 'search' => $search]);
    }

    public function update(Request $request, Item $item): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $lots = $request->boolean('track_lots');
        $expiry = $lots && $request->boolean('track_expiry');

        try {
            $note = LotService::setTracking($business, $item, $lots, $expiry, $request->user()?->id);
        } catch (LotException $e) {
            return back()->with('error', $item->name.': '.$e->userMessage());
        }

        $message = __('lots.items.saved', ['item' => $item->name]);

        if ($note === 'tracking_started') {
            $message .= ' '.__('lots.tracking_started');
        }

        return back()->with('success', $message);
    }
}
