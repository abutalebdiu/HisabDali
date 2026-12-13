<?php

namespace App\Modules\Sales\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Modules\Sales\Requests\SalesSettingsRequest;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SalesSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * M12.05 / M12.04 Sales settings, owner only (core.business.settings.update):
 * the most discount each role may give, in percent of the bill (business
 * setting "discount_limits" => [role key => percent]), and the memo's
 * phone, footer and "total due" line. Written by hand.
 */
class SalesSettingsController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();
        $limits = SalesSettings::discountLimits($business);
        $other = (float) SalesSettings::get('discount_limit_other_roles');

        return view('sales::settings.edit', [
            'roles' => $this->roles($business)->map(fn (Role $r) => [
                'key' => DiscountLimits::roleKey($r),
                'name' => (string) (app()->getLocale() === 'en' && $r->name_en ? $r->name_en : $r->name_bn),
                'limit' => $limits[DiscountLimits::roleKey($r)] ?? $other,
            ]),
            'memo' => [
                'phone' => SalesSettings::memo($business, 'phone'),
                'footer' => SalesSettings::memo($business, 'footer'),
                'show_total_due' => (bool) SalesSettings::memo($business, 'show_total_due'),
            ],
        ]);
    }

    public function update(SalesSettingsRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $data = $request->validated();
        $before = (array) $business->settings;

        $keys = $this->roles($business)->map(fn (Role $r) => DiscountLimits::roleKey($r))->all();
        $limits = [];
        foreach ($keys as $key) {
            if (isset($data['limits'][$key])) {
                $limits[$key] = round((float) $data['limits'][$key], 2);
            }
        }

        $after = [
            ...$before,
            'discount_limits' => $limits,
            'memo_phone' => $data['memo_phone'] ?? null,
            'memo_footer' => filled($data['memo_footer'] ?? null) ? $data['memo_footer'] : null,
            'memo_show_total_due' => (bool) ($data['memo_show_total_due'] ?? false),
        ];

        $business->forceFill(['settings' => $after])->save();

        $changes = [];
        foreach (['discount_limits', 'memo_phone', 'memo_footer', 'memo_show_total_due'] as $key) {
            if (($before[$key] ?? null) !== $after[$key]) {
                $changes[$key] = ['old' => $before[$key] ?? null, 'new' => $after[$key]];
            }
        }

        Audit::record('core.sales.settings.updated', $business, summary: __('sales.settings.audit', [], 'bn'), changes: $changes, business: $business);

        return redirect()->route('panel.sales.settings')->with('success', __('sales.settings.saved'));
    }

    /** The business's roles other than the owner's (the owner has no limit). */
    private function roles($business)
    {
        return Role::query()->where('business_id', $business->getKey())
            ->where(fn ($q) => $q->whereNull('key')->orWhere('key', '!=', 'owner'))
            ->orderBy('created_at')->get();
    }
}
