<?php

namespace App\Modules\ServiceProviders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Requests\ProviderDayOffRequest;
use App\Modules\ServiceProviders\Requests\ProviderWeekRequest;
use App\Modules\ServiceProviders\Support\Availability;
use App\Modules\ServiceProviders\Support\Providers;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M81.04 /panel/service_times: the free times of the week, days off, and what is booked already. Added by hand (batch 22). */
class ProviderTimeController extends Controller
{
    public function index(): View
    {
        $provider = Providers::of(CurrentBusiness::get());

        return view('service_providers::panel.times', [
            'provider' => $provider, 'slots' => Slots::all(), 'next' => $provider === null ? null : Availability::next($provider),
            'off' => $provider?->daysOff()->where('day', '>=', Availability::firstDay())->get() ?? collect(),
            'booked' => $provider === null ? collect() : $this->ahead($provider)->orderBy('day')->orderBy('slot')->limit(200)->get(['id', 'number', 'day', 'slot', 'state', 'service_name'])->groupBy(fn (ServiceBooking $b) => $b->day->toDateString()),
        ]);
    }

    public function week(ProviderWeekRequest $request): RedirectResponse
    {
        Providers::setWeek($this->provider(), $request->week());

        return redirect()->route('panel.service_times.index')->with('success', __('service_providers.done.week'));
    }

    public function dayOff(ProviderDayOffRequest $request): RedirectResponse
    {
        $provider = $this->provider();
        [$day, $slots] = [(string) $request->validated('day'), $request->slots()];
        Providers::setDayOff($provider, $day, $slots, $request->validated('note') ?: null);
        // A day off does not call anything off: say so when something is booked.
        $count = $this->ahead($provider)->whereDate('day', $day)->when($slots !== null, fn ($q) => $q->whereIn('slot', $slots))->count();
        $values = ['day' => Display::date(CarbonImmutable::parse($day)), 'count' => Display::number($count)];

        return redirect()->to(route('panel.service_times.index').'#off')->with($count > 0 ? 'error' : 'success', __('service_providers.done.'.($count > 0 ? 'day_booked' : 'day_off'), $values));
    }

    public function dayBack(string $day): RedirectResponse
    {
        Providers::dropDayOff($this->provider(), $day);

        return redirect()->to(route('panel.service_times.index').'#off')->with('success', __('service_providers.done.day_back'));
    }

    private function provider(): Provider
    {
        $provider = Providers::of(CurrentBusiness::get());
        abort_if($provider === null, 404);

        return $provider;
    }

    private function ahead(Provider $provider): Builder
    {
        return ServiceBooking::query()->holding()->where('service_provider_id', $provider->getKey())->where('day', '>=', Availability::firstDay());
    }
}
