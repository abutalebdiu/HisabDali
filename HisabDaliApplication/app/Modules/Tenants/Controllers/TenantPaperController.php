<?php

namespace App\Modules\Tenants\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Properties\Controllers\RentPages;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Tenants\Requests\TenantPaperRequest;
use App\Modules\Tenants\Support\TenantPapers;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * M55.01 NID, pictures and who to call of a tenant, behind
 * home.rent.tenant.papers: kept, looked at (written down each time) and
 * removed for good. Written by hand: one secret page of a person, not a
 * list (batch 33).
 */
class TenantPaperController extends Controller
{
    use RentPages;

    public function edit(RentTenancy $tenancy): Response
    {
        return self::page($tenancy, false);
    }

    /** The whole NID number and mobile, once, written in the log. */
    public function number(RentTenancy $tenancy): Response
    {
        $paper = TenantPapers::of($tenancy->party) ?? abort(404);
        TenantPapers::seen($paper, 'nid');

        return self::page($tenancy, true);
    }

    public function update(TenantPaperRequest $request, RentTenancy $tenancy): RedirectResponse
    {
        return $this->doing(function () use ($request, $tenancy) {
            TenantPapers::save(self::business(), $tenancy->party, $request->validated(), $request->pictures(), $request->dropped(), (string) $request->user()->getKey());

            return redirect()->route('panel.rent_tenants.papers', $tenancy)->with('success', __('rent_papers.done.saved'));
        }, route('panel.rent_tenants.papers', $tenancy), TenantPaperRequest::SECRET);
    }

    public function picture(RentTenancy $tenancy, string $picture): Response
    {
        return TenantPapers::show(TenantPapers::of($tenancy->party) ?? abort(404), $picture);
    }

    /** For good; the form asks for a yes. */
    public function clear(Request $request, RentTenancy $tenancy): RedirectResponse
    {
        $old = $request->input('why') === 'old';
        $back = $old ? route('panel.rent_tenants.old_papers') : route('panel.rent_tenants.papers', $tenancy);

        if (! $request->boolean('yes')) {
            return redirect()->to($back)->withErrors(['yes' => __('rent_papers.errors.yes')]);
        }

        TenantPapers::clear(self::business(), $tenancy->party, $old ? 'old' : 'asked');

        return redirect()->to($back)->with('success', __('rent_papers.done.removed'));
    }

    /** Who left, and whose papers are still here. */
    public function old(): View
    {
        return view('tenants::papers.old', ['rows' => TenantPapers::due(self::business())->take(200), 'days' => (int) RentSettings::of(self::business())['papers_days'], 'may' => self::may()]);
    }

    public function days(Request $request): RedirectResponse
    {
        $request->merge(['papers_days' => BanglaInput::digits($request->input('papers_days'))]);
        $v = $request->validate(['papers_days' => ['required', 'integer', 'min:0', 'max:'.RentSettings::get('papers_days_max')]], [], ['papers_days' => __('rent_papers.fields.papers_days')]);
        RentSettings::save(self::business(), ['papers_days' => (int) $v['papers_days']]);

        return redirect()->route('panel.rent_tenants.old_papers')->with('success', __('rent_papers.done.days', ['n' => Display::number($v['papers_days'])]));
    }

    private static function page(RentTenancy $tenancy, bool $whole): Response
    {
        $tenancy->load(['party', 'unit.house']);

        return response()->view('tenants::papers.edit', ['tenancy' => $tenancy, 'paper' => TenantPapers::of($tenancy->party), 'whole' => $whole, 'may' => self::may()])->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
