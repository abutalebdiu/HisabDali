<?php

namespace App\Modules\Family\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Support\Family;
use App\Modules\Family\Support\Members;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M53.02 Whether the common costs are divided on the page of a month, and how many parts each member carries. For the head. By hand: no table. Added by hand (batch 32). */
class FamilyShareController extends Controller
{
    use FamilyPages;

    public function edit(): View
    {
        $members = Members::all(self::business(), stopped: false);

        return view('family::costs.shares', ['members' => $members, 'on' => Family::shares(self::business()), 'none' => (int) $members->sum('parts') === 0]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge(['parts' => array_map(BanglaInput::number(...), array_filter((array) $request->input('parts'), fn ($v) => is_string($v) || is_int($v)))]);
        $data = $request->validate(['on' => ['nullable', 'boolean'], 'parts' => ['array', 'max:200'], 'parts.*' => ['nullable', ...FieldRules::count(0, 100)]], attributes: ['parts.*' => __('family.fields.parts')]);
        $on = $request->boolean('on');

        if ($on && array_sum(array_map(intval(...), $data['parts'] ?? [])) === 0) {
            return back()->withInput()->withErrors(['on' => __('family.errors.no_parts')]);
        }

        Family::saveShares(self::business(), $on, array_map(intval(...), $data['parts'] ?? []));

        return redirect()->route('panel.family_costs.index')->with('success', __('family.done.shares'));
    }
}
