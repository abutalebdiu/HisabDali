<?php

namespace App\Modules\SalonServices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Items\Models\Item;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Requests\SalonPricesRequest;
use App\Modules\SalonServices\Requests\SalonServiceRequest;
use App\Modules\SalonServices\Support\SalonException;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Modules\SalonServices\Support\Services;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M42.01 Services of a salon and their prices: list, add, change, out of use, a first list, many prices at once, the price list on paper. Added by hand (batch 26). */
class SalonServiceController extends Controller
{
    public function index(Request $request): View
    {
        $all = Services::all(CurrentBusiness::get());
        [$on, $off] = $all->partition(fn (SalonService $s) => $s->active);
        $showOff = $request->query('show') === 'off';
        $search = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $kind = in_array($request->query('kind'), (array) SalonSettings::get('kinds'), true) ? (string) $request->query('kind') : null;
        $whom = in_array($request->query('for'), (array) SalonSettings::get('for_whom'), true) ? (string) $request->query('for') : null;
        $wanted = Item::normalizeName($search);

        return view('salon_services::services.index', [
            'groups' => ($showOff ? $off : $on)
                ->when($kind, fn ($c) => $c->where('kind', $kind))
                ->when($whom, fn ($c) => $c->filter(fn (SalonService $s) => in_array($s->for_whom, [$whom, 'all'], true)))
                ->when($wanted !== '', fn ($c) => $c->filter(fn (SalonService $s) => str_contains(Item::normalizeName($s->name_bn.' '.$s->name_en), $wanted)))
                ->groupBy('kind'),
            'any' => $all->isNotEmpty(), 'offCount' => $off->count(), 'noPrice' => $on->whereNull('price_paisa')->count(),
            'showOff' => $showOff, 'search' => $search, 'kind' => $kind, 'whom' => $whom,
            'kinds' => array_intersect_key($this->kinds(), $all->pluck('kind', 'kind')->all()),
        ]);
    }

    public function create(Request $request): View
    {
        return view('salon_services::services.form', $this->form((new SalonService)->forceFill(['is_package' => $request->boolean('package'), 'kind' => $request->boolean('package') ? 'bridal' : null])));
    }

    public function store(SalonServiceRequest $request): RedirectResponse
    {
        try {
            $service = Services::save(CurrentBusiness::get(), null, $request->details(), (string) $request->user()->getKey());
        } catch (SalonException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.salon_services.index')->with('success', __('salon_services.done.created', ['name' => $service->label()]));
    }

    public function edit(SalonService $salonService): View
    {
        return view('salon_services::services.form', $this->form($salonService->load('parts')));
    }

    public function update(SalonServiceRequest $request, SalonService $salonService): RedirectResponse
    {
        try {
            $service = Services::save(CurrentBusiness::get(), $salonService, $request->details(), (string) $request->user()->getKey());
        } catch (SalonException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.salon_services.index')->with('success', __('salon_services.done.updated', ['name' => $service->label()]));
    }

    public function off(SalonService $salonService): RedirectResponse
    {
        return $this->turn($salonService, false);
    }

    public function on(SalonService $salonService): RedirectResponse
    {
        return $this->turn($salonService, true);
    }

    public function samples(): View
    {
        return view('salon_services::services.samples', [
            'groups' => collect((array) SalonSettings::get('samples'))->groupBy('kind', true), 'kinds' => $this->kinds(),
            'have' => Services::names(CurrentBusiness::get())->flip()->all(),
        ]);
    }

    public function takeSamples(Request $request): RedirectResponse
    {
        $keys = array_values(array_filter((array) $request->input('keys', []), 'is_string'));

        if ($keys === []) {
            return back()->withErrors(['keys' => __('salon_services.errors.samples')]);
        }

        $n = Services::fromSamples(CurrentBusiness::get(), $keys, (string) $request->user()->getKey());

        return redirect()->route($n > 0 ? 'panel.salon_services.prices' : 'panel.salon_services.index')->with('success', __($n > 0 ? 'salon_services.done.samples' : 'salon_services.done.samples_none', ['n' => Display::number($n)]));
    }

    public function prices(): View
    {
        return view('salon_services::services.prices', ['groups' => Services::active(CurrentBusiness::get())->groupBy('kind')]);
    }

    public function savePrices(SalonPricesRequest $request): RedirectResponse
    {
        $n = Services::prices(CurrentBusiness::get(), $request->prices());

        return redirect()->route('panel.salon_services.index')->with('success', __($n > 0 ? 'salon_services.done.prices' : 'salon_services.done.prices_none', ['n' => Display::number($n)]));
    }

    /** The price list to hang up. */
    public function print(Request $request): View
    {
        $whom = in_array($request->query('for'), array_diff((array) SalonSettings::get('for_whom'), ['all']), true) ? (string) $request->query('for') : null;
        $services = Services::active(CurrentBusiness::get())->when($whom, fn ($c) => $c->filter(fn (SalonService $s) => in_array($s->for_whom, [$whom, 'all'], true)));
        [$priced, $bare] = $services->partition(fn (SalonService $s) => $s->price_paisa !== null);

        return view('salon_services::services.print', ['business' => CurrentBusiness::get(), 'groups' => $priced->groupBy('kind'), 'bare' => $bare->count(), 'whom' => $whom]);
    }

    private function turn(SalonService $service, bool $on): RedirectResponse
    {
        try {
            Services::setActive($service, $on);
        } catch (SalonException $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('panel.salon_services.index')->with('success', __('salon_services.done.'.($on ? 'on' : 'off'), ['name' => $service->label()]));
    }

    /** @return array<string, mixed> */
    private function form(SalonService $service): array
    {
        $own = $service->exists ? $service->parts->modelKeys() : [];

        return ['service' => $service, 'kinds' => $this->kinds(), 'whom' => collect((array) SalonSettings::get('for_whom'))->mapWithKeys(fn ($k) => [$k => __('salon_services.for_whom.'.$k)])->all(), 'own' => $own,
            'singles' => $service->is_package ? Services::all(CurrentBusiness::get())->filter(fn (SalonService $s) => ! $s->is_package && ($s->active || in_array($s->getKey(), $own, true)))->values() : collect()];
    }

    /** @return array<string, string> */
    private function kinds(): array
    {
        return collect((array) SalonSettings::get('kinds'))->mapWithKeys(fn ($k) => [$k => __('salon_services.kinds.'.$k)])->all();
    }
}
