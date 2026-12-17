<?php

namespace App\Modules\Quotations\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Quotations\Requests\QuotationSettingsRequest;
use App\Modules\Quotations\Support\QuotationSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * M12.07 The owner's quotation settings (core.business.settings.update):
 * days a new quotation is valid (businesses.settings.quotation_valid_days)
 * and the terms it starts with (quotation_terms). Written by hand.
 */
class QuotationSettingsController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();

        return view('quotations::settings.edit', [
            'validDays' => QuotationSettings::validDays($business),
            'terms' => QuotationSettings::terms($business),
            'range' => QuotationSettings::range('valid_days_range'),
            'termsMax' => (int) QuotationSettings::get('terms_max'),
        ]);
    }

    public function update(QuotationSettingsRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $data = $request->validated();
        $before = (array) $business->settings;

        $after = [
            ...$before,
            'quotation_valid_days' => (int) $data['valid_days'],
            'quotation_terms' => filled($data['terms'] ?? null) ? (string) $data['terms'] : null,
        ];

        $business->forceFill(['settings' => $after])->save();

        $changes = [];
        foreach (['quotation_valid_days', 'quotation_terms'] as $key) {
            if (($before[$key] ?? null) !== $after[$key]) {
                $changes[$key] = ['old' => $before[$key] ?? null, 'new' => $after[$key]];
            }
        }

        Audit::record('core.sales.quotation_settings.updated', $business, summary: __('quotations.settings.audit', [], 'bn'), changes: $changes, business: $business);

        return redirect()->route('panel.quotations.settings')->with('success', __('quotations.settings.saved'));
    }
}
