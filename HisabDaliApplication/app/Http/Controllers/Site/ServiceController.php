<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\Site\BookingRequest;
use App\Support\Site\Locations;
use App\Support\Site\MarketCategories;
use App\Support\Site\SampleAccount;
use App\Support\Site\SampleServices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Service booking (M81; PG-P29–P34) with sample services and providers.
 * The buyer picks the provider and sees each provider's own price; the
 * provider confirms within 30 minutes or the buyer picks someone else and
 * cancelling is free; HisabDali never assigns a provider by itself. Nothing
 * is saved or sent in MS1a. Opens in R3 (MS10) for the whole country.
 */
class ServiceController extends Controller
{
    private const BOOKINGS = 'services.bookings';

    public function index(): View
    {
        return view('site.services.index', [
            'categories' => MarketCategories::in('services'),
            'counts' => SampleServices::counts(),
            'popular' => array_slice(array_values(SampleServices::services()), 0, 6),
        ]);
    }

    public function category(string $category): View
    {
        $cat = MarketCategories::find($category);
        abort_unless($cat && in_array('services', $cat['in'], true), 404);

        return view('site.services.category', [
            'category' => $cat,
            'categories' => MarketCategories::in('services'),
            'services' => SampleServices::inCategory($category),
        ]);
    }

    public function show(Request $request, string $slug): View
    {
        $service = SampleServices::find($slug);
        abort_unless($service !== null, 404);
        $district = $this->district($request);
        $sort = in_array($request->query('sort'), ['rating', 'price', 'jobs'], true) ? $request->query('sort') : 'rating';

        return view('site.services.show', [
            'service' => $service,
            'category' => MarketCategories::find($service['category']),
            'district' => $district,
            'sort' => $sort,
            'providers' => SampleServices::providersFor($slug, $district, $sort),
        ]);
    }

    public function provider(string $slug): View
    {
        $provider = SampleServices::provider($slug);
        abort_unless($provider !== null, 404);

        return view('site.services.provider', [
            'provider' => $provider,
            'services' => array_values(array_filter(SampleServices::services(), fn (array $s) => isset($provider['prices'][$s['slug']]))),
        ]);
    }

    public function book(Request $request, string $slug): View
    {
        $service = SampleServices::find($slug);
        abort_unless($service !== null, 404);
        // Where the work is fills in from the person's address or a saved address (M03.10).
        $addresses = $request->session()->get(AuthPageController::SIGNED_IN) ? SampleAccount::addresses() : [];
        $default = collect($addresses)->firstWhere('default', true);
        $district = $this->district($request) ?? $default['district'] ?? 'dhaka';
        $upazila = old('area', $request->session()->get('shop.upazila') ?? ($default && $default['district'] === $district ? $default['upazila'] : null));
        $saved = collect($addresses)->first(fn ($a) => $a['district'] === $district && $a['upazila'] === $upazila);

        return view('site.services.book', [
            'service' => $service,
            'district' => $district,
            'addresses' => $addresses,
            'upazila' => $upazila,
            'line' => $saved['line'] ?? null,
            'providers' => SampleServices::providersFor($slug, $district, 'rating'),
            'chosen' => SampleServices::provider((string) $request->query('provider'))['slug'] ?? null,
        ]);
    }

    public function bookStore(BookingRequest $request, string $slug): RedirectResponse
    {
        abort_unless(SampleServices::find($slug) !== null, 404);
        // MS1a sample: nothing is saved or sent. In R3 this makes the booking and SMS (M81.04, M81.06).
        $number = SampleServices::makeNumber();
        $request->session()->put(self::BOOKINGS.'.'.$number, $request->validated() + ['service' => $slug, 'step' => 'requested']);

        return redirect()->route('services.booking', $number)->with('status', __('market.book.sent'));
    }

    public function booking(Request $request, string $number): View
    {
        $saved = $request->session()->get(self::BOOKINGS.'.'.$number);

        return view('site.services.booking', [
            'booking' => SampleServices::sampleBooking($number, is_array($saved) ? $saved : []),
        ]);
    }

    private function district(Request $request): ?string
    {
        $district = $request->query('district', $request->session()->get('shop.location'));

        return is_string($district) && Locations::district($district) ? $district : null;
    }
}
