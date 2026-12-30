<?php

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Requests\BusinessProfileRequest;
use App\Models\Business;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M02.01 Business details (PG-W21 "ব্যবসার তথ্য", app PG-A61): view and
 * edit the open business, and see the person's other businesses with a
 * way to start a new one. The type is fixed after creation (FR-M02.01-06).
 */
class BusinessProfileController extends Controller
{
    // BR-M02.01-01: most open businesses per owner, config('hisabdali.business.max_per_owner') [PROPOSED, OI-32].

    public function show(Request $request): View
    {
        $business = CurrentBusiness::get();

        return view('business::business.show', [
            'business' => $business,
            'type' => BusinessTypeCatalog::guide($business->type),
            'others' => $this->myBusinesses($request),
            'counts' => [
                'staff' => $business->memberships()->where('status', 'active')->count(),
                'modules' => $business->modules()->where('enabled', true)->count(),
            ],
            'max' => config('hisabdali.business.max_per_owner'),
        ]);
    }

    public function edit(): View
    {
        $business = CurrentBusiness::get();

        return view('business::business.edit', ['business' => $business, 'type' => BusinessTypeCatalog::guide($business->type)]);
    }

    public function update(BusinessProfileRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $data = $request->validated();

        $business->fill([
            'name' => $data['name'],
            'district' => $data['district'],
            'upazila' => $data['upazila'],
            'address' => $data['address'] ?? null,
            'lat' => $data['lat'] ?? null,
            'lng' => $data['lng'] ?? null,
            // Only the keys this form owns change (FR-M02.01-04); keys other
            // modules keep in settings (farm facts, stock rules ...) stay.
            'settings' => [
                ...(array) ($business->settings ?? []),
                'document_language' => $data['document_language'],
                'reversal_needs_owner_approval' => $request->boolean('reversal_needs_owner_approval'),
                'low_stock_alert' => $request->boolean('low_stock_alert'),
            ],
        ])->save();

        return redirect()->route('panel.business.show')->with('success', __('business.saved'));
    }

    /** Businesses this person works in, the open one first. */
    private function myBusinesses(Request $request)
    {
        return $request->user()->activeMemberships()
            ->with(['business', 'role'])
            ->get()
            ->sortBy(fn ($m) => $m->business_id === CurrentBusiness::id() ? 0 : 1)
            ->values();
    }
}
