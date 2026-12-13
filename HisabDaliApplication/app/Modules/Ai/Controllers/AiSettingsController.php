<?php

namespace App\Modules\Ai\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Requests\AiSettingsRequest;
use App\Modules\Ai\Support\AiPrompts;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\Ai\Support\AiUsage;
use App\Modules\Ai\Support\HttpProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * AI settings (admin, PG-D03 group "AI", "AI limits" and "AI cost";
 * /admin/ai/settings). Added by hand: the emergency switch and the feature
 * switches (FR-M36.01-20), the platform default monthly limit and the
 * per-user limits, warning percents, platform budget, prices per million
 * tokens and the dollar rate. Shows which provider adapter runs and whether
 * the HTTP adapter has its environment values (never the values). Every
 * save needs a reason and is audited admin.setting.updated with old and new.
 */
class AiSettingsController extends Controller
{
    public function edit(): View
    {
        $prompts = [];
        foreach (AiSettings::list('prompt_keys') as $key) {
            $prompts[$key] = AiPrompts::active($key)?->label();
        }

        return view('ai::ai_settings.edit', [
            'settings' => AiSettings::editable(),
            'defaults' => AiSettings::defaults(),
            'provider' => (string) AiSettings::get('provider'),
            'httpReady' => HttpProvider::configured(),
            'prompts' => $prompts,
            'spent' => AiUsage::platformCost(),
            'budgetState' => AiUsage::budgetState(),
        ]);
    }

    public function update(AiSettingsRequest $request): RedirectResponse
    {
        $changes = AiSettings::save($request->values(), (string) $request->validated('change_reason'));

        return redirect()->route('admin.ai_settings.edit')->with('success', $changes === [] ? __('ai_settings.no_change') : __('ai_settings.saved'));
    }
}
