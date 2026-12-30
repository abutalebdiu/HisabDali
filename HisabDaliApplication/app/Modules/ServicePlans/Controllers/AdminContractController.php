<?php

namespace App\Modules\ServicePlans\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServicePlans\Models\ServiceContract;
use App\Modules\ServicePlans\Models\ServicePlan;
use App\Modules\ServicePlans\Requests\ContractReasonRequest;
use App\Modules\ServicePlans\Support\ContractLists;
use App\Modules\ServicePlans\Support\ContractRules;
use App\Modules\ServicePlans\Support\Plans;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\Providers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M81.16 Yearly contracts for the admin: a list to look at, and a package taken down with a reason from the page of its provider. HisabDali is no party of a contract, so nothing in one can be changed here. Added by hand (batch 48). */
class AdminContractController extends Controller
{
    public function index(Request $request): View
    {
        $tab = in_array($request->query('status'), ContractLists::TABS, true) ? (string) $request->query('status') : 'all';
        $words = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);
        $like = '%'.addcslashes(mb_strtolower($words), '\\%_').'%';

        return view('service_plans::admin.index', ['tab' => $tab, 'words' => $words, 'counts' => ContractLists::counts(),
            'rows' => ContractLists::of($tab)->when($words !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw('lower(number) like ?', [$like])->orWhereRaw('lower(provider_name) like ?', [$like])))->with(['visits', 'payments'])->paginate((int) ContractRules::get('per_page'))->withQueryString()]);
    }

    public function show(string $number): View
    {
        return view('service_plans::admin.show', ['c' => ServiceContract::query()->with(['units', 'visits.booking', 'payments', 'provider'])->where('number', $number)->firstOrFail()]);
    }

    public function stop(ContractReasonRequest $request, string $plan): RedirectResponse
    {
        return $this->decide($request, $plan, (string) $request->validated('reason'));
    }

    public function letGo(Request $request, string $plan): RedirectResponse
    {
        return $this->decide($request, $plan, null);
    }

    private function decide(Request $request, string $plan, ?string $why): RedirectResponse
    {
        $row = ServicePlan::query()->withoutGlobalScope('business')->findOrFail($plan);
        $provider = Provider::query()->findOrFail($row->service_provider_id);
        $page = redirect()->route('admin.service_providers.show', $provider);

        // Nobody decides about their own business.
        if (Providers::isOwn($provider, (string) $request->user('admin')->getKey())) {
            return $page->with('error', __('service_contracts.errors.own_plan'));
        }

        Plans::stop($plan, $why, (string) $request->user('admin')->getKey());

        return $page->with('success', __('service_contracts.done.plan_'.($why === null ? 'let_go' : 'stopped')));
    }
}
