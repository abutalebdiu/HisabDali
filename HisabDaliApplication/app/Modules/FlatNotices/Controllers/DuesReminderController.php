<?php

namespace App\Modules\FlatNotices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FlatNotices\Models\FlatMessage;
use App\Modules\FlatNotices\Requests\SmsPickRequest;
use App\Modules\FlatNotices\Support\BuildingSms;
use App\Modules\FlatNotices\Support\Reminders;
use App\Modules\Flats\Support\FlatSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M50.05 A kind word by SMS about dues (/panel/flat_notices/dues), and its two switches. Added by hand (batch 31). */
class DuesReminderController extends Controller
{
    use SmsPages;

    public function index(): View
    {
        $business = self::business();
        $rows = Reminders::rows($business);
        $settings = FlatSettings::of($business);

        return view('flat_notices::dues', ['rows' => $rows, 'blocks' => BuildingSms::plan($business, FlatMessage::DUES, '', $rows)['blocks'], 'on' => (bool) $settings['dues_sms'], 'monthly' => (bool) $settings['dues_monthly'], 'day' => (int) FlatSettings::get('dues_sms_day'), 'open' => BuildingSms::open()]);
    }

    public function send(SmsPickRequest $request): View|RedirectResponse
    {
        if (! Reminders::on(self::business())) {
            return back()->withErrors(['pick' => __('flat_notices.errors.sms_off')])->with('error', __('flat_notices.errors.sms_off'));
        }

        $here = route('panel.flat_notices.dues');

        return $this->sending($request, FlatMessage::DUES, '', Reminders::rows(self::business()), route('panel.flat_notices.dues.send'), $here, $here);
    }

    public function settings(Request $request): RedirectResponse
    {
        FlatSettings::save(self::business(), ['dues_sms' => $request->boolean('dues_sms'), 'dues_monthly' => $request->boolean('dues_sms') && $request->boolean('dues_monthly')]);

        return redirect()->route('panel.flat_notices.dues')->with('success', __('flat_notices.done.settings'));
    }
}
