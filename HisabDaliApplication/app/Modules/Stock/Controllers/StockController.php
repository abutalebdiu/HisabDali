<?php

namespace App\Modules\Stock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ConProjects\Support\OwnSites;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Models\StockBalance;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Stock\Support\StockView;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * M09.02 Stock pages: what each store holds (list by store, with value,
 * shortages and days in the field) and one item's stock card with the
 * running balance (FR-M09.02-05). Written by hand (batch 3).
 */
class StockController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        Stores::ensureDefault($business);
        $storeId = (string) $request->query('store', '');
        $search = trim((string) $request->query('q', ''));
        $shortOnly = $request->boolean('short');

        $stores = OwnSites::stores(StockLocation::query()->active(), (string) $business->id)->pickerOrder()->get();
        $store = $storeId !== '' ? OwnSites::stores(StockLocation::query(), (string) $business->id)->find($storeId) : null;

        $balances = StockBalance::query()
            ->where('qty_base', '!=', 0)
            ->when($store, fn ($q) => $q->where('stock_location_id', $store->id))
            ->tap($this->ownSites($business))
            ->when($shortOnly, fn ($q) => $q->where('qty_base', '<', 0))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
                $q->whereIn('item_id', Item::query()->whereRaw('lower(name) like ?', [$like])->select('id'));
            })
            ->with(['item.baseUnit', 'item.packUnit', 'store'])
            ->get();

        $rows = collect(StockView::rows($business, $balances))
            ->sortBy([fn ($a, $b) => strcmp($a['item']->name, $b['item']->name), fn ($a, $b) => ($b['store']?->is_default <=> $a['store']?->is_default)])
            ->groupBy(fn ($r) => $r['item']->id);

        $totals = [
            'value' => $store
                ? array_sum(StockView::storeValues($business, [$store->id]))
                : (int) DB::table('item_costs')->where('business_id', $business->id)->sum('value_paisa'),
            'items' => $rows->count(),
            'short' => StockBalance::query()->where('qty_base', '<', 0)->when($store, fn ($q) => $q->where('stock_location_id', $store->id))->count(),
        ];

        return view('stock::stock.index', compact('stores', 'store', 'rows', 'totals', 'search', 'shortOnly'));
    }

    /** One item's movements, newest first, with what was left after each (FR-M09.02-05). */
    public function card(Request $request, Item $item): View
    {
        $business = CurrentBusiness::get();
        $storeId = (string) $request->query('store', '');
        $store = $storeId !== '' ? OwnSites::stores(StockLocation::query(), (string) $business->id)->find($storeId) : null;

        $movements = StockMovement::query()
            ->where('item_id', $item->id)
            ->when($store, fn ($q) => $q->where('stock_location_id', $store->id))
            ->tap($this->ownSites($business))
            ->with(['store', 'unit'])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) \App\Modules\Stock\Support\StockSettings::get('card_per_page'))
            ->withQueryString();

        $balances = StockBalance::query()->where('item_id', $item->id)->where('qty_base', '!=', 0)->tap($this->ownSites($business))->with('store')->get();
        $byStore = StockView::rows($business, $balances->each(fn ($b) => $b->setRelation('item', $item)));
        $cost = DB::table('item_costs')->where('item_id', $item->id)->first();
        $stores = OwnSites::stores(StockLocation::query(), (string) $business->id)->pickerOrder()->get();

        return view('stock::stock.card', [
            'item' => $item,
            'store' => $store,
            'stores' => $stores,
            'movements' => $movements,
            'byStore' => $byStore,
            'cost' => $cost,
            'onHandText' => StockQty::text($item, $cost?->qty_on_hand ?? '0', $business),
            'papers' => $this->papers($movements->getCollection()),
        ]);
    }

    /** Batch 29 (M45.01): who sees only the own sites of a contractor does not see what lies on the others. */
    private function ownSites(\App\Models\Business $business): \Closure
    {
        return fn ($q) => $q->when(OwnSites::only((string) $business->id), fn ($q) => $q->whereIn('stock_location_id', OwnSites::stores(StockLocation::query(), (string) $business->id)->select('id')));
    }

    /** Link targets for the movements' sources: [source_type|source_id => [label, url]]. */
    private function papers($movements): array
    {
        $out = [];
        $entryIds = $movements->where('source_type', (new \App\Modules\Stock\Models\StockEntry)->getMorphClass())->pluck('source_id')->unique()->all();

        foreach (\App\Modules\Stock\Models\StockEntry::query()->whereIn('id', $entryIds)->get(['id', 'number']) as $e) {
            $out[$e->getMorphClass().'|'.$e->id] = [$e->number, route('panel.stock.paper', $e)];
        }

        $harvestClass = 'App\\Modules\\Harvests\\Models\\Harvest';
        if (class_exists($harvestClass)) {
            $type = (new $harvestClass)->getMorphClass();
            $ids = $movements->where('source_type', $type)->pluck('source_id')->unique()->all();
            foreach ($harvestClass::query()->whereIn('id', $ids)->get(['id', 'number']) as $h) {
                $out[$type.'|'.$h->id] = [$h->number, route('panel.harvests.show', $h)];
            }
        }

        // Batch 28 (M45.04): goods carried to and from the sites of a contractor.
        $slip = \App\Modules\ConMaterials\Models\ConMaterialPaper::class;
        foreach ($slip::query()->whereIn('id', $movements->where('source_type', (new $slip)->getMorphClass())->pluck('source_id')->unique()->all())->get() as $p) {
            $out[$p->getMorphClass().'|'.$p->id] = [$p->number(), route('panel.con_materials.papers.show', $p)];
        }

        return $out;
    }
}
