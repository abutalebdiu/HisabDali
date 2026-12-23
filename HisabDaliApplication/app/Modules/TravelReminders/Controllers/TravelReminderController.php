<?php

namespace App\Modules\TravelReminders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\Party;
use App\Modules\TravelBookings\Support\DueList;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelReminders\Models\TravelMessage;
use App\Modules\TravelReminders\Support\Ahead;
use App\Modules\TravelReminders\Support\Consents;
use App\Modules\TravelReminders\Support\ReminderException;
use App\Modules\TravelReminders\Support\ReminderSettings;
use App\Modules\TravelReminders\Support\Telling;
use App\Modules\TravelReminders\Support\TellItem;
use App\Modules\TravelReminders\Support\TellSms;
use App\Modules\TravelReminders\Support\TellWords;
use App\Modules\TravelReminders\Support\Told;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M44.06 What is ahead of an agency on one page, what is missing in a group,
 * and "বলতে হবে" with a call button and the text to copy. Mobiles only for
 * those who do the work of the day. Added by hand (batch 28).
 */
class TravelReminderController extends Controller
{
    /** One of these may press "told" and ask for the yes. */
    public const WORKS = ['service.travel.reminder.manage', 'service.travel.booking.manage'];

    /** One of these sees mobiles, as on the page of instalments. */
    private const CALLS = [...self::WORKS, 'service.travel.money.receive'];

    /** Travellers whose papers end, shown on the page; the rest is one press away. */
    private const ENDING = 30;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $set = ReminderSettings::of($business);
        $spans = (array) ReminderSettings::get('ahead');
        $days = in_array((int) $request->query('days'), $spans, true) ? (int) $request->query('days') : max([...ReminderSettings::steps($set), (int) $spans[0]]);
        $names = Access::allows('service.travel.traveller.view');

        return view('travel_reminders::index', [
            'days' => $days, 'spans' => array_values(array_unique([...$spans, $days])), 'set' => $set, 'leaving' => Ahead::leaving($business, $days), 'returning' => Ahead::returning($business, $days), 'names' => $names,
            'ending' => $names ? Ahead::ending($business, (int) $set['ending_days'], self::ENDING) : collect(), 'dues' => DueList::sums(DueList::open($business)), 'tell' => Telling::of($business)->count(),
            'call' => Access::allowsAny(self::CALLS), 'today' => ReminderSettings::today(),
        ]);
    }

    /** What is still missing for whom; ?print=1 is the paper. */
    public function group(Request $request, TravelGroup $travelGroup): View
    {
        $business = CurrentBusiness::get();
        $travelGroup->load(['package', 'operation']);
        $rows = Ahead::missing($business, $travelGroup);

        return view($request->boolean('print') ? 'travel_reminders::group_print' : 'travel_reminders::group', [
            'business' => $business, 'group' => $travelGroup, 'rows' => $rows, 'people' => array_sum(array_map(fn (array $r) => count($r['rows']), $rows)), 'call' => Access::allowsAny(self::CALLS),
        ]);
    }

    public function tell(): View
    {
        $business = CurrentBusiness::get();
        $most = (int) ReminderSettings::get('list_max');
        $all = Telling::of($business);
        $items = $all->take($most);
        $works = Access::allowsAny(self::WORKS);

        return view('travel_reminders::tell', [
            'items' => $items, 'more' => $all->count() > $most, 'texts' => $works ? $items->mapWithKeys(fn (TellItem $i) => [$i->key() => TellWords::text($business, $i)]) : collect(),
            'done' => Telling::rows($business)->with(['party', 'by', 'booking.group'])->where('day', ReminderSettings::today())->whereNot('state', TravelMessage::FAILED)->orderByDesc('updated_at')->limit($most)->get(),
            'works' => $works, 'set' => $set = ReminderSettings::of($business), 'used' => TellSms::used($business), 'empty' => (int) $set['sms'] === 1 && ReminderSettings::emptySince($business) !== null,
        ]);
    }

    public function mark(Request $request): RedirectResponse
    {
        abort_unless(Access::allowsAny(self::WORKS), 403);
        $text = fn (string $key, int $max) => is_string($request->input($key)) ? mb_substr($request->input($key), 0, $max) : '';
        $state = $text('state', 10);

        try {
            abort_unless(Str::isUuid($text('booking', 36)), 404);
            Told::mark(CurrentBusiness::get(), $text('booking', 36), $text('kind', 10), $text('about', 10), $state, $request->user());
        } catch (ReminderException $e) {
            return redirect()->route('panel.travel_reminders.tell')->with('error', $e->userMessage());
        }

        return redirect()->route('panel.travel_reminders.tell')->with('success', __('travel_reminders.done.'.$state));
    }

    public function undo(TravelMessage $message): RedirectResponse
    {
        abort_unless(Access::allowsAny(self::WORKS), 403);
        $back = redirect()->route('panel.travel_reminders.tell');

        return Told::undo($message) ? $back->with('success', __('travel_reminders.done.undone')) : $back->with('error', __('travel_reminders.errors.undo'));
    }

    /** The customer says yes or no: from the list or the page of a booking. */
    public function consent(Request $request, Party $party): RedirectResponse
    {
        abort_unless(Access::allowsAny(self::WORKS), 403);
        Consents::set(CurrentBusiness::get(), (string) $party->getKey(), $request->boolean('yes'), (string) $request->user()->getKey());

        return back()->with('success', __('travel_reminders.done.'.($request->boolean('yes') ? 'yes' : 'no'), ['name' => $party->name]));
    }
}
