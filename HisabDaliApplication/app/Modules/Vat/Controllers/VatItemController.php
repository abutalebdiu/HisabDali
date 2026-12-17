<?php

namespace App\Modules\Vat\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Items\Models\Item;
use App\Modules\Vat\Models\VatItemRate;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vat\Support\VatRates;
use App\Modules\Vat\Support\VatSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M13.18 Which VAT rate each item (goods, inputs and services) takes. One
 * page lists the items with a rate picker each; an empty choice means
 * "the business's default rate". Saving keeps only the changed rows
 * (vat_item_rates) and audits them. Written by hand (one picker per row
 * is not a CRUD).
 */
class VatItemController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $search = (string) $request->query('q', '');
        $type = in_array($request->query('type'), Item::TYPES, true) ? (string) $request->query('type') : '';

        $items = Item::query()
            ->where('status', Item::ACTIVE)
            ->search($search)
            ->when($type !== '', fn ($q) => $q->where('item_type', $type))
            ->orderBy('name')
            ->paginate((int) VatSettings::get('items_per_page'))
            ->withQueryString();

        $ids = $items->getCollection()->pluck('id')->map(fn ($id) => (string) $id)->all();
        $chosen = VatItemRate::query()->whereIn('item_id', $ids)->pluck('vat_rate_id', 'item_id')
            ->mapWithKeys(fn ($rate, $item) => [(string) $item => (string) $rate])->all();
        $default = VatBook::defaultRate($business);

        return view('vat::items.index', [
            'items' => $items,
            'chosen' => $chosen,
            'rates' => VatRate::query()->where('active', true)->orderByDesc('percent')->orderBy('name')->get()
                ->mapWithKeys(fn (VatRate $r) => [(string) $r->getKey() => $r->optionLabel()])->all(),
            'defaultLabel' => $default?->optionLabel(),
            'search' => $search,
            'type' => $type,
            'enabled' => VatBook::enabled($business),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $data = $request->validate([
            'rates' => ['array', 'max:500'],
            'rates.*' => ['nullable', 'uuid'],
        ]);

        $changed = VatRates::assign($business, (array) ($data['rates'] ?? []), (string) $request->user()->getKey());

        return back()->with('success', __('vat.items.saved', ['count' => \App\Support\Display::number($changed)]));
    }
}
