<?php

namespace App\Modules\Licences\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Support\DocumentTypes;
use App\Modules\Hatchery\Support\HatchSettings;
use App\Modules\Licences\Support\LicenceList;
use App\Modules\MillRuns\Support\MillKinds;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Sellers\Support\ClosedGoods;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M60.05, M61.05, M72.05 The papers a shop, mill, cold storage or brick kiln usually has. Written by hand (batch 37): the papers are those of Documents, so there is no table to generate. */
class LicenceController extends Controller
{
    public function index(): View
    {
        $business = CurrentBusiness::get();
        abort_unless(LicenceList::maySee($business), 403);
        $rows = collect(LicenceList::rows($business));

        return view('licences::licences.index', [
            'business' => $business, 'rows' => $rows->where('state', '!=', 'not_needed')->values(), 'not' => $rows->where('state', 'not_needed')->values(),
            // Batch 46 (M83.05): why medicine cannot be sold online yet, for a pharmacy.
            'online' => ModuleSwitch::on($business, 'M83') ? ClosedGoods::state($business) : null,
            'nav' => match (true) {
                ModuleSwitch::on($business, 'commerce.feed_shop') => 'feed_goods', // batch 45: the tabs of a vet clinic too
                ModuleSwitch::on($business, 'M61') => MillKinds::does($business, MillKinds::MILL) ? 'mill_runs' : 'cold_lots',
                ModuleSwitch::on($business, 'M85') => HatchSettings::has($business) ? 'hatchery' : 'fish_ponds', // batch 47 (M85.05)
                default => 'brick_seasons', // batch 43 (M72.05)
            },
        ]);
    }

    /** "আমার লাগে না", and back again. */
    public function need(Request $request, string $kind): RedirectResponse
    {
        $business = CurrentBusiness::get();
        abort_unless(LicenceList::maySee($business) && in_array($kind, LicenceList::kinds($business), true), 404);
        $needed = $request->boolean('needed');
        LicenceList::need($business, $kind, $needed);

        return redirect()->route('panel.licences.index')->with('success', __('licences.'.($needed ? 'needed_again' : 'put_away'), ['paper' => DocumentTypes::label($kind)]));
    }
}
