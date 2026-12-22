<?php

namespace App\Modules\AiCredits\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\AiCredits\Requests\AiCreditSettingsRequest;
use App\Modules\AiCredits\Support\AiCreditSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * M32.07 Platform settings of AI credit at /admin/ai_credit_settings. Added
 * by hand: selling on or off, credits per draft and per feature, and the
 * low-balance notice. The free drafts of a month are an AI setting (M36.07).
 */
class AiCreditSettingsController extends Controller
{
    public function edit(): View
    {
        return view('ai_credits::ai_credit_settings.edit', [
            'settings' => AiCreditSettings::editable(),
            'features' => collect(AiCreditSettings::features())->mapWithKeys(fn ($f) => [$f => AiCreditSettings::featureLabel($f)])->all(),
            'free' => (int) AiSettings::get('default_monthly_requests'),
        ]);
    }

    public function update(AiCreditSettingsRequest $request): RedirectResponse
    {
        $changed = AiCreditSettings::save($request->values(), (string) $request->validated()['change_reason']);

        return redirect()->route('admin.ai_credit_settings.edit')
            ->with($changed ? 'success' : 'error', __($changed ? 'ai_credit_settings.saved' : 'ai_credit_settings.no_change'));
    }
}
