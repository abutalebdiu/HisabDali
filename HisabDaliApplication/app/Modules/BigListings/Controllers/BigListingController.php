<?php

namespace App\Modules\BigListings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BigListings\Models\BigBrand;
use App\Modules\BigListings\Models\BigKind;
use App\Modules\BigListings\Models\BigListing;
use App\Modules\BigListings\Requests\BigFeeRequest;
use App\Modules\BigListings\Requests\BigListingRequest;
use App\Modules\BigListings\Support\BigFees;
use App\Modules\BigListings\Support\BigListingException;
use App\Modules\BigListings\Support\BigListings;
use App\Modules\BigListings\Support\BigSettings;
use App\Modules\BigListings\Support\BigTerms;
use App\Modules\Billing\Support\InvoicePayments;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingException;
use App\Modules\Listings\Support\ListingStatus;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\Sellers\Models\SellerStore;
use App\Modules\Sellers\Support\Sellers;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * M15.14 The seller's vehicles and big machines (/panel/big_listings): list,
 * form, state, sold, the listing fee, and the way to the ordinary sale.
 * Photos are those of every listing (OnlineListingPhotoController). Added by
 * hand (batch 17).
 */
class BigListingController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = in_array($request->query('status'), [...OnlineListing::STATUSES, 'sold'], true) ? (string) $request->query('status') : '';
        $mine = fn () => OnlineListing::query()->where('kind', OnlineListing::BIG);
        $sold = fn ($q) => $q->whereNotNull('sold_at');
        $counts = $mine()->whereDoesntHave('big', $sold)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all();
        $counts['sold'] = $mine()->whereHas('big', $sold)->count();

        return view('big_listings::panel.index', [
            'listings' => $mine()->with(['photos', 'big.bigKind', 'big.bigBrand'])->search($search)
                ->when($status === 'sold', fn ($q) => $q->whereHas('big', $sold))
                ->when($status !== '' && $status !== 'sold', fn ($q) => $q->where('status', $status)->whereDoesntHave('big', $sold))
                ->orderByDesc('updated_at')->orderBy('id')->paginate((int) BigSettings::get('per_page'))->withQueryString(),
            'search' => $search,
            'status' => $status,
            'counts' => $counts,
            'fee' => BigTerms::fee(),
            'why' => Sellers::whyNotPublish(CurrentBusiness::get()),
        ]);
    }

    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $store = SellerStore::query()->where('business_id', $business->getKey())->first();
        // From "put online" beside a product (ListingQuickController).
        $item = is_string($id = $request->query('item')) && Str::isUuid($id) ? Item::query()->find($id) : null;
        $big = new BigListing([
            'call_mobile' => $store?->phone, 'view_days' => $store?->open_days, 'view_from' => $store?->opens_at ?: '10:00', 'view_to' => $store?->closes_at ?: '18:00',
            'view_place' => $store?->address_line, 'item_id' => $item?->getKey(), 'price_paisa' => filled($item?->sell_price) && (float) $item->sell_price > 0 ? Money::toPaisa((string) $item->sell_price) : null,
            'registration' => 'yes', 'fitness' => 'yes', 'tax_token' => 'yes',
        ]);

        return view('big_listings::panel.create', $this->form(new OnlineListing(['name' => $item?->name, 'name_en' => $item?->name_en]), $big));
    }

    public function store(BigListingRequest $request): RedirectResponse
    {
        $listing = $this->save($request, null);

        return redirect()->to(route('panel.big_listings.edit', $listing).'#photos')->with('success', __('big_listings.msg.created'));
    }

    public function show(OnlineListing $onlineListing): View
    {
        $business = CurrentBusiness::get();
        $big = $this->big($onlineListing);
        $onlineListing->load(['category.parent', 'photos'])->setRelation('big', $big);

        return view('big_listings::panel.show', [
            'listing' => $onlineListing,
            'big' => $big,
            'missing' => BigListings::missing($onlineListing),
            'history' => $onlineListing->decisions()->with('actor')->limit(30)->get(),
            'why' => Sellers::whyNotPublish($business),
            'public' => PublicListings::find((string) $onlineListing->slug) !== null,
            'fee' => BigTerms::fee(),
            'fees' => $big->fees()->limit(12)->get(),
            'mayPay' => BigTerms::mayPay($big),
            'mayRenew' => BigTerms::mayRenew($big),
            'methods' => SmsPurchaseSettings::methods(),
            'payTo' => InvoicePayments::payTo(),
        ]);
    }

    public function edit(OnlineListing $onlineListing): View|RedirectResponse
    {
        $big = $this->big($onlineListing);

        if (! $onlineListing->isEditable()) {
            return redirect()->route('panel.big_listings.show', $onlineListing)->with('error', __('online_listings.errors.in_review'));
        }

        return view('big_listings::panel.edit', $this->form($onlineListing->load('photos'), $big) + ['missing' => BigListings::missing($onlineListing)]);
    }

    public function update(BigListingRequest $request, OnlineListing $onlineListing): RedirectResponse
    {
        $this->big($onlineListing);
        $was = $onlineListing->status;
        $saved = $this->save($request, $onlineListing);

        return redirect()->route('panel.big_listings.show', $saved)
            ->with('success', __($was === OnlineListing::LIVE && $saved->status === OnlineListing::IN_REVIEW ? 'online_listings.msg.saved_review' : 'online_listings.msg.saved'));
    }

    public function destroy(OnlineListing $onlineListing): RedirectResponse
    {
        $this->big($onlineListing);

        try {
            BigListings::delete(CurrentBusiness::get(), $onlineListing);
        } catch (BigListingException|ListingException $e) {
            return redirect()->route('panel.big_listings.show', $onlineListing)->with('error', $e->userMessage());
        }

        return redirect()->route('panel.big_listings.index')->with('success', __('ui.deleted', ['item' => __('big_listings.singular')]));
    }

    /** Put it online, or take it off or back from the admin's queue (M15.12). */
    public function state(Request $request, OnlineListing $onlineListing): RedirectResponse
    {
        $action = (string) $request->validate(['action' => ['required', 'string', 'in:submit,pause']])['action'];
        $this->big($onlineListing);
        $business = CurrentBusiness::get();
        $userId = (string) $request->user()->getKey();

        try {
            if ($action === 'submit') {
                $done = ListingStatus::submit($business, $onlineListing, $userId);
                $message = $done === OnlineListing::IN_REVIEW ? 'online_listings.msg.sent' : ($onlineListing->hold_reason === 'fee' ? 'big_listings.msg.pay_first' : ($onlineListing->hold_reason === null ? 'online_listings.msg.live' : 'online_listings.msg.live_held'));
            } else {
                $message = 'online_listings.msg.'.($onlineListing->status === OnlineListing::IN_REVIEW ? 'withdrawn' : 'paused');
                ListingStatus::pause($business, $onlineListing, $userId);
            }
        } catch (ListingException $e) {
            return redirect()->route('panel.big_listings.show', $onlineListing)->with('error', $e->userMessage());
        }

        return redirect()->route('panel.big_listings.show', $onlineListing)->with('success', __($message, ['why' => (string) $onlineListing->holdLabel()]));
    }

    /** sold, not_sold, or renew (its free days again). */
    public function mark(Request $request, OnlineListing $onlineListing): RedirectResponse
    {
        $what = (string) $request->validate(['what' => ['required', 'string', 'in:sold,not_sold,renew']])['what'];
        $big = $this->big($onlineListing);
        $business = CurrentBusiness::get();

        return $this->act($onlineListing, $what, fn () => match ($what) {
            'sold' => BigListings::sold($business, $onlineListing, (string) $request->user()->getKey()),
            'not_sold' => BigListings::notSold($business, $onlineListing),
            'renew' => BigTerms::renew($business, $onlineListing, $big),
        });
    }

    public function pay(BigFeeRequest $request, OnlineListing $onlineListing): RedirectResponse
    {
        $this->big($onlineListing);

        try {
            BigFees::submit(CurrentBusiness::get(), $onlineListing, $request->validated(), (string) $request->user()->getKey());
        } catch (BigListingException $e) {
            return redirect()->to(route('panel.big_listings.show', $onlineListing).'#fee')->withInput()->withErrors([$e->field => $e->userMessage()]);
        } catch (UniqueConstraintViolationException) {
            return redirect()->to(route('panel.big_listings.show', $onlineListing).'#fee')->withInput()->withErrors(['txn_id' => __('sms_payments.msg.txn_used')]);
        }

        return redirect()->route('panel.big_listings.show', $onlineListing)->with('success', __('big_listings.msg.fee_sent'));
    }

    /** To the ordinary sale (M12) with this thing in the first line; its product is made when there is none. */
    public function sale(OnlineListing $onlineListing): RedirectResponse
    {
        $big = $this->big($onlineListing);

        if ($big->item_id === null && ! Access::allows('core.inventory.item.create')) {
            return redirect()->route('panel.big_listings.show', $onlineListing)->with('error', __('big_listings.errors.no_item'));
        }

        $item = BigListings::itemFor(CurrentBusiness::get(), $onlineListing);

        return redirect()->route('panel.sales.create')->withInput(['items' => [array_filter([
            'item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => '1', 'rate' => $big->price_paisa === null ? null : Money::toTaka($big->price_paisa),
        ])]])->with('success', __('big_listings.msg.sale'));
    }

    // -------------------------------------------------------------- inside

    private function act(OnlineListing $listing, string $done, Closure $step): RedirectResponse
    {
        $to = redirect()->route('panel.big_listings.show', $listing);

        try {
            $step();
        } catch (BigListingException $e) {
            return $to->with('error', $e->userMessage());
        }

        return $to->with('success', __('big_listings.msg.'.$done));
    }

    /** An ordinary product has no page here. */
    private function big(OnlineListing $listing): BigListing
    {
        abort_unless($listing->isBig(), 404);

        return BigListings::of($listing);
    }

    /** @return array<string, mixed> */
    private function form(OnlineListing $listing, BigListing $big): array
    {
        $kinds = BigKind::query()->pluck('has_papers', 'id')->all();

        return [
            'listing' => $listing,
            'big' => $big,
            'kinds' => BigKind::options($big->big_kind_id),
            'noPapers' => array_map(strval(...), array_keys(array_filter($kinds, fn ($has) => ! $has))),
            'brands' => BigBrand::options($big->big_brand_id),
            'categories' => BigListings::categoryOptions(),
            'items' => Item::query()->where('status', Item::ACTIVE)->where('item_type', '!=', 'service')->orderBy('name')->get(['id', 'name', 'code'])
                ->mapWithKeys(fn (Item $i) => [(string) $i->id => $i->name.($i->code ? ' ('.$i->code.')' : '')])->all(),
        ];
    }

    /** @throws ValidationException with the message at the field it is about */
    private function save(BigListingRequest $request, ?OnlineListing $listing): OnlineListing
    {
        try {
            return BigListings::save(CurrentBusiness::get(), $listing, $request->words(), $request->facts(), $request->registrationNumber(), (string) $request->user()->getKey());
        } catch (BigListingException $e) {
            throw ValidationException::withMessages([$e->field => $e->userMessage()]);
        }
    }
}
