<?php

namespace App\Modules\BookWarnings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BookWarnings\Models\BookWarningMute;
use App\Modules\BookWarnings\Requests\WarningSettingsRequest;
use App\Modules\BookWarnings\Support\Warnings;
use App\Modules\BookWarnings\Support\WarningSettings;
use App\Modules\BookWarnings\Support\WarningText;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M36.06 What the business wants to hear about, how strict, and what it asked to hear no more. Added by hand (batch 24). */
class BookWarningSettingsController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();
        $mutes = BookWarningMute::query()->where('until', '>=', WarningSettings::today()->toDateString())->with('creator:id,name')->orderBy('until')->orderBy('id')->limit(200)->get();

        return view('book_warnings::book_warnings.settings', [
            'settings' => WarningSettings::of($business), 'topics' => WarningSettings::possible($business), 'mutes' => $mutes, 'names' => WarningText::mutes($mutes),
        ]);
    }

    public function update(WarningSettingsRequest $request): RedirectResponse
    {
        WarningSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.book_warnings.settings')->with('success', __('book_warnings.done.settings'));
    }

    public function unmute(BookWarningMute $mute): RedirectResponse
    {
        Warnings::unmute($mute);

        return redirect()->route('panel.book_warnings.settings')->with('success', __('book_warnings.done.unmuted'));
    }
}
