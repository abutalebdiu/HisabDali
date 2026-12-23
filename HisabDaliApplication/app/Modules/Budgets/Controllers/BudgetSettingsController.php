<?php

namespace App\Modules\Budgets\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Budgets\Requests\BudgetSettingsRequest;
use App\Modules\Budgets\Support\BudgetSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M23.07 When the business wants to be warned. Added by hand (batch 23). */
class BudgetSettingsController extends Controller
{
    public function edit(): View
    {
        return view('budgets::budgets.settings', ['settings' => BudgetSettings::of(CurrentBusiness::get())]);
    }

    public function update(BudgetSettingsRequest $request): RedirectResponse
    {
        BudgetSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.budgets.settings')->with('success', __('budgets.done.settings'));
    }
}
