<?php

namespace App\Modules\Settings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Settings\Requests\ShopRulesRequest;
use App\Modules\Settings\ShopRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * M19.09 Shop rules: delivery charges by area, same-upazila rate, charge per
 * seller or per product, free delivery, sale area per category (M15.13) and
 * the vehicle listing fee (M15.14). The shop reads them through ShopRules.
 */
class ShopRulesController extends Controller
{
    public function edit(): View
    {
        return view('settings::settings.shop', [
            'rules' => ShopRules::all(),
            'defaults' => ShopRules::defaults(),
            'categories' => ShopRulesRequest::editableCategories(),
        ]);
    }

    public function update(ShopRulesRequest $request): RedirectResponse
    {
        ShopRules::save($request->rulesToSave());

        return redirect()->route('admin.settings.shop')->with('success', __('settings.shop.saved'));
    }

    /** Back to the starting values: 50 / 100 / 150, everything else off. */
    public function reset(): RedirectResponse
    {
        ShopRules::save(ShopRules::defaults());

        return redirect()->route('admin.settings.shop')->with('success', __('settings.shop.reset_done'));
    }
}
