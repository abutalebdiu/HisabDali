<?php

namespace App\Modules\CoopMembers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CoopMembers\Models\CoopGroup;
use App\Modules\CoopMembers\Models\CoopMember;
use App\Modules\CoopMembers\Requests\GroupRequest;
use App\Modules\CoopMembers\Requests\RulesRequest;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Groups;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M49.01 The rules of the association (/panel/coop_members/settings) and its own list of groups (/panel/coop_members/groups). Added by hand (batch 30). */
class RulesController extends Controller
{
    use CoopPages;

    public function edit(): View
    {
        $business = self::business();

        return view('coop_members::settings', ['s' => CoopSettings::of($business), 'today' => CoopSettings::today(),
            // Section 9: the word is for registered ones only; a hint while it is not said to be one.
            'nameHint' => ! CoopSettings::registered($business) && preg_match('/সমবায়|সমবায়|co-?operative/iu', (string) $business->name) === 1]);
    }

    public function update(RulesRequest $request): RedirectResponse
    {
        CoopSettings::save(self::business(), $request->values());

        return redirect()->route('panel.coop_members.settings')->with('success', __('coop_members.done.settings'));
    }

    public function groups(): View
    {
        $business = self::business();

        return view('coop_members::groups', ['groups' => Groups::active($business), 'counts' => CoopMember::query()->whereNotNull('group_id')->groupBy('group_id')->selectRaw('group_id, count(*) as n')->pluck('n', 'group_id')]);
    }

    public function saveGroup(GroupRequest $request, ?CoopGroup $group = null): RedirectResponse
    {
        return $this->trying(function () use ($request, $group) {
            $v = $request->validated();
            $saved = Groups::save(self::business(), $group === null || ! $group->exists ? null : (string) $group->getKey(), $v['name'], ($v['collect_day'] ?? null) === null ? null : (int) $v['collect_day']);

            return redirect()->route('panel.coop_members.groups')->with('success', __('coop_members.done.group', ['name' => $saved->name]));
        }, route('panel.coop_members.groups'));
    }

    public function archiveGroup(CoopGroup $group): RedirectResponse
    {
        Groups::archive(self::business(), $group);

        return redirect()->route('panel.coop_members.groups')->with('success', __('coop_members.done.group_away', ['name' => $group->name]));
    }
}
