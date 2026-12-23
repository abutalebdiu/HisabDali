<?php

namespace App\Modules\ServiceProviders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityChecks\Support\IdentityChecks;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ProviderPaper;
use App\Modules\ServiceProviders\Requests\ProviderPaperRequest;
use App\Modules\ServiceProviders\Support\ProviderChecks;
use App\Modules\ServiceProviders\Support\ProviderPictures;
use App\Modules\ServiceProviders\Support\Providers;
use App\Modules\ServiceProviders\Support\ServiceProviderException;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** M81.10 /panel/service_checks: what is needed, what is there, what came back and why. Nobody types an NID here: the owner does that once at /account/verify. Added by hand (batch 23). */
class ProviderCheckController extends Controller
{
    public function index(Request $request): View
    {
        $provider = Providers::of(CurrentBusiness::get());

        if ($provider === null) {
            return view('service_providers::panel.checks', ['provider' => null]);
        }

        $provider->load('business');

        return view('service_providers::panel.checks', [
            'provider' => $provider, 'isOwner' => (string) $provider->business->owner_id === (string) $request->user()->getKey(), 'papers' => ProviderChecks::papers($provider), 'kinds' => ProviderChecks::kinds($provider),
            'identity' => IdentityChecks::open((string) $provider->business->owner_id)?->state ?? 'none', 'nidNeeded' => (bool) ServiceSettings::get('nid_needed'), 'skillNeeded' => (bool) ServiceSettings::get('skill_needed'),
            'missing' => $provider->isActive() || $provider->state === Provider::PAUSED ? [] : ProviderChecks::missing($provider), 'stops' => $provider->isActive() ? ProviderChecks::stops($provider) : [], 'grace' => ProviderChecks::inGrace($provider),
        ]);
    }

    public function photo(string $state): Response
    {
        $provider = $this->provider();

        return ProviderPictures::show(ProviderPaper::query()->where('service_provider_id', $provider->getKey())->where('kind', ProviderChecks::photoKind($provider))->where('state', $state)->first());
    }

    public function send(ProviderPaperRequest $request, string $kind): RedirectResponse
    {
        $data = $request->validated();

        try {
            ProviderChecks::send($this->provider(), $kind, $data['picture'], $data['number'] ?? null, $data['issued_on'] ?? null, (string) $request->user()->getKey());
        } catch (ServiceProviderException $e) {
            return $this->back($kind)->withErrors([$e->field === 'issued_on' ? 'issued_on' : 'picture' => $e->userMessage()], $kind);
        }

        return $this->back($kind)->with('success', __('service_provider_checks.done.sent', ['paper' => __('service_provider_checks.papers.'.$kind)]));
    }

    public function takeBack(string $kind): RedirectResponse
    {
        ProviderChecks::takeBack($this->provider(), $kind);

        return $this->back($kind)->with('success', __('service_provider_checks.done.taken_back', ['paper' => __('service_provider_checks.papers.'.$kind)]));
    }

    public function photoPublic(Request $request): RedirectResponse
    {
        $public = $request->boolean('public');
        ProviderChecks::photoPublic($this->provider(), $public);

        return $this->back('photo')->with('success', __('service_provider_checks.done.'.($public ? 'photo_public' : 'photo_private')));
    }

    public function terms(Request $request): RedirectResponse
    {
        try {
            $request->boolean('terms') || throw new ServiceProviderException('terms', [], 'terms');
            ProviderChecks::agree($this->provider(), (string) $request->user()->getKey());
        } catch (ServiceProviderException $e) {
            return $this->back('terms')->with('error', $e->userMessage());
        }

        return $this->back('terms')->with('success', __('service_provider_checks.done.agreed'));
    }

    private function provider(): Provider
    {
        return Providers::of(CurrentBusiness::get()) ?? abort(404);
    }

    private function back(string $part): RedirectResponse
    {
        return redirect()->to(route('panel.service_checks.index').'#'.(in_array($part, ProviderPaper::PHOTOS, true) ? 'photo' : $part));
    }
}
