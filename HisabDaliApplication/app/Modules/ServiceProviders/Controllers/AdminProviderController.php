<?php

namespace App\Modules\ServiceProviders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityChecks\Support\Identity;
use App\Modules\IdentityChecks\Support\IdentityChecks;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ProviderPaper;
use App\Modules\ServiceProviders\Models\ServiceOffer;
use App\Modules\ServiceProviders\Requests\ProviderDecideRequest;
use App\Modules\ServiceProviders\Support\ProviderChecks;
use App\Modules\ServiceProviders\Support\ProviderRules;
use App\Modules\ServiceProviders\Support\Providers;
use App\Modules\ServiceProviders\Support\ServiceProviderException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M81.02 /admin/service_providers: who may take bookings. HisabDali looks at the page, the prices, the areas and the times; photo, skill and police clearance: AdminProviderCheckController (M81.10). Added by hand (batch 22). */
class AdminProviderController extends Controller
{
    /** The order of the tabs. */
    private const TABS = [Provider::WAITING, self::TO_CHECK, Provider::ACTIVE, Provider::PAUSED, Provider::REFUSED, Provider::DRAFT];

    /** M81.10 No state: those let in who have something to be looked at. */
    private const TO_CHECK = 'to_check';

    public function index(Request $request): View
    {
        $counts = Provider::query()->toBase()->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state');
        $counts = collect(self::TABS)->mapWithKeys(fn ($s) => [$s => $s === self::TO_CHECK ? ProviderChecks::waitingCount() : (int) ($counts[$s] ?? 0)])->all();
        $state = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : ($counts[Provider::WAITING] > 0 ? Provider::WAITING : Provider::ACTIVE);
        $search = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $providers = ($state === self::TO_CHECK ? ProviderChecks::toCheck() : Provider::query()->where('state', $state))->search($search)->with('business')->withCount(['offers' => fn ($q) => $q->where('is_on', true)])
            // Whose time to catch up ends first; those who wait: the oldest first; the others: the newest decision first.
            ->when($state === self::TO_CHECK, fn ($q) => $q->orderByRaw('grace_until asc nulls first'))
            ->when($state === Provider::WAITING, fn ($q) => $q->orderBy('applied_at'), fn ($q) => $q->orderByRaw('coalesce(decided_at, created_at) desc'))->orderBy('number')
            ->paginate((int) ProviderRules::get('per_page'))->withQueryString();

        return view('service_providers::admin.index', [
            'providers' => $providers, 'tab' => $state, 'tabs' => collect(self::TABS)->mapWithKeys(fn ($s) => [$s => __($s === self::TO_CHECK ? 'service_provider_checks.admin.tab' : 'service_providers.states.'.$s)])->all(), 'counts' => $counts, 'search' => $search,
            'marks' => ProviderChecks::marksOf($providers->items()),
        ]);
    }

    public function show(Request $request, Provider $provider): View
    {
        $provider->load(['areas', 'business.owner', 'rates']);

        return view('service_providers::admin.show', [
            'provider' => $provider, 'decisions' => Providers::decisions($provider), 'own' => Providers::isOwn($provider, (string) $request->user('admin')->getKey()), 'missing' => Providers::missing($provider),
            'offers' => $provider->offers()->with(['item.category', 'item.options', 'prices'])->get()->sortBy(fn (ServiceOffer $o) => [$o->item->category->position, $o->item->position])->values(),
            'verified' => Identity::businessVerified($provider->business), 'papers' => $provider->papers()->where('state', '!=', ProviderPaper::REPLACED)->limit(30)->get(), 'kinds' => ProviderChecks::kinds($provider), 'identity' => IdentityChecks::open((string) $provider->business->owner_id),
            'left' => $provider->state === Provider::WAITING ? ProviderChecks::missing($provider) : [], 'stops' => $provider->isActive() ? ProviderChecks::stops($provider) : [], 'moduleOn' => $provider->business->modules()->where('module', 'M81')->where('enabled', true)->exists(), 'history' => Providers::history($provider),
        ]);
    }

    public function decide(ProviderDecideRequest $request, Provider $provider): RedirectResponse
    {
        $back = redirect()->route('admin.service_providers.show', $provider);

        try {
            Providers::decide($provider, (string) $request->validated('decision'), $request->validated('reason'), (string) $request->user('admin')->getKey());
        } catch (ServiceProviderException $e) {
            return $e->field === 'reason' ? $back->withInput()->withErrors(['reason' => $e->userMessage()]) : $back->with('error', $e->userMessage());
        }

        return $back->with('success', __('service_providers.done.'.$request->validated('decision')));
    }
}
