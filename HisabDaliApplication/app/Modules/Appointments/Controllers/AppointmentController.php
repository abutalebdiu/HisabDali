<?php

namespace App\Modules\Appointments\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\AppointmentLine;
use App\Modules\Appointments\Requests\VisitRequest;
use App\Modules\Appointments\Support\DayBoard;
use App\Modules\Appointments\Support\DayPlan;
use App\Modules\Appointments\Support\Visits;
use App\Modules\Appointments\Support\VisitWords;
use App\Modules\Parties\Models\Party;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Modules\SalonServices\Support\Services;
use App\Modules\SalonServices\Support\Staff;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M42.02 The day of a salon, a new booking, one visit and its change. Added by hand (batch 26). */
class AppointmentController extends Controller
{
    use Refuses;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $day = self::day($request->query('day'));
        $visits = Visits::query($business)->where('day', $day)->orderBy('starts_at')->get();
        $plan = DayPlan::of($business, $day, null, $visits);
        $today = VisitWords::today();

        return view('appointments::appointments.index', self::choices($business) + [
            'day' => $day, 'today' => $today, 'visits' => $visits, 'plan' => $plan, 'groups' => DayBoard::groups($visits, $plan), 'grid' => DayBoard::grid($visits, $plan), 'grace' => DayBoard::grace($business),
            'unbilled' => $day === $today ? DayBoard::unbilled($business) : collect(), 'clashes' => $day >= $today ? DayBoard::clashCount($business) : 0, 'open' => SalonSettings::open($business, $day),
        ]);
    }

    /** First what and which day, then one of the times that are free with the customer. */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $again = is_string($request->query('again')) && Str::isUuid($request->query('again')) ? Appointment::query()->with('lines')->find($request->query('again')) : null;
        $lines = VisitRequest::picked($request->query('lines')) ?: self::given($again?->lines ?? collect());
        $party = is_string($request->query('party')) && Str::isUuid($request->query('party')) ? Party::query()->where('status', Party::ACTIVE)->find($request->query('party')) : ($again?->party?->status === Party::ACTIVE ? $again->party : null);

        return view('appointments::appointments.create', $this->form($business, $lines, self::day($request->query('day')), null) + ['party' => $party, 'time' => is_string($request->query('time')) ? $request->query('time') : null, 'weeks' => is_string($request->query('weeks')) ? $request->query('weeks') : null]);
    }

    public function store(VisitRequest $request): RedirectResponse
    {
        $data = $request->values();

        return $this->doing(function () use ($request, $data) {
            $done = Visits::book(CurrentBusiness::get(), $data, (string) $request->user()->getKey());
            $visit = $done['visit'];
            $fresh = $visit->wasRecentlyCreated;
            $to = redirect()->route('panel.appointments.show', $visit)->with('success', __($fresh ? 'appointments.done.booked' : 'appointments.done.before', ['day' => VisitWords::day($visit->dayText()), 'time' => VisitWords::time($visit->starts_at), 'count' => Display::number(count($done['more']) + 1)]));

            return $done['left_out'] === [] ? $to : $to->with('error', __('appointments.done.left_out', ['days' => collect($done['left_out'])->map(fn (string $d) => Display::date(CarbonImmutable::parse($d)))->implode(', ')]));
        }, route('panel.appointments.create', ['day' => $data['day'], 'lines' => $data['lines'], 'party' => $data['party_id']]));
    }

    public function walkIn(VisitRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $business = CurrentBusiness::get();
            $visit = Visits::walkIn($business, $request->values(), (string) $request->user()->getKey());
            $turn = DayPlan::of($business, $visit->dayText())->turns[(string) $visit->getKey()] ?? null;
            $words = __('appointments.done.walk_in', ['n' => Display::number($visit->serial), 'wait' => $turn === null ? '' : VisitWords::wait($turn['from'])]);

            return redirect()->to(route('panel.appointments.index').'#v-'.$visit->getKey())->with('success', $words.($turn['over'] ?? false ? ' '.__('appointments.done.after_hours') : ''));
        }, route('panel.appointments.index').'#walk-in');
    }

    public function show(Appointment $appointment): View
    {
        $business = CurrentBusiness::get();
        $appointment->load(['operation', 'party', 'lines.service', 'lines.staff', 'creator:id,name']);
        $plan = $appointment->isOpen() && $appointment->dayText() === VisitWords::today() ? DayPlan::of($business, $appointment->dayText()) : null;

        return view('appointments::appointments.show', [
            'visit' => $appointment, 'grace' => DayBoard::grace($business), 'turn' => $plan?->turns[(string) $appointment->getKey()] ?? null, 'staff' => Staff::active($business),
            'more' => $appointment->repeat_id === null ? collect() : Appointment::query()->where('repeat_id', $appointment->repeat_id)->whereKeyNot($appointment->getKey())->orderBy('day')->get(),
        ]);
    }

    public function edit(Request $request, Appointment $appointment): View|RedirectResponse
    {
        if (! $appointment->isOpen()) {
            return redirect()->route('panel.appointments.show', $appointment)->with('error', __('appointments.errors.state', ['state' => VisitWords::state($appointment->state)]));
        }

        $appointment->load(['party', 'lines.service', 'lines.staff', 'operation']);
        $planned = $appointment->state === Appointment::PLANNED;
        $lines = VisitRequest::picked($request->query('lines')) ?: self::given($appointment->lines);

        return view('appointments::appointments.edit', $this->form(CurrentBusiness::get(), $lines, $planned && $request->query('day') !== null ? self::day($request->query('day')) : $appointment->dayText(), $appointment) + ['visit' => $appointment, 'planned' => $planned]);
    }

    public function update(VisitRequest $request, Appointment $appointment): RedirectResponse
    {
        $data = $request->values();

        return $this->doing(function () use ($appointment, $data) {
            $visit = Visits::change($appointment, $data);

            return redirect()->route('panel.appointments.show', $visit)->with('success', __('appointments.done.changed'));
        }, route('panel.appointments.edit', ['appointment' => $appointment] + array_filter(['day' => $data['day'], 'lines' => $data['lines']])));
    }

    // ---------------------------------------------------------------- the form

    /** @param list<array{service_id: string, staff_id: ?string}> $lines @return array<string, mixed> */
    private function form(Business $business, array $lines, string $day, ?Appointment $visit): array
    {
        $choices = self::choices($business, $visit);
        $set = SalonSettings::of($business);
        $wishes = [];

        foreach ($lines as $line) {
            $service = $choices['services']->firstWhere('id', $line['service_id']);
            $service && $wishes[] = ['service' => $service, 'minutes' => (int) $service->minutes, 'staff' => $line['staff_id']];
        }

        $plan = $wishes === [] || $day < VisitWords::today() ? null : DayPlan::of($business, $day, $visit === null ? null : (string) $visit->getKey());

        return $choices + [
            'lines' => $lines, 'day' => $day, 'times' => $plan?->starts($wishes), 'works' => $plan?->anybodyWorks() ?? true, 'minutes' => array_sum(array_column($wishes, 'minutes')), 'open' => SalonSettings::open($business, $day),
            'last' => CarbonImmutable::now('Asia/Dhaka')->addDays((int) $set['ahead_days'])->toDateString(), 'today' => VisitWords::today(),
        ];
    }

    /** What can be picked; a visit keeps what it has, also when that is not offered any more. @return array{services: Collection<int, SalonService>, staff: Collection<int, SalonStaff>, may: bool} */
    private static function choices(Business $business, ?Appointment $visit = null): array
    {
        $services = Services::active($business);
        $staff = Staff::active($business);

        return [
            'services' => $services->concat($visit?->lines->pluck('service')->filter() ?? [])->unique('id')->values(), 'staff' => $staff->concat($visit?->lines->pluck('staff')->filter() ?? [])->unique('id')->values(),
            'may' => Access::allows('service.salon.appointment.manage'),
        ];
    }

    /** @param Collection<int, AppointmentLine> $lines @return list<array{service_id: string, staff_id: ?string}> */
    private static function given(Collection $lines): array
    {
        return $lines->map(fn (AppointmentLine $l) => ['service_id' => (string) $l->service_id, 'staff_id' => $l->any_staff ? null : $l->staff_id])->values()->all();
    }

    /** A day of the address, or today. */
    public static function day(mixed $given): string
    {
        $day = is_string($given) ? trim((string) BanglaInput::digits($given)) : '';

        return preg_match('/^20\d{2}-\d{2}-\d{2}$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) ? $day : VisitWords::today();
    }
}
