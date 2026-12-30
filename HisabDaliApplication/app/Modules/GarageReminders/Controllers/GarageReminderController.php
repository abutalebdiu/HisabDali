<?php

namespace App\Modules\GarageReminders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CarePlans\Support\CareWords;
use App\Modules\GarageReminders\Models\GarageReminder;
use App\Modules\GarageReminders\Requests\GarageReminderRequest;
use App\Modules\GarageReminders\Support\GarageSms;
use App\Modules\GarageReminders\Support\Meters;
use App\Modules\GarageReminders\Support\ReminderException;
use App\Modules\GarageReminders\Support\Reminders;
use App\Modules\GarageReminders\Support\SmsItem;
use App\Modules\GarageReminders\Support\SmsRules;
use App\Modules\GarageReminders\Support\SmsWords;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use App\Modules\GarageVehicles\Support\Vehicles;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M84.05 "পরের সার্ভিস": this week, this month, passed, by km; one that is written, changed, done or left out; telling the customer by SMS or by phone. Added by hand (batch 47). */
class GarageReminderController extends Controller
{
    public const TABS = ['week', 'month', 'over', 'km', 'closed'];

    /** One of these may write, call and press. */
    public const WORKS = ['service.garage.reminder.manage', 'service.garage.job.record'];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'week';
        $today = Reminders::today();
        // What is left to drive by the last reading; not read yet comes last.
        $meter = '(select r.km from garage_vehicle_readings r where r.vehicle_id = garage_reminders.vehicle_id order by r.read_on desc, r.created_at desc, r.id desc limit 1)';
        $query = match ($tab) {
            'week' => Reminders::waiting($business)->whereBetween('look_on', [$today, CareWords::after($today, 6, 'day')])->orderBy('look_on'),
            'month' => Reminders::waiting($business)->whereBetween('look_on', [$today, CareWords::after($today, 29, 'day')])->orderBy('look_on'),
            'over' => Reminders::waiting($business)->where('look_on', '<', $today)->orderBy('look_on'),
            'km' => Reminders::waiting($business)->whereNotNull('due_km')->orderByRaw("due_km - {$meter} asc nulls last"),
            'closed' => Reminders::query($business)->where('garage_reminders.state', '!=', GarageReminder::OPEN)->orderByDesc('updated_at'),
        };
        $rows = $query->orderBy('id')->with('vehicle.party')->paginate(30)->withQueryString();
        $page = collect($rows->items());
        $works = Access::allowsAny(self::WORKS);
        $items = $works && $tab !== 'closed' ? GarageSms::ofReminders($business, $page) : collect();

        return view('garage_reminders::index', [
            'rows' => $rows, 'tab' => $tab, 'today' => $today, 'counts' => Reminders::counts($business), 'meters' => Meters::last($page->map(fn (GarageReminder $r) => (string) $r->vehicle_id)->all()), 'works' => $works,
            'items' => $items, 'texts' => $items->map(fn (SmsItem $i) => SmsWords::text($business, $i)), 'empty' => SmsRules::on($business) && SmsRules::emptySince($business) !== null,
        ]);
    }

    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $vehicle = Vehicles::find($business, is_string($request->query('vehicle')) ? $request->query('vehicle') : null);
        $search = is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : '';

        return view('garage_reminders::create', ['vehicle' => $vehicle, 'search' => $search, 'found' => $vehicle === null && $search !== '' ? Vehicles::search($business, $search) : collect(), 'last' => $vehicle === null ? null : (Meters::last([(string) $vehicle->getKey()])[(string) $vehicle->getKey()] ?? null), 'key' => (string) Str::uuid()]);
    }

    public function store(GarageReminderRequest $request): RedirectResponse
    {
        $vehicle = Vehicles::find(CurrentBusiness::get(), $request->validated('vehicle_id'));

        if ($vehicle === null) {
            return redirect()->route('panel.garage_reminders.create')->with('error', __('garage_reminders.errors.vehicle'));
        }

        return $this->saved($request, $vehicle, null);
    }

    public function show(GarageReminder $garageReminder): View
    {
        $business = CurrentBusiness::get();
        $works = Access::allowsAny(self::WORKS);
        $item = $works && $garageReminder->isOpen() ? GarageSms::item($business, $garageReminder) : null;

        return view('garage_reminders::show', ['row' => $garageReminder->load(['vehicle.party', 'job']), 'last' => Meters::last([(string) $garageReminder->vehicle_id])[(string) $garageReminder->vehicle_id] ?? null, 'today' => Reminders::today(), 'works' => $works, 'item' => $item, 'text' => $item === null ? null : SmsWords::text($business, $item), 'key' => (string) Str::uuid()]);
    }

    public function update(GarageReminderRequest $request, GarageReminder $garageReminder): RedirectResponse
    {
        return $this->saved($request, $garageReminder->vehicle, $garageReminder);
    }

    public function close(Request $request, GarageReminder $garageReminder): RedirectResponse
    {
        $state = $request->validate(['state' => ['required', 'string', 'in:'.GarageReminder::DONE.','.GarageReminder::DROPPED]])['state'];

        return $this->doing(fn () => Reminders::close($garageReminder, $state), 'garage_reminders.done.'.$state);
    }

    public function reopen(GarageReminder $garageReminder): RedirectResponse
    {
        return $this->doing(fn () => Reminders::reopen($garageReminder), 'garage_reminders.done.reopened');
    }

    public function sms(Request $request, GarageReminder $garageReminder): RedirectResponse
    {
        return $this->doing(fn () => GarageSms::sendTo(CurrentBusiness::get(), $this->item($garageReminder), (string) $request->user()->getKey()), 'garage_sms.done.sent');
    }

    public function told(Request $request, GarageReminder $garageReminder): RedirectResponse
    {
        return $this->doing(fn () => GarageSms::told(CurrentBusiness::get(), $this->item($garageReminder), (string) $request->user()->getKey()), 'garage_sms.done.told');
    }

    public function untold(GarageReminder $garageReminder): RedirectResponse
    {
        return $this->doing(fn () => GarageSms::untold(CurrentBusiness::get(), $this->item($garageReminder)), 'garage_sms.done.untold');
    }

    /** @throws ReminderException sms_gone */
    private function item(GarageReminder $row): SmsItem
    {
        return GarageSms::item(CurrentBusiness::get(), $row) ?? throw new ReminderException('sms_gone');
    }

    private function saved(GarageReminderRequest $request, GarageVehicle $vehicle, ?GarageReminder $row): RedirectResponse
    {
        try {
            $new = Reminders::write($vehicle, $request->validated(), (string) $request->user()->getKey(), $row);
        } catch (ReminderException $e) {
            return $e->field === 'form' ? back()->withInput()->with('error', $e->userMessage()) : back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.garage_reminders.show', $new)->with('success', __('garage_reminders.done.'.($row === null ? 'created' : 'updated')));
    }

    private function doing(Closure $do, string $done): RedirectResponse
    {
        try {
            $do();
        } catch (ReminderException $e) {
            return back()->with('error', $e->userMessage());
        }

        return back()->with('success', __($done));
    }
}
