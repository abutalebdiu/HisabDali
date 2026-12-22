<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\Site\BookingRequest;
use App\Modules\Addresses\Support\Addresses;
use App\Modules\SiteMessages\Models\SiteMessage;
use App\Modules\SiteMessages\Requests\ServiceAskRequest;
use App\Modules\SiteMessages\Support\SiteMessageException;
use App\Modules\SiteMessages\Support\SiteMessages;
use App\Modules\Storefront\Support\BuyerArea;
use App\Modules\Storefront\Support\StorefrontSettings;
use App\Support\Site\Locations;
use App\Support\Site\MarketCategories;
use App\Support\Site\SampleServices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Service booking (M81; PG-P29–P34) with sample services and providers.
 * The buyer picks the provider and sees each provider's own price; the
 * provider confirms within 30 minutes or the buyer picks someone else and
 * cancelling is free; HisabDali never assigns a provider by itself. Opens in
 * R3 (MS10) for the whole country. Until then a request sent from here is kept
 * for HisabDali's admins, who call back (App\Modules\SiteMessages, batch 20),
 * and where the samples are off the pages show only the form for it.
 */
class ServiceController extends Controller
{
    /** Numbers of the requests this visitor sent, in the session: how somebody without an account sees them again. */
    private const REQUESTS = 'services.requests';

    public function index(Request $request): View
    {
        return view('site.services.index', $this->askData($request) + [
            'categories' => MarketCategories::in('services'),
            'counts' => SampleServices::counts(),
            'popular' => array_slice(array_values(SampleServices::services()), 0, 6),
        ]);
    }

    public function category(Request $request, string $category): View
    {
        $cat = MarketCategories::find($category);
        abort_unless($cat && in_array('services', $cat['in'], true), 404);

        return view('site.services.category', $this->askData($request, $category) + [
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
        $addresses = Addresses::of($request->user());
        $default = collect($addresses)->firstWhere('default', true);
        $district = $this->district($request) ?? $default['district'] ?? 'dhaka';
        $upazila = old('area', BuyerArea::upazila() ?? ($default && $default['district'] === $district ? $default['upazila'] : null));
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
        $service = SampleServices::find($slug);
        abort_unless($service !== null, 404);
        $data = $request->validated();
        $option = collect($service['options'])->firstWhere('key', $data['option']);

        return $this->keep($request, 'services.book', [$slug], [
            'name' => $data['name'], 'mobile' => $data['mobile'], 'subject' => (string) $service['name']['bn'], 'body' => $data['problem'] ?? null,
            'details' => ['service' => $service['name'], 'option' => array_intersect_key((array) $option, ['bn' => 1, 'en' => 1]), 'quantity' => (int) $data['quantity'], 'provider' => SampleServices::provider($data['provider'])['name'] ?? null]
                + array_intersect_key($data, array_flip(['district', 'area', 'address', 'date', 'slot', 'payment'])),
        ]);
    }

    /** The short form: what is needed and where, without choosing anybody. */
    public function ask(ServiceAskRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $kind = MarketCategories::find($data['kind']);

        return $this->keep($request, 'services.index', [], [
            'name' => $data['name'], 'mobile' => $data['mobile'], 'subject' => (string) $kind['bn'], 'body' => $data['need'],
            'details' => ['service' => ['bn' => $kind['bn'], 'en' => $kind['en']]] + array_intersect_key($data, array_flip(['district', 'area', 'date', 'slot'])),
        ]);
    }

    /** Only for the one who sent it: in this browser, or with the account it was sent from. */
    public function booking(Request $request, string $number): Response
    {
        $message = SiteMessage::query()->where('kind', SiteMessage::SERVICE)->where('number', $number)->first();
        $own = $message !== null && (in_array($number, (array) $request->session()->get(self::REQUESTS, []), true)
            || ($request->user() !== null && (string) $message->user_id === (string) $request->user()->getKey()));
        abort_unless($own, 404);

        return response()->view('site_messages::site.request', ['message' => $message])->header('Cache-Control', 'no-store, private');
    }

    /** @param array<string, mixed> $data */
    private function keep(Request $request, string $back, array $params, array $data): RedirectResponse
    {
        try {
            $message = SiteMessages::send(SiteMessage::SERVICE, $data, $request->user());
        } catch (SiteMessageException $e) {
            return redirect()->route($back, $params)->withInput()->withErrors(['ask' => $e->userMessage()]);
        }

        $request->session()->put(self::REQUESTS, array_slice(array_unique([...(array) $request->session()->get(self::REQUESTS, []), $message->number]), -20));

        return redirect()->route('services.booking', $message->number)->with('status', __('site_messages.request.sent'));
    }

    /** What the short form starts with: the place is asked once (M03.10). @return array<string, mixed> */
    private function askData(Request $request, ?string $kind = null): array
    {
        $default = collect(Addresses::of($request->user()))->firstWhere('default', true);
        $district = BuyerArea::district() ?? $default['district'] ?? null;

        return ['samples' => StorefrontSettings::samples(), 'kinds' => MarketCategories::in('services'), 'kind' => $kind, 'district' => $district,
            'upazila' => BuyerArea::upazila() ?? (($default['district'] ?? null) === $district ? $default['upazila'] ?? null : null)];
    }

    private function district(Request $request): ?string
    {
        $district = $request->query('district', BuyerArea::district());

        return is_string($district) && Locations::district($district) ? $district : null;
    }
}
