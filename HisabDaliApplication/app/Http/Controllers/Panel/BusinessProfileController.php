<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\BusinessProfileRequest;
use App\Models\Business;
use App\Support\Access\CurrentBusiness;
use App\Support\Site\BusinessGuide;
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
    /** BR-M02.01-01: at most 10 open businesses per owner [PROPOSED, OI-32]. */
    public const MAX_BUSINESSES = 10;

    public function show(Request $request): View
    {
        $business = CurrentBusiness::get();

        return view('panel.business.show', [
            'business' => $business,
            'type' => BusinessGuide::find($business->type),
            'others' => $this->myBusinesses($request),
            'counts' => [
                'staff' => $business->memberships()->where('status', 'active')->count(),
                'modules' => $business->modules()->where('enabled', true)->count(),
            ],
            'max' => self::MAX_BUSINESSES,
        ]);
    }

    public function edit(): View
    {
        $business = CurrentBusiness::get();

        return view('panel.business.edit', ['business' => $business, 'type' => BusinessGuide::find($business->type)]);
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
            // Only the known keys (FR-M02.01-04).
            'settings' => [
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
