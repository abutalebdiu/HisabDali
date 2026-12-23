<?php

namespace App\Modules\ServiceProviders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ProviderArea;
use App\Modules\ServiceProviders\Requests\ProviderAreasRequest;
use App\Modules\ServiceProviders\Requests\ProviderRequest;
use App\Modules\ServiceProviders\Support\ProviderChecks;
use App\Modules\ServiceProviders\Support\Providers;
use App\Modules\ServiceProviders\Support\ServiceProviderException;
use App\Support\Access\CurrentBusiness;
use App\Support\Site\Locations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M81.02, M81.03 /panel/service_provider: who the business is for buyers, where it goes, what is still missing, and sending it to HisabDali. Added by hand (batch 22). */
class ProviderController extends Controller
{
    public function show(Request $request): View
    {
        $business = CurrentBusiness::get();
        $provider = Providers::of($business);
        $district = $request->query('area');
        $district = is_string($district) && Locations::district($district) !== null ? $district : null;

        return view('service_providers::panel.show', [
            'business' => $business, 'provider' => $provider, 'missing' => $provider === null ? [] : [...Providers::missing($provider), ...(in_array($provider->state, [Provider::DRAFT, Provider::REFUSED], true) ? ProviderChecks::toSend($provider) : [])],
            'agreed' => $provider !== null && ProviderChecks::agreed($provider), 'isOwner' => (string) $business->owner_id === (string) $request->user()->getKey(), 'stops' => $provider?->isActive() ? ProviderChecks::stops($provider) : [], 'district' => $provider === null ? null : $district,
            'chosen' => $provider?->areas->groupBy('district')->map(fn ($rows) => $rows->map(fn (ProviderArea $a) => $a->upazila)->all())->all() ?? [],
        ]);
    }

    public function save(ProviderRequest $request): RedirectResponse
    {
        Providers::save(CurrentBusiness::get(), $request->details());

        return redirect()->route('panel.service_provider.show')->with('success', __('service_providers.done.saved'));
    }

    public function areas(ProviderAreasRequest $request): RedirectResponse
    {
        return $this->try(fn (Provider $p) => Providers::setDistrict($p, (string) $request->validated('area_district'), $request->upazilas()), 'areas');
    }

    public function rest(Request $request): RedirectResponse
    {
        $resting = $request->boolean('resting');

        return $this->try(fn (Provider $p) => Providers::rest($p, $resting), $resting ? 'resting' : 'working');
    }

    public function send(Request $request): RedirectResponse
    {
        return $this->try(fn (Provider $p) => Providers::send($p, (string) $request->user()->getKey(), $request->boolean('terms')), 'sent');
    }

    /** @param callable(Provider): mixed $do */
    private function try(callable $do, string $done): RedirectResponse
    {
        $provider = Providers::of(CurrentBusiness::get());
        abort_if($provider === null, 404);

        try {
            $do($provider);
        } catch (ServiceProviderException $e) {
            return redirect()->route('panel.service_provider.show')->with('error', $e->userMessage());
        }

        return redirect()->route('panel.service_provider.show')->with('success', __('service_providers.done.'.$done));
    }
}
