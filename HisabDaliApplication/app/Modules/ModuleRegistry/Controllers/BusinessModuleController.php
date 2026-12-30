<?php

namespace App\Modules\ModuleRegistry\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\ModuleRegistry\Requests\ModuleSettingsRequest;
use App\Modules\ModuleRegistry\Support\BusinessModules;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\ModuleRegistry\Support\ModuleRights;
use App\Modules\ModuleRegistry\Support\ModuleSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M31.03 The modules of the open business: the list, the page before a switch
 * (what comes along, what goes away), the switch and the settings of one
 * module. A manager sees the list only. Written by hand, not from hisab:crud:
 * a switch is no record that is added or edited (BusinessModules). Added by
 * hand (batch 18, whole in batch 49).
 */
class BusinessModuleController extends Controller
{
    private const MAY = 'core.registry.module.update';

    public function index(): View
    {
        $business = self::business();
        $modules = BusinessModules::offered($business);

        return view('module_registry::business_modules.index', [
            'business' => $business, 'on' => array_filter($modules, fn (array $m) => $m['on']), 'off' => array_filter($modules, fn (array $m) => ! $m['on']),
            'fixed' => BusinessModules::fixed($business), 'always' => BusinessModules::always(),
            'may' => Access::allows(self::MAY) && $business->status === 'active',
            // A switch that brings nothing along needs no page before it.
            'atOnce' => array_filter($modules, fn (array $m) => ! $m['on'] && ! $m['needs'] && ! $m['price'] && ! in_array($m['code'], ['M15', 'M36'], true) && ModuleRights::missing($business, [$m['code']]) === []),
        ]);
    }

    /** What comes along or goes away, and the button. */
    public function ask(string $code): View|RedirectResponse
    {
        $business = self::business();
        $module = self::offered($business, $code);

        if (($why = self::stops($module, $business)) !== null) {
            return self::back('error', $why);
        }

        return view('module_registry::business_modules.ask', [
            'business' => $business, 'module' => $module, 'turnOn' => ! $module['on'],
            'rights' => $module['on'] ? [] : ModuleRights::missing($business, [$code, ...$module['needs']]),
        ]);
    }

    public function update(Request $request, string $code): RedirectResponse
    {
        $business = self::business();
        self::offered($business, $code);
        $request->merge(['version' => is_string($v = $request->input('version')) ? BanglaInput::number($v) : $v]);
        $data = $request->validate(['on' => ['required', 'boolean'], 'version' => ['nullable', 'integer'], 'confirm_dependencies' => ['nullable', 'boolean'], 'rights' => ['nullable', 'boolean']]);
        $on = (bool) $data['on'];

        $result = BusinessModules::switch($business, $code, $on, isset($data['version']) ? (int) $data['version'] : null,
            (bool) ($data['confirm_dependencies'] ?? false), (bool) ($data['rights'] ?? false), $request->user());

        if ($result['done']) {
            return self::back('success', __('business_modules.done.'.($on ? 'on' : 'off'), ['name' => ModuleCatalog::name($code)]).($on && $code === 'M15' ? ' '.__('business_modules.next.M15') : ''));
        }

        $text = self::why($result['why'], $code, $result['codes'], $business);

        return in_array($result['why'], ['confirm', 'price'], true) ? redirect()->route('panel.modules.ask', $code)->with('error', $text) : self::back('error', $text);
    }

    public function settings(string $code): View
    {
        $business = self::business();

        return view('module_registry::business_modules.settings', [
            'business' => $business, 'code' => $code, 'fields' => self::fields($business, $code), 'values' => ModuleSettings::all($business, $code),
        ]);
    }

    public function saveSettings(ModuleSettingsRequest $request, string $code): RedirectResponse
    {
        $business = self::business();
        self::fields($business, $code);
        $why = ModuleSettings::save($business, $code, $request->values(), (int) $request->validated('version'));

        return $why === null
            ? self::back('success', __('business_modules.settings.saved', ['name' => ModuleCatalog::name($code)]))
            : self::back('error', self::why($why, $code, [], $business));
    }

    private static function business(): Business
    {
        return CurrentBusiness::get();
    }

    /** @return array<string, mixed> the state of a module that has a switch here */
    private static function offered(Business $business, string $code): array
    {
        return BusinessModules::offered($business)[$code] ?? abort(404);
    }

    /** The settings of a module that is on, with a switch or without. @return array<string, array<string, mixed>> */
    private static function fields(Business $business, string $code): array
    {
        $there = (BusinessModules::offered($business)[$code]['on'] ?? false) || isset(BusinessModules::fixed($business)[$code]);
        abort_unless($there && ($fields = ModuleSettings::fields($code)) !== [], 404);

        return $fields;
    }

    /** Why the other state cannot be reached now, in words, or null. */
    private static function stops(array $module, Business $business): ?string
    {
        [$why, $codes] = match (true) {
            $business->status !== 'active' => ['suspended', []],
            ! $module['on'] && $module['ai_missing'] => ['ai', []],
            ! $module['on'] && $module['blocked'] !== [] => ['blocked', $module['blocked']],
            $module['on'] && $module['needed_by'] !== [] => ['needed', $module['needed_by']],
            $module['on'] && $module['held'] > 0 => ['held', []],
            default => [null, []],
        };

        return $why === null ? null : self::why($why, $module['code'], $codes, $business);
    }

    private static function why(string $why, string $code, array $codes, Business $business): string
    {
        return __($why === 'held' ? 'business_modules.held.'.$code : 'business_modules.'.$why, [
            'name' => ModuleCatalog::name($code), 'modules' => implode(', ', array_map(ModuleCatalog::name(...), $codes)),
            'price' => $why === 'price' ? Money::show(BusinessModules::state($business, $code)['price']) : '',
            'count' => $why === 'held' ? Display::number(BusinessModules::state($business, $code)['held']) : '',
        ]);
    }

    private static function back(string $kind, string $text): RedirectResponse
    {
        return redirect()->route('panel.modules.index')->with($kind, $text);
    }
}
