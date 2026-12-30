<?php

namespace App\Modules\ServiceBookings\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Requests\PickRequest;
use App\Modules\ServiceBookings\Requests\ReasonRequest;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\BookingForm;
use App\Modules\ServiceBookings\Support\BookingPhotos;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\ServiceProviders\Support\ProviderCard;
use App\Modules\SiteMessages\Models\SiteMessage;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** M81.04, M81.05 A booking for the one who made it, and nobody else (404): where it stands, picking another provider, cancelling; and the list at /account/bookings. Added by hand (batch 22). */
class BuyerBookingController extends Controller
{
    /** Numbers of the requests sent from the short form in this browser; ServiceController writes them. */
    private const REQUESTS = 'services.requests';

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('service_bookings::site.index', [
            'bookings' => ServiceBooking::query()->with(['office', 'officePlace'])->where('user_id', $user->getKey())->orderByDesc('created_at')->orderByDesc('id')->paginate((int) BookingRules::get('per_page')),
            // Asked for without choosing anybody; HisabDali calls back.
            'requests' => SiteMessage::query()->where('kind', SiteMessage::SERVICE)->where('user_id', $user->getKey())->orderByDesc('created_at')->limit(20)->get(),
        ]);
    }

    public function show(Request $request, string $number): Response
    {
        $id = $request->user() === null ? null : ServiceBooking::query()->where('user_id', $request->user()->getKey())->where('number', $number)->value('id');

        if ($id === null) {
            return $this->request($request, $number);
        }

        Bookings::settle((string) $id);
        $booking = ServiceBooking::query()->with(['asks', 'photos', 'steps', 'provider', 'business.owner'])->findOrFail($id);

        return $this->own('service_bookings::site.show', ['booking' => $booking, 'choose' => $booking->state === ServiceBooking::PICK ? $this->choose($request, $booking) : null]);
    }

    public function pick(PickRequest $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'picked', fn (User $user) => Bookings::pick($user, $number, (string) $request->validated('provider'), (string) $request->validated('day'), (string) $request->validated('slot'), $request->seen()),
            ['day' => $request->validated('day'), 'slot' => $request->validated('slot')]);
    }

    public function cancel(ReasonRequest $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'cancelled', fn (User $user) => Bookings::cancel($user, $number, $request->validated('reason'), $request->integer('charge')));
    }

    public function photo(Request $request, string $number, string $photo): HttpResponse
    {
        return BookingPhotos::show(ServiceBooking::query()->where('user_id', $request->user()->getKey())->where('number', $number)->firstOrFail(), $photo);
    }

    /** Who else is free: at the same time, or at the one that was asked for. @return array<string, mixed> */
    private function choose(Request $request, ServiceBooking $booking): array
    {
        $item = ServiceItem::query()->open()->with(['category', 'options' => fn ($q) => $q->where('is_active', true)])->find($booking->service_item_id);
        $option = $booking->service_option_id === null ? null : $item?->options->first(fn ($o) => (string) $o->getKey() === (string) $booking->service_option_id);
        $can = $item !== null && ($option !== null || $item->options->isEmpty());
        $sort = in_array($request->query('sort'), Offers::SORTS, true) ? (string) $request->query('sort') : 'near';
        $ask = fn (string $key) => is_string($request->query($key)) ? BanglaInput::digits($request->query($key)) : null;
        $cards = fn (?string $day = null, ?string $slot = null) => $can ? Offers::cards($item, $booking->district, $booking->upazila, $option, $booking->quantity, $day, $slot, $sort) : collect();
        // Its own time is over (nobody came): look at tomorrow.
        $own = $booking->starts_at->isFuture() ? [$booking->day->toDateString(), $booking->slot] : [null, null];
        [$day, $slot] = BookingForm::time($ask('day') ?? $own[0], $ask('slot') ?? $own[1], collect());
        $no = Bookings::saidNo($booking, $day, $slot);
        $free = $cards($day, $slot)->reject(fn (ProviderCard $c) => isset($no[(string) $c->provider->getKey()]))->values();

        return ['open' => $can, 'day' => $day, 'slot' => $slot, 'slots' => Slots::all(), 'sort' => $sort, 'cards' => $free, 'others' => $free->isEmpty() ? $cards()->filter(fn (ProviderCard $c) => $c->next !== null)->values() : collect()];
    }

    /** The older requests (site_messages) open here as before: in the browser they were sent from, or with the account. */
    private function request(Request $request, string $number): Response
    {
        $message = SiteMessage::query()->where('kind', SiteMessage::SERVICE)->where('number', $number)->first();
        $own = $message !== null && (in_array($number, (array) $request->session()->get(self::REQUESTS, []), true)
            || ($request->user() !== null && (string) $message->user_id === (string) $request->user()->getKey()));
        abort_unless($own, 404);

        return $this->own('site_messages::site.request', ['message' => $message]);
    }

    /** @param callable(User): ServiceBooking $do @param array<string, mixed> $back */
    private function act(Request $request, string $number, string $done, callable $do, array $back = []): RedirectResponse
    {
        try {
            $do($request->user());
        } catch (BookingException $e) {
            return redirect()->route('services.booking', [$number] + $back)->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('services.booking', $number)->with('status', __('service_booking.done.'.$done));
    }

    /** @param array<string, mixed> $data */
    private function own(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Cache-Control', 'no-store, private');
    }
}
