<?php

namespace App\Modules\Farm\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assets\Support\AreaUnits;
use App\Modules\Farm\Requests\FarmRequest;
use App\Modules\Farm\Support\FarmTotals;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\Fields\CustomFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * M05.01 Farm profile (PG-A16 "আমার খামার"): the farm's name and place
 * (from the business profile, M02), the four farm facts, land totals by
 * how it is held, land under crop / planned / free, the main crops, and
 * farm photos (M34.01, owner = the business). Totals are worked out on
 * reading (FarmTotals), never stored. Added by hand.
 */
class FarmController extends Controller
{
    public function show(): View
    {
        $business = CurrentBusiness::get();
        $land = FarmTotals::land((string) $business->getKey());

        return view('farm::farm.show', [
            'business' => $business,
            'land' => $land,
            'use' => FarmTotals::use((string) $business->getKey(), $land['total']),
            'mainCrops' => FarmTotals::mainCrops((string) $business->getKey()),
            'facts' => (new FarmRequest)->customFields(),
            'unitMissing' => AreaUnits::displayUnitMissing($business),
        ]);
    }

    public function edit(): View
    {
        $request = new FarmRequest;

        return view('farm::farm.edit', [
            'business' => CurrentBusiness::get(),
            'facts' => $request->customFields(),
            'values' => $request->existing(),
        ]);
    }

    public function update(FarmRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $keys = $request->customFields()->keys()->all();
        $old = array_intersect_key((array) ($business->settings ?? []), array_flip($keys));
        $new = $request->facts();

        DB::transaction(function () use ($business, $keys, $old, $new) {
            // Only the four farm keys change; every other setting stays (FR-M02.01-04).
            $settings = array_diff_key((array) ($business->settings ?? []), array_flip($keys));
            $business->forceFill(['settings' => [...$settings, ...$new]])->save();

            $changes = [];
            foreach ($keys as $key) {
                if (($old[$key] ?? null) !== ($new[$key] ?? null)) {
                    $changes[$key] = [$old[$key] ?? null, $new[$key] ?? null];
                }
            }
            if ($changes !== []) {
                Audit::record('agri.farm.farm.updated', $business, summary: __('farm.audit.updated'), changes: $changes);
            }
        });

        return redirect()->route('panel.farm.show')->with('success', __('farm.saved'));
    }

    /** One fact as shown (option labels, Bangla digits). */
    public static function showFact($field, mixed $value): string
    {
        return CustomFields::display($field, $value);
    }
}
