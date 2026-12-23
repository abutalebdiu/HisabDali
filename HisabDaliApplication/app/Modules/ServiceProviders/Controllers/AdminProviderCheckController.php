<?php

namespace App\Modules\ServiceProviders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ProviderPaper;
use App\Modules\ServiceProviders\Requests\ProviderGraceRequest;
use App\Modules\ServiceProviders\Requests\ProviderRefuseRequest;
use App\Modules\ServiceProviders\Requests\ProviderSkillRequest;
use App\Modules\ServiceProviders\Support\ProviderChecks;
use App\Modules\ServiceProviders\Support\ProviderPictures;
use App\Modules\ServiceProviders\Support\ServiceProviderException;
use App\Support\Audit\Audit;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** M81.10 What an admin decides on the papers and the skill of a provider, on its page at /admin/service_providers/{id}. Added by hand (batch 23). */
class AdminProviderCheckController extends Controller
{
    public function paper(Provider $provider, string $paper): Response
    {
        $row = $this->of($provider, $paper);
        // Nothing to see is nothing to write down.
        $row->file_path !== null && Audit::record('admin.service_provider.paper_viewed', $provider, summary: __('service_provider_checks.audit.paper_viewed', ['number' => $provider->number, 'paper' => __('service_provider_checks.papers.'.$row->kind, [], 'bn')], 'bn'), meta: ['kind' => $row->kind], business: (string) $provider->business_id);

        return ProviderPictures::show($row);
    }

    public function pass(Request $request, Provider $provider, string $paper): RedirectResponse
    {
        return $this->act($request, $provider, 'papers', __('service_provider_checks.done.passed'), fn (string $admin) => ProviderChecks::pass($this->of($provider, $paper), $admin));
    }

    public function refuse(ProviderRefuseRequest $request, Provider $provider, string $paper): RedirectResponse
    {
        return $this->act($request, $provider, 'papers', __('service_provider_checks.done.refused'), fn (string $admin) => ProviderChecks::refuse($this->of($provider, $paper), (string) $request->validated('reason'), $request->validated('note') ?: null, $admin));
    }

    public function skill(ProviderSkillRequest $request, Provider $provider): RedirectResponse
    {
        $kind = (string) $request->validated('kind');

        return $this->act($request, $provider, 'skill', __('service_provider_checks.done.skill', ['kind' => (string) ServiceCategory::query()->find($kind)?->label()]),
            fn (string $admin) => ProviderChecks::skill($provider, $kind, $request->validated('result') === '1', (string) $request->validated('how'), $request->validated('note') ?: null, $admin));
    }

    public function grace(ProviderGraceRequest $request, Provider $provider): RedirectResponse
    {
        return $this->act($request, $provider, 'checks', __('service_provider_checks.done.grace'), fn (string $admin) => ProviderChecks::grace($provider, (string) $request->validated('grace_until'), $admin));
    }

    private function of(Provider $provider, string $paper): ProviderPaper
    {
        return ProviderPaper::query()->where('service_provider_id', $provider->getKey())->whereKey($paper)->firstOrFail();
    }

    /** @param Closure(string): mixed $do */
    private function act(Request $request, Provider $provider, string $part, string $done, Closure $do): RedirectResponse
    {
        $back = redirect()->to(route('admin.service_providers.show', $provider).'#'.$part);

        try {
            $do((string) $request->user('admin')->getKey());
        } catch (ServiceProviderException $e) {
            return $back->with('error', $e->userMessage());
        }

        return $back->with('success', $done);
    }
}
