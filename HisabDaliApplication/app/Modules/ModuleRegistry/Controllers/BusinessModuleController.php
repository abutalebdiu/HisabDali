<?php

namespace App\Modules\ModuleRegistry\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ModuleRegistry\Support\BusinessModules;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The owner's page for the extra parts of the software (BusinessModules). Added by hand (batch 18). */
class BusinessModuleController extends Controller
{
    public function index(): View
    {
        return view('module_registry::business_modules.index', ['modules' => BusinessModules::offered(CurrentBusiness::get())]);
    }

    public function update(Request $request, string $code): RedirectResponse
    {
        $business = CurrentBusiness::get();
        abort_unless(isset(BusinessModules::offered($business)[$code]), 404);
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $result = BusinessModules::switch($business, $code, $on);
        $names = implode(', ', array_map(ModuleCatalog::name(...), $result['codes']));

        if (! $result['done']) {
            return redirect()->route('panel.modules.index')->with('error', __('business_modules.'.($on ? 'blocked' : 'needed'), ['name' => ModuleCatalog::name($code), 'modules' => $names]));
        }

        return redirect()->route('panel.modules.index')->with('success', __('business_modules.done.'.($on ? 'on' : 'off'), ['name' => ModuleCatalog::name($code)]));
    }
}
