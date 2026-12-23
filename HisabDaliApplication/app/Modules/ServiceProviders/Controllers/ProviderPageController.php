<?php

namespace App\Modules\ServiceProviders\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Membership;
use App\Modules\IdentityChecks\Support\Identity;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\Availability;
use App\Modules\ServiceProviders\Support\Offers;
use App\Support\Fields\CustomFields;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M81.05 What a buyer sees of a provider (/services/providers/{slug}), and how to become one (/services/partner). Never a mobile or an address. Added by hand (batch 22). */
class ProviderPageController extends Controller
{
    public function show(Request $request, string $slug): View
    {
        $provider = Provider::query()->seen()->where('slug', $slug)->first();
        $preview = $provider === null;

        if ($preview) {
            // The people of the business may look at their own page before it is open.
            $provider = $request->user() === null ? null : Provider::query()->where('slug', $slug)->whereIn('business_id', Membership::query()->withoutGlobalScope('business')
                ->where('user_id', $request->user()->getKey())->where('status', Membership::ACTIVE)->select('business_id'))->first();
            abort_if($provider === null, 404);
        }

        $provider->load(['areas', 'rates.category', 'business']);

        return view('service_providers::site.show', [
            'provider' => $provider, 'preview' => $preview, 'offers' => Offers::shown($provider), 'next' => $preview || $provider->resting ? null : Availability::next($provider),
            'verified' => Identity::businessVerified($provider->business), 'minutes' => (int) ServiceSettings::get('confirm_minutes'), 'canBook' => ! $preview && ! $provider->resting && (bool) ServiceSettings::get('open'),
        ]);
    }

    public function partner(Request $request): View
    {
        $businesses = $request->user()?->activeMemberships()->with('business')->get()->pluck('business')->filter()->values() ?? collect();
        $with = $businesses->first(fn (Business $b) => in_array('M81', CustomFields::modulesOn($b), true));

        return view('service_providers::site.partner', [
            'signedIn' => $request->user() !== null, 'business' => $with ?? $businesses->first(), 'moduleOn' => $with !== null, 'minutes' => (int) ServiceSettings::get('confirm_minutes'),
        ]);
    }
}
