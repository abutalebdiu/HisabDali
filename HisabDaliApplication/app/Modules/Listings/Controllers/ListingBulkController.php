<?php

namespace App\Modules\Listings\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ProductCategory;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\Listings\Requests\ListingBulkAddRequest;
use App\Modules\Listings\Requests\ListingBulkPricesRequest;
use App\Modules\Listings\Requests\ListingBulkStateRequest;
use App\Modules\Listings\Support\ListingException;
use App\Modules\Listings\Support\ListingPrices;
use App\Modules\Listings\Support\Listings;
use App\Modules\Listings\Support\ListingSettings;
use App\Modules\Listings\Support\ListingStatus;
use App\Modules\OnlineStock\Support\OnlineMath;
use App\Modules\OnlineStock\Support\OnlineStock;
use App\Modules\OnlineStock\Support\OnlineStockException;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * M15.10 Many online products at once: drafts for many stock products,
 * many listings switched on or off, and one page to change prices and
 * online quantities. (Excel and CSV: the Imports module, kind "listings".)
 *
 * On and off go listing by listing: one refusal never stops the others.
 * Prices and quantities are saved all or none, with the error at its row.
 * Added by hand (batch 12).
 */
class ListingBulkController extends Controller
{
    // ------------------------------------------------------------------ products → drafts

    /** The stock products that are not online yet. */
    public function create(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $category = (string) $request->query('category', '');

        $free = fn () => Item::query()->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')
            ->whereNotIn('id', OnlineListingVariant::query()->select('item_id'));

        return view('listings::bulk.add', [
            'items' => $free()->search($search)->when($category !== '', fn ($q) => $q->where('category_id', $category))
                ->with(['category', 'baseUnit', 'packUnit', 'stockCost'])->orderBy('name')
                ->paginate($this->perPage('bulk_per_page', 50))->withQueryString(),
            'categories' => ProductCategory::query()->whereIn('id', $free()->select('category_id'))->get()->mapWithKeys(fn ($c) => [(string) $c->id => $c->label()])->all(),
            'search' => $search,
            'category' => $category,
            'max' => (int) ListingSettings::get('bulk_max'),
        ]);
    }

    public function store(ListingBulkAddRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $userId = (string) $request->user()->getKey();
        $ids = array_map(strval(...), $request->validated('items'));
        $items = Item::query()->whereKey($ids)->with(['category', 'baseUnit', 'packUnit'])->orderBy('name')->get();
        $result = ['made' => 0, 'there' => 0, 'refused' => $this->gone(count($ids) - $items->count(), 'item_gone')];

        foreach ($items as $item) {
            try {
                [, $new] = Listings::draftFor($business, $item, $userId);
                $result[$new ? 'made' : 'there']++;
            } catch (ListingException $e) {
                $result['refused'][] = ['name' => $item->name, 'why' => $e->userMessage()];
            }
        }

        return $this->answer(redirect()->route('panel.online_listings.bulk', $request->only(['q', 'category'])), 'add', $result, $result['made']);
    }

    // ------------------------------------------------------------------ on and off

    public function state(ListingBulkStateRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $userId = (string) $request->user()->getKey();
        $action = (string) $request->validated('action');
        $ids = array_map(strval(...), $request->validated('ids'));
        $listings = OnlineListing::query()->goods()->whereKey($ids)->orderBy('name')->get();
        $result = ($action === 'live' ? ['live' => 0, 'in_review' => 0] : ['paused' => 0]) + ['same' => 0, 'refused' => $this->gone(count($ids) - $listings->count(), 'listing_gone')];
        $same = $action === 'live' ? [OnlineListing::LIVE, OnlineListing::IN_REVIEW] : [OnlineListing::PAUSED, OnlineListing::DRAFT, OnlineListing::REJECTED];

        foreach ($listings as $listing) {
            if (in_array($listing->status, $same, true)) {
                $result['same']++;

                continue;
            }

            try {
                if ($action === 'live') {
                    $result[ListingStatus::submit($business, $listing, $userId)]++;
                } else {
                    ListingStatus::pause($business, $listing, $userId);
                    $result['paused']++;
                }
            } catch (ListingException $e) {
                $result['refused'][] = ['name' => $listing->name, 'why' => $e->userMessage()];
            }
        }

        $done = ($result['live'] ?? 0) + ($result['in_review'] ?? 0) + ($result['paused'] ?? 0);

        // Back to the list as it was filtered.
        return $this->answer(redirect()->back(fallback: route('panel.online_listings.index')), 'state', $result, $done);
    }

    // ------------------------------------------------------------------ prices and quantities

    public function prices(Request $request): View
    {
        $business = CurrentBusiness::get();
        $search = trim((string) $request->query('q', ''));
        $category = (string) $request->query('category', '');
        $status = in_array($request->query('status'), OnlineListing::STATUSES, true) ? (string) $request->query('status') : null;

        $rows = OnlineListingVariant::query()->select('online_listing_variants.*')
            ->join('online_listings', 'online_listings.id', '=', 'online_listing_variants.online_listing_id')->where('online_listings.kind', OnlineListing::ITEM)
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereHas('listing', fn ($l) => $l->search($search))->orWhereHas('item', fn ($i) => $i->search($search))))
            ->when($category !== '', fn ($q) => $q->where('online_listings.category_id', $category))
            ->when($status !== null, fn ($q) => $q->where('online_listings.status', $status))
            ->with(['listing', 'item.baseUnit', 'item.packUnit', 'unit', 'tiers'])
            ->orderBy('online_listings.name')->orderBy('online_listings.id')->orderBy('online_listing_variants.sort')->orderBy('online_listing_variants.id')
            ->paginate($this->perPage('prices_per_page', 25))->withQueryString();

        $numbers = OnlineStock::numbers($business, $rows->getCollection()->pluck('item_id')->map(strval(...))->unique()->values()->all());
        $cells = [];

        foreach ($rows as $variant) {
            $factor = $variant->item === null ? null : ItemUnits::factor($variant->item, $business, (string) $variant->unit_id);
            $n = $numbers[OnlineStock::key((string) $variant->item_id, (string) $variant->listing->stock_location_id)] ?? null;
            // Base units to the row's unit, rounded down: never more than there is.
            $inUnit = fn (int $base) => $factor ? intdiv($base * 1000000, $factor) : 0;
            $own = ListingPrices::fromProduct($business, $variant);

            $cells[(string) $variant->id] = [
                'price' => $variant->price_paisa === null ? '' : Money::toTaka((int) $variant->price_paisa),
                'product_price' => $own === null ? '' : Money::toTaka($own),
                'mode' => $n['mode'] ?? OnlineMath::OFF,
                'qty' => $this->plain($inUnit($n['given'] ?? 0)),
                'safety' => $this->plain($inUnit($n['safety'] ?? 0)),
                // What the store holds beside the orders: the most that can be given to online.
                'free' => $variant->qtyText(Num::format($inUnit(max(0, ($n['on_hand'] ?? 0) - ($n['reserved'] ?? 0))), 3)),
                'online' => $variant->qtyText(Num::format($inUnit($n['online'] ?? 0), 3)),
            ];
        }

        return view('listings::bulk.prices', [
            'rows' => $rows,
            'cells' => $cells,
            'categories' => ProductCategory::query()->whereIn('id', OnlineListing::query()->select('category_id'))->get()->mapWithKeys(fn ($c) => [(string) $c->id => $c->label()])->all(),
            'search' => $search,
            'category' => $category,
            'status' => $status,
        ]);
    }

    public function updatePrices(ListingBulkPricesRequest $request): RedirectResponse
    {
        $changes = $request->changes();

        if ($changes === []) {
            return redirect()->back(fallback: route('panel.online_listings.prices'))->with('error', __('listing_bulk.errors.none_changed'));
        }

        try {
            Listings::bulkUpdate(CurrentBusiness::get(), $changes, (string) $request->user()->getKey());
        } catch (OnlineStockException $e) {
            throw ValidationException::withMessages(['rows.'.$e->rowKey.'.online_qty' => $e->userMessage()]);
        } catch (ListingException $e) {
            throw ValidationException::withMessages([$e->field => $e->userMessage()]);
        }

        return redirect()->back(fallback: route('panel.online_listings.prices'))->with('success', __('listing_bulk.prices.saved', ['n' => Display::number(count($changes))]));
    }

    // ------------------------------------------------------------------ inside

    /**
     * The result line, and the first refusals by name for the page
     * (listings::bulk._result).
     *
     * @param  array<string, int|list<array{name: string, why: string}>>  $result
     */
    private function answer(RedirectResponse $to, string $what, array $result, int $done): RedirectResponse
    {
        $refused = $result['refused'];
        $parts = [];

        foreach (['refused' => count($refused)] + $result as $key => $n) {
            if ($n > 0) {
                $parts[$key] = __('listing_bulk.result.'.$what.'.'.$key, ['n' => Display::number($n)]);
            }
        }

        // The refused ones last.
        if (isset($parts['refused'])) {
            $parts = array_diff_key($parts, ['refused' => 1]) + ['refused' => $parts['refused']];
        }

        $to->with($done > 0 || $refused === [] ? 'success' : 'error', implode(' ', $parts));

        if ($refused !== []) {
            $show = (int) ListingSettings::get('bulk_reasons', 10);
            $to->with('listing_bulk', ['refused' => array_slice($refused, 0, $show), 'more' => max(0, count($refused) - $show)]);
        }

        return $to;
    }

    /** Ticked but not there any more, or of another business: one line for all. @return list<array{name: string, why: string}> */
    private function gone(int $n, string $why): array
    {
        return array_fill(0, max(0, $n), ['name' => '—', 'why' => __('listing_bulk.errors.'.$why)]);
    }

    /** "12.500" → "12.5", nothing for 0. */
    private function plain(int $milli): string
    {
        return $milli === 0 ? '' : rtrim(rtrim(Num::format($milli, 3), '0'), '.');
    }

    private function perPage(string $key, int $default): int
    {
        return max(1, min((int) ListingSettings::get('bulk_max'), (int) ListingSettings::get($key, $default)));
    }
}
