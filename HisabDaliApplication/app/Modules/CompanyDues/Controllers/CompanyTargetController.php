<?php

namespace App\Modules\CompanyDues\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CompanyDues\Models\CompanyTarget;
use App\Modules\CompanyDues\Requests\CompanyTargetRequest;
use App\Modules\CompanyDues\Support\Companies;
use App\Modules\CompanyDues\Support\Targets;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M60.03 Targets a company sets for a shop. Written by hand (batch 36). */
class CompanyTargetController extends Controller
{
    use CompanyRefuses;

    public function create(string $party): View
    {
        return view('company_dues::targets.create', ['company' => Companies::find(CurrentBusiness::get(), $party), 'target' => new CompanyTarget, 'spans' => Targets::spans(), 'formKey' => (string) Str::uuid()]);
    }

    public function store(CompanyTargetRequest $request, string $party): RedirectResponse
    {
        $business = CurrentBusiness::get();
        Targets::add($business, Companies::find($business, $party), $request->validated(), (string) $request->user()->getKey());

        return redirect()->route('panel.company_dues.show', $party)->with('success', __('company_dues.target.saved'));
    }

    public function edit(string $party, string $target): View
    {
        $business = CurrentBusiness::get();

        return view('company_dues::targets.edit', ['company' => Companies::find($business, $party), 'target' => Targets::find($business, $party, $target), 'spans' => Targets::spans()]);
    }

    public function update(CompanyTargetRequest $request, string $party, string $target): RedirectResponse
    {
        Targets::change(Targets::find(CurrentBusiness::get(), $party, $target), $request->validated());

        return redirect()->route('panel.company_dues.show', $party)->with('success', __('company_dues.target.saved'));
    }

    public function destroy(string $party, string $target): RedirectResponse
    {
        return $this->doing(function () use ($party, $target) {
            $business = CurrentBusiness::get();
            Targets::remove($business, Targets::find($business, $party, $target));

            return redirect()->route('panel.company_dues.show', $party)->with('success', __('company_dues.target.removed'));
        });
    }
}
