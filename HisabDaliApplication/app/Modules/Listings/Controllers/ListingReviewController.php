<?php

namespace App\Modules\Listings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Requests\ListingDecisionRequest;
use App\Modules\Listings\Support\ListingException;
use App\Modules\Listings\Support\ListingPrices;
use App\Modules\Listings\Support\ListingSettings;
use App\Modules\Listings\Support\ListingStatus;
use App\Modules\Sellers\Support\Sellers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M15.12 / M24.05 The online products of every seller for the admin
 * (/admin/online-products): the queue, one product with what the rules say
 * about it, and the decisions with a reason. Added by hand (batch 12).
 */
class ListingReviewController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = in_array($request->query('status'), OnlineListing::STATUSES, true) ? (string) $request->query('status') : OnlineListing::IN_REVIEW;
        $base = fn () => OnlineListing::query()->withoutGlobalScope('business');
        $counts = $base()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $listings = $base()->with(['business', 'category', 'photos'])
            ->where('status', $status)
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->search($search)
                ->orWhereHas('business', fn ($b) => $b->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($search), '%_\\').'%']))))
            // The queue: whoever waits longest first.
            ->when($status === OnlineListing::IN_REVIEW, fn ($q) => $q->orderBy('submitted_at'), fn ($q) => $q->orderByDesc('updated_at'))->orderBy('id')
            ->paginate((int) ListingSettings::get('per_page'))->withQueryString();

        return view('listings::review.index', [
            'listings' => $listings,
            'search' => $search,
            'status' => $status,
            'counts' => collect(OnlineListing::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all(),
        ]);
    }

    public function show(string $listing): View
    {
        $row = $this->find($listing)->load(['business.owner', 'category.parent', 'store', 'photos', 'variants.item.baseUnit', 'variants.item.packUnit', 'variants.item.category', 'variants.unit', 'variants.tiers']);
        $verdict = ListingStatus::verdict($row->business, $row);

        return view('listings::review.show', [
            'listing' => $row,
            'rows' => $row->variants->map(fn ($v) => ['variant' => $v, 'price' => ListingPrices::base($row->business, $v)])->all(),
            'verdict' => $verdict,
            'missing' => ListingStatus::missing($row->business, $row),
            'history' => $row->decisions()->with('actor')->limit(50)->get(),
            'liveCount' => OnlineListing::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->whereNotNull('first_live_at')->count(),
            'profile' => Sellers::for($row->business),
            'decisions' => array_values(array_filter(ListingStatus::DECISIONS, fn ($d) => ListingStatus::canDecide($row, $d))),
        ]);
    }

    public function decide(ListingDecisionRequest $request, string $listing): RedirectResponse
    {
        $row = $this->find($listing);
        $decision = (string) $request->validated('decision');

        try {
            ListingStatus::decide($row, $decision, (string) $request->validated('reason'), (string) $request->user('admin')->getKey());
        } catch (ListingException $e) {
            return redirect()->route('admin.listing_review.show', $row->getKey())->withInput()->withErrors(['reason' => $e->userMessage()]);
        }

        // On to the next one that waits.
        $next = OnlineListing::query()->withoutGlobalScope('business')->where('status', OnlineListing::IN_REVIEW)->orderBy('submitted_at')->first();

        return redirect()->route('admin.listing_review.show', $next !== null && in_array($decision, ['approve', 'reject'], true) ? $next->getKey() : $row->getKey())
            ->with('success', __('online_listings.review.done.'.$decision, ['name' => $row->name]));
    }

    public function photo(string $listing, string $photo, string $size): StreamedResponse
    {
        return OnlineListingPhotoController::file($this->find($listing)->photos()->whereKey($photo)->firstOrFail(), $size);
    }

    /** Found by hand: the model's own route binding sees only the business open in the panel. */
    private function find(string $id): OnlineListing
    {
        return OnlineListing::query()->withoutGlobalScope('business')->findOrFail($id);
    }
}
