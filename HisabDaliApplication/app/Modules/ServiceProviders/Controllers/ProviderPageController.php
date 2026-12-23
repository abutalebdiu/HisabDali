<?php

namespace App\Modules\ServiceProviders\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Membership;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ServiceOffer;
use App\Modules\ServiceProviders\Support\Availability;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\ServiceProviders\Support\ProviderChecks;
use App\Modules\ServiceProviders\Support\ProviderRules;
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
        // Resting, or stopped for what it owes HisabDali (batch 23): the page stays, nobody can book.
        $takes = $preview ? ! $provider->resting : $provider->isBookable();

        $offers = Offers::shown($provider, $preview);
        $marks = ProviderChecks::marks($provider);
        $passed = $marks['identity'] ? ProviderChecks::passedKinds($provider) : [];

        return view('service_providers::site.show', [
            'provider' => $provider, 'preview' => $preview, 'offers' => $offers, 'next' => $preview || ! $takes || $offers->isEmpty() ? null : Availability::next($provider),
            'passed' => $passed, 'verified' => $offers->isNotEmpty() && $offers->every(fn (ServiceOffer $o) => isset($passed[(string) $o->item->service_category_id])), 'policeOn' => $marks['police_on'],
            'photo' => $provider->photo_public && ! $preview && ProviderChecks::photo($provider) !== null, 'minutes' => (int) ServiceSettings::get('confirm_minutes'), 'takes' => $takes, 'canBook' => ! $preview && $takes && (bool) ServiceSettings::get('open'),
        ]);
    }

    public function partner(Request $request): View
    {
        $businesses = $request->user()?->activeMemberships()->with('business')->get()->pluck('business')->filter()->values() ?? collect();
        $with = $businesses->first(fn (Business $b) => in_array('M81', CustomFields::modulesOn($b), true));

        return view('service_providers::site.partner', [
            'checks' => $this->checkWords(), 'monthly' => ServiceSettings::get('monthly_fee_on') ? (int) ServiceSettings::get('monthly_fee_paisa') : 0,
            'signedIn' => $request->user() !== null, 'business' => $with ?? $businesses->first(), 'moduleOn' => $with !== null, 'minutes' => (int) ServiceSettings::get('confirm_minutes'),
        ]);
    }

    /** M81.10 /services/provider-terms: a draft until a lawyer looked at it (Plan 08). */
    public function terms(): View
    {
        return view('service_providers::site.terms', ['version' => (string) ProviderRules::get('terms_version')]);
    }

    /** What a new provider has to bring, by the admin's rules of today. @return array{checks: string, skill: string} */
    private function checkWords(): array
    {
        $police = ProviderChecks::policeRule() ? 'police_needed' : (ServiceCategory::query()->where('is_active', true)->where('police_required', true)->exists() ? 'police_some' : 'police_optional');
        $words = fn (string $key) => (string) __('service_providers.partner.check_parts.'.$key);

        return ['checks' => implode(' ', array_map($words, [...(ServiceSettings::get('nid_needed') ? ['nid'] : []), 'photo', $police])), 'skill' => $words(ServiceSettings::get('skill_needed') ? 'skill' : 'no_skill')];
    }
}
