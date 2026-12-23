<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Modules\Addresses\Support\Addresses;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Models\ServiceOption;
use App\Modules\ServiceCatalog\Support\Areas;
use App\Modules\ServiceCatalog\Support\Catalog;
use App\Modules\ServiceCatalog\Support\Popular;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\SiteMessages\Models\SiteMessage;
use App\Modules\SiteMessages\Requests\ServiceAskRequest;
use App\Modules\SiteMessages\Support\SiteMessageException;
use App\Modules\SiteMessages\Support\SiteMessages;
use App\Modules\Storefront\Support\BuyerArea;
use App\Support\Site\Locations;
use App\Support\Site\MarketCategories;
use App\Support\Site\Upazilas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M81.01, M81.05 The public pages of services (PG-P29 to P31, /services/policy)
 * since batch 22: the admin's list of services with the real prices of the
 * providers in the buyer's area. The buyer picks the provider, HisabDali never
 * does. The provider's own page is F's (App\Modules\ServiceProviders), booking
 * is in App\Modules\ServiceBookings. Where nobody works yet the short form
 * stays (App\Modules\SiteMessages, batch 20).
 */
class ServiceController extends Controller
{
    /** Numbers of the requests this visitor sent, in the session: how somebody without an account sees them again (BuyerBookingController). */
    private const REQUESTS = 'services.requests';

    public function index(Request $request): View
    {
        $items = Catalog::items();
        $data = $this->askData($request);

        return view('service_catalog::public.index', $data + [
            'categories' => Catalog::categories(),
            'counts' => $items->countBy('service_category_id'),
            'popular' => $popular = Popular::of($items),
            'from' => Offers::from($popular['items']->modelKeys(), $data['district']),
        ]);
    }

    public function category(Request $request, string $category): View
    {
        $kind = Catalog::category($category);
        abort_if($kind === null, 404);
        $items = Catalog::items($kind);
        $data = $this->askData($request, $kind->slug);

        return view('service_catalog::public.category', $data + [
            'category' => $kind, 'categories' => Catalog::categories(), 'items' => $items,
            'from' => Offers::from($items->modelKeys(), $data['district']),
        ]);
    }

    /** One service, and who does it where the buyer is. */
    public function show(Request $request, string $slug): View
    {
        $item = Catalog::find($slug);
        abort_if($item === null, 404);
        [$district, $upazila] = $this->place($request);
        // An option that is not there is left out without a word.
        $option = is_string($request->query('option')) ? $item->options->first(fn (ServiceOption $o) => (string) $o->getKey() === $request->query('option')) : null;
        $sort = in_array($request->query('sort'), Offers::SORTS, true) ? (string) $request->query('sort') : 'near';
        $open = $district === null || Areas::isOpen($district, $upazila, $item);
        $cards = $district === null || ! $open ? collect() : Offers::cards($item, $district, $upazila, $option, sort: $sort);

        return view('service_catalog::public.show', $this->askData($request, $item->category->slug) + [
            'item' => $item, 'option' => $option, 'sort' => $sort, 'open' => $open, 'cards' => $cards, 'booking' => (bool) ServiceSettings::get('open'), 'warranty' => Catalog::warranty($item),
            'everywhere' => $district === null ? (Offers::from([(string) $item->getKey()])[(string) $item->getKey()] ?? null) : null,
            'others' => Catalog::items($item->category)->reject(fn (ServiceItem $i) => $i->is($item))->take(6)->values(),
        ]);
    }

    /** M81 What holds for a booking, in plain words and only what is true now. */
    public function policy(): View
    {
        return view('service_catalog::public.policy', ['rules' => ['minutes' => (int) ServiceSettings::get('confirm_minutes'), 'days' => (int) ServiceSettings::get('warranty_days'),
            'from' => (int) BookingRules::get('answer_from'), 'to' => (int) BookingRules::get('answer_to') % 12 ?: 12, 'months' => (int) BookingRules::get('photos_months')]]);
    }

    /** The short form: what is needed and where, without choosing anybody. */
    public function ask(ServiceAskRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $kind = MarketCategories::find($data['kind']);

        try {
            $message = SiteMessages::send(SiteMessage::SERVICE, [
                'name' => $data['name'], 'mobile' => $data['mobile'], 'subject' => (string) $kind['bn'], 'body' => $data['need'],
                'details' => ['service' => ['bn' => $kind['bn'], 'en' => $kind['en']]] + array_intersect_key($data, array_flip(['district', 'area', 'date', 'slot'])),
            ], $request->user());
        } catch (SiteMessageException $e) {
            return redirect()->route('services.index')->withInput()->withErrors(['ask' => $e->userMessage()]);
        }

        $request->session()->put(self::REQUESTS, array_slice(array_unique([...(array) $request->session()->get(self::REQUESTS, []), $message->number]), -20));

        return redirect()->route('services.booking', $message->number)->with('status', __('site_messages.request.sent'));
    }

    /** What the short form starts with, and where the buyer is. @return array<string, mixed> */
    private function askData(Request $request, ?string $kind = null): array
    {
        [$district, $upazila] = $this->place($request);

        return ['kinds' => MarketCategories::in('services'), 'kind' => $kind, 'district' => $district, 'upazila' => $upazila];
    }

    /**
     * The place is asked once (M03.10): what was picked here or in the shop,
     * else the account's own or default address. What is picked on the page of a
     * service is kept, so that the booking form knows it too.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function place(Request $request): array
    {
        $district = $request->query('district');

        if (is_string($district) && Locations::district($district) !== null) {
            $upazila = $request->query('upazila');
            $upazila = is_string($upazila) && Upazilas::valid($district, $upazila) ? $upazila : null;

            if ($request->boolean('keep')) {
                BuyerArea::pick($district, $upazila);
            }

            return [$district, $upazila];
        }

        if (($known = BuyerArea::district()) !== null) {
            return [$known, BuyerArea::upazila()];
        }

        $default = collect(Addresses::of($request->user()))->firstWhere('default', true);

        return [$default['district'] ?? null, $default['upazila'] ?? null];
    }
}
