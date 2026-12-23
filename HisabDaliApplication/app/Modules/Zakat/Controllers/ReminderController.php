<?php

namespace App\Modules\Zakat\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Zakat\Models\ZakatSheet;
use App\Modules\Zakat\Requests\ReminderRequest;
use App\Modules\Zakat\Support\Reminders;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;

/** M13.19 The day somebody wants to be reminded, always one's own. Added by hand (batch 26). */
class ReminderController extends Controller
{
    public function update(ReminderRequest $request): RedirectResponse
    {
        $day = $request->day();
        Reminders::set($request->user(), $request->validated('kind') === ZakatSheet::BUSINESS ? CurrentBusiness::get() : null, $day);

        return redirect()->to(route('panel.zakat.index').'#reminders')->with('success', $day === null ? __('zakat.done.reminder_off') : __('zakat.done.reminder', ['day' => Display::date(Carbon::parse($day))]));
    }
}
