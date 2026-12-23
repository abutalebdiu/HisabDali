<?php

namespace App\Modules\PriceBoard\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PriceBoard\Requests\BoardSettingsRequest;
use App\Modules\PriceBoard\Support\BoardSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M29.02 The settings of the price pages (/admin/price_board). Added by hand (batch 25). */
class BoardSettingsController extends Controller
{
    public function edit(): View
    {
        return view('price_board::admin.settings', ['settings' => BoardSettings::all()]);
    }

    public function update(BoardSettingsRequest $request): RedirectResponse
    {
        BoardSettings::save($request->values());

        return redirect()->route('admin.price_board.settings')->with('success', __('price_board.admin.saved'));
    }
}
