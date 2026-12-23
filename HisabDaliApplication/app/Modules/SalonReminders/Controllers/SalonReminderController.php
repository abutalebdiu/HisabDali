<?php

namespace App\Modules\SalonReminders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\SalonReminders\Models\SalonReminder;
use App\Modules\SalonReminders\Support\DueItem;
use App\Modules\SalonReminders\Support\DueList;
use App\Modules\SalonReminders\Support\ReminderException;
use App\Modules\SalonReminders\Support\ReminderReport;
use App\Modules\SalonReminders\Support\ReminderRules;
use App\Modules\SalonReminders\Support\Reminders;
use App\Modules\SalonReminders\Support\ReminderSettings;
use App\Modules\SalonReminders\Support\ReminderSms;
use App\Modules\SalonReminders\Support\ReminderWords;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M42.06 "আজ কাকে জানাবেন": the list of the day with a call button and the
 * text ready, and the count of a month. Whoever writes about customers may
 * work through the list; rules and SMS belong to
 * service.salon.reminder.manage. Added by hand (batch 26).
 */
class SalonReminderController extends Controller
{
    public const RULES = 'service.salon.reminder.manage';

    /** One of these opens the list. */
    public const LIST_KEYS = [self::RULES, 'service.salon.customer.manage'];

    public function index(): View
    {
        abort_unless(Access::allowsAny(self::LIST_KEYS), 403);
        $business = CurrentBusiness::get();
        $all = DueList::of($business);
        $most = (int) ReminderSettings::get('list_max');
        $items = $all->take($most);

        return view('salon_reminders::reminders.index', [
            'items' => $items, 'more' => max(0, $all->count() - $most),
            'texts' => $items->mapWithKeys(fn (DueItem $i) => [$i->key => ReminderWords::text($business, $i)]),
            'done' => Reminders::rows($business)->with(['party', 'appointment', 'by'])->where('day', ReminderSettings::today())->whereNot('state', SalonReminder::FAILED)->orderByDesc('updated_at')->limit($most)->get(),
            'running' => ReminderRules::running($business)->isNotEmpty(), 'canRules' => Access::allows(self::RULES),
            'set' => $set = ReminderSettings::of($business), 'used' => ReminderSms::used($business), 'empty' => (int) $set['sms'] === 1 && ReminderSettings::emptySince($business) !== null,
        ]);
    }

    public function mark(Request $request): RedirectResponse
    {
        abort_unless(Access::allowsAny(self::LIST_KEYS), 403);
        $state = (string) $request->input('state');

        try {
            Reminders::mark(CurrentBusiness::get(), mb_substr((string) $request->input('key'), 0, 160), $state, $request->user());
        } catch (ReminderException $e) {
            return redirect()->route('panel.salon_reminders.index')->with('error', $e->userMessage());
        }

        return redirect()->route('panel.salon_reminders.index')->with('success', __('salon_reminders.done.'.$state));
    }

    public function undo(SalonReminder $reminder): RedirectResponse
    {
        abort_unless(Access::allowsAny(self::LIST_KEYS), 403);
        $back = redirect()->route('panel.salon_reminders.index');

        return Reminders::undo($reminder) ? $back->with('success', __('salon_reminders.done.undone')) : $back->with('error', __('salon_reminders.errors.undo'));
    }

    public function report(Request $request): View
    {
        $month = (string) BanglaInput::digits((string) $request->query('month'));
        $now = ReminderSettings::now();
        $month = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $month) === 1 && $month <= $now->format('Y-m') ? $month : $now->format('Y-m');

        return view('salon_reminders::reminders.report', ReminderReport::of(CurrentBusiness::get(), $month) + ['month' => $month, 'today' => $now]);
    }
}
