<?php

namespace App\Modules\Items\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Items\Requests\ItemRequest;
use App\Modules\Items\Models\Item;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Stock\Support\StockBackfill;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * M04.02 / M09.01 Products and stock (PG-A31 stock list, PG-A32 product form,
 * product detail). Written in the hisab:crud style (crud/items.php in this module), then
 * hand-edited for kinds, the pack unit, prices, stock state and the opening stock.
 *
 * BN-11: stock movements (M09.02) and stores are not built yet, so the stock
 * shown is the opening stock kept on the item. Archive is allowed with stock
 * (M04.02 edge cases); there is no delete, as in the SRS.
 */
class ItemController extends Controller
{
    public const FILTERS = ['low', 'out', 'archived'];

    public const SORTS = ['name', 'stock', 'recent'];

    public function index(Request $request): View
    {
        $type = in_array($request->query('type'), Item::TYPES, true) ? $request->query('type') : null;
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? $request->query('filter') : null;
        $sort = in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : 'name';
        $category = (string) $request->query('category', '');
        $search = trim((string) $request->query('q', ''));

        $query = Item::query()->with(['category', 'baseUnit', 'packUnit'])->search($search)
            ->where('status', $filter === 'archived' ? Item::ARCHIVED : Item::ACTIVE);

        if ($type) {
            $query->where('item_type', $type);
        }
        if ($category !== '') {
            $query->where('category_id', $category);
        }
        // Added by hand (batch 3, Stock): on hand comes from item_costs once stock moves (Item::onHandSql()).
        $onHand = Item::onHandSql();
        if ($filter === 'out') {
            $query->where('track_stock', true)->whereRaw("{$onHand} <= 0");
        }
        if ($filter === 'low') {
            $query->where('track_stock', true)->whereRaw("{$onHand} > 0")
                ->whereNotNull('low_stock_qty')->whereRaw("{$onHand} <= items.low_stock_qty");
        }

        match ($sort) {
            'stock' => $query->orderByDesc('track_stock')->orderByRaw($onHand)->orderBy('name'),
            'recent' => $query->orderByDesc('updated_at'),
            default => $query->orderBy('name'),
        };

        // Totals are for all active items, not only the page (PG-A31 header).
        $active = Item::query()->where('status', Item::ACTIVE)->with('stockCost')->get(['id', 'item_type', 'track_stock', 'opening_qty', 'opening_rate', 'buy_price', 'low_stock_qty']);

        return view('items::items.index', [
            'items' => $query->with('stockCost')->paginate(config('hisabdali.lists.per_page'))->withQueryString(),
            'totals' => [
                'count' => $active->count(),
                'value' => round($active->sum(fn (Item $i) => $i->stockValue()), 2),
                'low' => $active->filter(fn (Item $i) => $i->stockState() === 'low')->count(),
                'out' => $active->filter(fn (Item $i) => $i->stockState() === 'out')->count(),
            ],
            'typeCounts' => $active->countBy('item_type'),
            'categories' => $this->categories(),
            'type' => $type,
            'filter' => $filter,
            'sort' => $sort,
            'category' => $category,
            'search' => $search,
        ]);
    }

    public function create(Request $request): View
    {
        $item = new Item;
        $item->item_type = in_array($request->query('type'), Item::TYPES, true) ? $request->query('type') : 'goods';
        $item->base_unit_id = Unit::where('key', 'piece')->value('id');
        $item->category_id = ProductCategory::where('key', 'other')->value('id');

        return view('items::items.create', $this->formData($item));
    }

    public function store(ItemRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $item = new Item($this->fields($data));
        $item->is_restricted = (bool) ProductCategory::find($data['category_id'])?->is_restricted;

        // BN-11: opening stock on the item, priced at the given rate or the buying price.
        if ($item->track_stock && (float) ($data['opening_qty'] ?? 0) > 0) {
            $item->forceFill([
                'opening_qty' => $data['opening_qty'],
                'opening_rate' => $data['opening_rate'] ?? $data['buy_price'] ?? 0,
                'opening_date' => $data['opening_date'] ?? now('Asia/Dhaka')->toDateString(),
            ]);
        }
        // Added by hand (batch 3, Stock): the opening stock becomes an opening paper in the main store
        // (movement, item_costs, Dr stock / Cr 3030), in the same transaction as the item.
        DB::transaction(function () use ($item) {
            $item->save();
            StockBackfill::forItem($item);
        });

        return redirect()->route('panel.items.show', $item)->with('success', __('items.saved', ['name' => $item->name]));
    }

    public function show(Item $item): View
    {
        $item->load(['category', 'baseUnit', 'packUnit']);

        return view('items::items.show', ['item' => $item]);
    }

    public function edit(Item $item): View
    {
        return view('items::items.edit', $this->formData($item));
    }

    public function update(ItemRequest $request, Item $item): RedirectResponse
    {
        $data = $request->validated();
        $item->fill($this->fields($data, $item));
        // FR-M04.02-03: the restricted mark follows the category.
        $item->is_restricted = (bool) ProductCategory::find($data['category_id'])?->is_restricted;
        // Added by hand (batch 3, Stock): the opening stock becomes an opening paper in the main store
        // (movement, item_costs, Dr stock / Cr 3030), in the same transaction as the item.
        DB::transaction(function () use ($item) {
            $item->save();
            StockBackfill::forItem($item);
        });

        return redirect()->route('panel.items.show', $item)->with('success', __('items.saved', ['name' => $item->name]));
    }

    /** Archive keeps the stock and history; pickers hide the item (M04.02 edge cases). */
    public function archive(Item $item): RedirectResponse
    {
        $item->forceFill(['status' => Item::ARCHIVED, 'archived_at' => now()])->save();

        return redirect()->route('panel.items.index')->with('success', __('items.archived', ['name' => $item->name]));
    }

    public function restore(Item $item): RedirectResponse
    {
        $taken = Item::query()->where('status', Item::ACTIVE)->where('item_type', $item->item_type)->get(['name'])
            ->contains(fn ($other) => Item::normalizeName($other->name) === Item::normalizeName($item->name));
        if ($taken) {
            return back()->with('error', __('items.name_exists'));
        }

        $item->forceFill(['status' => Item::ACTIVE, 'archived_at' => null])->save();

        return redirect()->route('panel.items.show', $item)->with('success', __('items.restored', ['name' => $item->name]));
    }

    /** Form fields from validated data; brand and pack size go into details. */
    private function fields(array $data, ?Item $item = null): array
    {
        $fields = collect($data)->only([
            'item_type', 'name', 'name_en', 'category_id', 'code', 'base_unit_id', 'pack_unit_id', 'pack_factor',
            'buy_price', 'sell_price', 'track_stock', 'low_stock_qty', 'registration_no',
        ])->all();

        $fields['details'] = array_filter([
            'brand' => $data['brand'] ?? null,
            'pack_size' => $data['pack_size'] ?? null,
        ], fn ($v) => $v !== null && $v !== '') ?: null;

        if (empty($fields['pack_unit_id'])) {
            $fields['pack_unit_id'] = null;
            $fields['pack_factor'] = null;
        }
        if (($fields['item_type'] ?? $item?->item_type) === 'service') {
            $fields['track_stock'] = false;
            $fields['low_stock_qty'] = null;
        }

        return $fields;
    }

    private function formData(Item $item): array
    {
        $units = Unit::orderBy('dimension')->orderBy('sort')->get();

        return [
            'item' => $item,
            'categories' => $this->categories(),
            'requiresRegistration' => ProductCategory::where('requires_registration', true)->pluck('id')->all(),
            'baseUnits' => $units->where('is_base', true)->mapWithKeys(fn (Unit $u) => [$u->id => $this->unitLabel($u)])->all(),
            'packUnits' => $units->where('is_base', false)->mapWithKeys(fn (Unit $u) => [$u->id => $this->unitLabel($u)])->all(),
            // Added by hand (batch 3, Stock): locked too once the item has stock movements (MSG-M09.01-08).
            'stockLocked' => $item->exists && ((float) $item->opening_qty > 0 || DB::table('stock_movements')->where('item_id', $item->id)->exists()),
        ];
    }

    /** @return Collection<string, string> id => label */
    private function categories(): Collection
    {
        return ProductCategory::query()->active()->get()->mapWithKeys(fn (ProductCategory $c) => [$c->id => $c->label()]);
    }

    private function unitLabel(Unit $unit): string
    {
        return app()->getLocale() === 'en' ? $unit->name_en : $unit->name_bn;
    }
}
