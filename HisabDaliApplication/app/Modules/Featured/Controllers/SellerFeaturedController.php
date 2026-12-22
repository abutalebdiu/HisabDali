<?php

namespace App\Modules\Featured\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Support\InvoicePayments;
use App\Modules\Featured\Models\FeaturedListing;
use App\Modules\Featured\Requests\FeaturedAskRequest;
use App\Modules\Featured\Support\FeaturedException;
use App\Modules\Featured\Support\FeaturedListings;
use App\Modules\Featured\Support\FeaturedSettings;
use App\Modules\Featured\Support\FeaturedShow;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M21.03 The seller's products in front (/panel/featured): the list with
 * its figures, asking in two steps (what, where and how long, then the sum
 * and the payment), and one of them day by day. Added by hand (batch 18).
 */
class SellerFeaturedController extends Controller
{
    public function index(): View
    {
        $rows = $this->mine()->with('listing')->orderByDesc('created_at')->orderByDesc('id')->paginate((int) FeaturedSettings::get('per_page'));

        return view('featured::panel.index', [
            'rows' => $rows,
            'sums' => $this->sumsOf($rows->pluck('id')->all()),
            'all' => FeaturedShow::sums($this->mine()->pluck('id')->all()),
            'offered' => FeaturedSettings::offered(),
        ]);
    }

    /** Step one, and step two once the choice is right: nothing is saved here. */
    public function create(Request $request): View|RedirectResponse
    {
        $offered = FeaturedSettings::offered();

        if ($offered === []) {
            return redirect()->route('panel.featured.index')->with('error', __('featured.panel.off'));
        }

        $typed = array_map(fn ($v) => is_string($v) ? BanglaInput::digits(trim($v)) : null, $request->only(['listing', 'place', 'from', 'days'])) + ['listing' => null, 'place' => null, 'from' => null, 'days' => null];
        $quote = null;
        $problem = null;
        $listing = Str::isUuid((string) $typed['listing']) ? $this->listing((string) $typed['listing']) : null;

        if ($request->has('days')) {
            $check = Validator::make($typed, FeaturedAskRequest::choice(), [], __('featured.fields'));

            if ($check->fails()) {
                $problem = $check->errors()->first();
            } elseif ($listing === null) {
                $problem = __('featured.errors.no_product');
            } else {
                try {
                    $quote = FeaturedListings::quote(CurrentBusiness::get(), $listing, $typed['place'], $typed['from'], (int) $typed['days']);
                } catch (FeaturedException $e) {
                    $problem = $e->userMessage();
                }
            }
        }

        return view('featured::panel.create', [
            'listings' => OnlineListing::query()->onSale()->orderBy('name')->limit(500)->get(['id', 'name', 'name_en', 'business_id'])->mapWithKeys(fn (OnlineListing $l) => [(string) $l->id => $l->title()])->all(),
            'typed' => $typed, 'quote' => $quote, 'problem' => $problem, 'listing' => $listing, 'offered' => $offered,
            'methods' => SmsPurchaseSettings::methods(), 'payTo' => InvoicePayments::payTo(),
        ]);
    }

    public function store(FeaturedAskRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $listing = $this->listing($data['listing']);
        abort_if($listing === null, 404);

        try {
            $row = FeaturedListings::ask(CurrentBusiness::get(), $listing, $data['place'], $data['from'], (int) $data['days'], (int) $data['seen_paisa'],
                array_intersect_key($data, array_flip(['method', 'sender_account', 'txn_id', 'paid_on'])), (string) $request->user()->getKey());
        } catch (FeaturedException $e) {
            return redirect()->route('panel.featured.create', array_intersect_key($data, array_flip(['listing', 'place', 'from', 'days'])))
                ->withInput($request->except('_token'))->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.featured.show', $row)->with('success', __('featured.msg.asked'));
    }

    public function show(string $featured): View
    {
        $row = $this->mine()->with('listing')->findOrFail($featured);

        return view('featured::panel.show', [
            'row' => $row,
            'sums' => FeaturedShow::sums([$row->getKey()]),
            'days' => DB::table('featured_days')->where('featured_listing_id', $row->getKey())->orderByDesc('day')->get()->map(fn ($d) => ['day' => CarbonImmutable::parse($d->day), 'views' => (int) $d->views, 'presses' => (int) $d->presses])->all(),
        ]);
    }

    private function mine()
    {
        return FeaturedListing::query()->where('business_id', CurrentBusiness::id());
    }

    private function listing(string $id): ?OnlineListing
    {
        return OnlineListing::query()->where('business_id', CurrentBusiness::id())->find($id);
    }

    /** @param list<string> $ids @return array<string, array{views: int, presses: int}> */
    private function sumsOf(array $ids): array
    {
        return DB::table('featured_days')->whereIn('featured_listing_id', $ids)->groupBy('featured_listing_id')->selectRaw('featured_listing_id, sum(views) as views, sum(presses) as presses')->get()
            ->mapWithKeys(fn ($r) => [(string) $r->featured_listing_id => ['views' => (int) $r->views, 'presses' => (int) $r->presses]])->all();
    }
}
