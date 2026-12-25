<?php

namespace App\Modules\RentBills\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Properties\Support\RentSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M55.03 The day rent is paid until, notices in the app, and SMS (off at the start: they are bought). Added by hand (batch 34). */
class BillSettingsController extends Controller
{
    use BillPages;

    private const SWITCHES = ['bill_notice', 'late_notice', 'sms_receipt', 'sms_remind'];

    public function edit(): View
    {
        return view('rent_bills::settings', ['set' => RentSettings::of(self::business()), 'may' => self::may()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge(['due_day' => BanglaInput::number($request->input('due_day'))]);
        $v = $request->validate(['due_day' => ['required', ...FieldRules::count(1, 28)]] + array_fill_keys(self::SWITCHES, ['nullable', 'boolean']), attributes: (array) __('rent_bills.settings.fields'));
        RentSettings::save(self::business(), ['due_day' => (int) $v['due_day']] + collect(self::SWITCHES)->mapWithKeys(fn (string $k) => [$k => $request->boolean($k)])->all());

        return redirect()->route('panel.rent_bills.settings')->with('success', __('rent_bills.done.settings'));
    }
}
