<?php

namespace App\Modules\Classifieds\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdBoosts\Models\AdPrice;
use App\Modules\Classifieds\Requests\AdSettingsRequest;
use App\Modules\Classifieds\Support\AdSettingGroups;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdSmsSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M80.14 Every rule, limit, switch and day of personal ads on one page (/admin/settings/ads), group by group. Added by hand (batch 20). */
class AdSettingsController extends Controller
{
    public function edit(Request $request): View
    {
        $reset = $request->query('reset');

        return view('classifieds::admin.settings', [
            'settings' => AdSettings::all(), 'defaults' => AdSettings::defaults(),
            // Asked once more before a group goes back.
            'reset' => is_string($reset) && isset(AdSettingGroups::ALL[$reset]) ? $reset : null,
            'prices' => AdPrice::query()->general()->where('is_active', true)->orderBy('days')->get()->groupBy('feature'),
            'others' => AdPrice::query()->where('is_active', true)->where(fn ($q) => $q->whereNotNull('ad_category_id')->orWhereNotNull('district'))->toBase()->selectRaw('feature, count(*) as n')->groupBy('feature')->pluck('n', 'feature'),
            'smsToday' => AdSmsSender::today(),
        ]);
    }

    public function update(AdSettingsRequest $request): RedirectResponse
    {
        AdSettings::save($request->values());

        return $this->to($request->group())->with('success', __('classifieds.done.settings'));
    }

    public function reset(Request $request, string $group): RedirectResponse
    {
        abort_unless(isset(AdSettingGroups::ALL[$group]), 404);
        AdSettingGroups::reset($group);

        return $this->to($group)->with('success', __('classifieds.settings.was_reset', ['group' => __('classifieds.settings.groups.'.$group.'.title')]));
    }

    private function to(?string $group): RedirectResponse
    {
        return redirect()->to(route('admin.ads.settings').($group === null ? '' : '#'.$group));
    }
}
