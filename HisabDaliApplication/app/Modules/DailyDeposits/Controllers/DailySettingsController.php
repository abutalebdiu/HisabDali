<?php

namespace App\Modules\DailyDeposits\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DailyDeposits\Requests\SettingsRequest;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\DailyDeposits\Support\DepositSms;
use App\Modules\DailyDeposits\Support\Roster;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M38 The owner's rules about the daily deposit; what an SMS costs stands above its switch. Added by hand (batch 21). */
class DailySettingsController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();

        return view('daily_deposits::settings.edit', ['settings' => DailySettings::of($business), 'example' => DepositSms::example($business), 'drivers' => Roster::on((string) $business->getKey(), DailySettings::today())->count()]);
    }

    public function update(SettingsRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        DailySettings::save($business, $request->values());

        if ($request->values()['sms'] !== 1) {
            DepositSms::forget($business);
        }

        return redirect()->route('panel.daily_deposits.settings')->with('success', __('daily_deposits.done.settings'));
    }
}
