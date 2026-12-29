<?php

namespace App\Modules\ChamberSerials\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ChamberFees\Support\VisitFees;
use App\Modules\ChamberPatients\Controllers\ChamberPages;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberPatients\Support\PatientGate;
use App\Modules\ChamberPatients\Support\Patients;
use App\Modules\ChamberPlaces\Support\Here;
use App\Modules\ChamberPlaces\Support\Places;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Modules\ChamberSerials\Requests\SerialRequest;
use App\Modules\ChamberSerials\Support\Desk;
use App\Modules\ChamberSerials\Support\Hours;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\ChamberSerials\Support\SerialSms;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M76.01 The queue of the day, booking, who comes again, one serial with its steps, the screen of the waiting room and the list on paper. Names only with patient.view while the gate is open. Added by hand (batch 44). */
class ChamberSerialController extends Controller
{
    use ChamberPages;

    public function index(Request $request): View
    {
        return $this->dayPage($request, ChamberSettings::today(), false);
    }

    /** Appointments for later days. */
    public function book(Request $request): View
    {
        return $this->dayPage($request, CarbonImmutable::parse(ChamberSettings::today())->addDay()->toDateString(), true);
    }

    private function dayPage(Request $request, string $else, bool $book): View
    {
        $business = self::business();
        $day = self::dayOf($request, 'day', $else);

        // Refused for a day that was chosen in the form: that day is shown, so one of its sittings can be chosen.
        if ($book && session()->has('errors') && is_string($typed = old('day')) && preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $typed = trim((string) BanglaInput::digits($typed)), $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $day = $typed;
        }

        $here = Here::at($request, $business);
        $place = $here === null ? null : (string) $here->getKey();
        $sittings = Serials::day($business, $day, $place);
        $ids = $sittings->flatMap(fn (object $s) => $s->serials)->map(fn (ChamberSerial $s) => (string) $s->getKey())->values()->all();
        [$names, $writes] = [PatientGate::names($business), PatientGate::writes($business)];
        $asked = $request->query('patient');
        $from = ChamberSettings::today();
        $to = CarbonImmutable::parse($from)->addDays((int) ChamberSettings::get('book_days') - 1)->toDateString();

        return view('chamber_serials::serials.'.($book ? 'book' : 'index'), [
            'day' => $day, 'today' => $from, 'sittings' => $sittings, 'names' => $names, 'writes' => $writes, 'record' => Access::allows('health.chamber.serial.record'), 'send' => Access::allows('health.chamber.message.send') && $names, 'key' => (string) Str::uuid(), 'place' => $here, 'sits' => $day === $from && ! $book ? Places::now($business) : null,
            'patient' => $names && is_string($asked) && ($p = Patients::find($business, $asked)) !== null && ! $p->isWiped() ? $p : null, 'family' => $names && session()->has('errors') && session('errors')->has('family') ? Patients::byMobile($business, is_string($m = old('mobile')) ? $m : null) : collect(),
            'open' => PatientGate::open($business), 'fees' => self::fees($ids), 'sms' => $names ? SerialSms::of($business, $ids) : [], 'any' => Hours::all($business, null, $place)->isNotEmpty(),
        ] + ($book ? ['days' => Hours::between($business, $from, $to, $place), 'taken' => Serials::taken($business, $from, $to, $place)] : []));
    }

    public function store(SerialRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $serial = Desk::give(self::business(), $request->values(), (string) $request->user()->getKey());

            return redirect()->to(self::place($serial->day->toDateString()))->with('success', __('chamber_serials.done.given', ['serial' => $serial->plain()]))->with('given', (string) $serial->getKey());
        });
    }

    public function show(string $serial): View
    {
        $business = self::business();
        $row = self::own($serial);
        $row->load(['patient', 'schedule', 'follows', 'followedBy']);
        $send = Access::allows('health.chamber.message.send') && PatientGate::names($business);

        return view('chamber_serials::serials.show', [
            'serial' => $row, 'names' => PatientGate::names($business), 'record' => Access::allows('health.chamber.serial.record'), 'send' => $send, 'sms' => $send ? (SerialSms::of($business, [(string) $row->getKey()])[(string) $row->getKey()] ?? []) : [],
            'today' => ChamberSettings::today(), 'key' => (string) Str::uuid(), 'fees' => self::fees([(string) $row->getKey()]), 'about' => Serials::about($row, Serials::minutes($row)),
        ]);
    }

    public function next(Request $request): RedirectResponse
    {
        $data = $request->validate(['day' => ['required', 'date_format:Y-m-d'], 'from' => ['nullable', 'date_format:H:i'], 'seen' => ['nullable', 'uuid'], 'place' => ['nullable', 'uuid']]);

        return $this->doing(function () use ($request, $data) {
            $in = Serials::next(self::business(), $data['day'], (string) ($data['from'] ?? ''), (string) $request->user()->getKey(), (string) ($data['seen'] ?? ''), Places::find(self::business(), $data['place'] ?? null)?->getKey());

            return redirect()->to(self::place($data['day']))->with('success', $in === null ? __('chamber_serials.done.nobody') : __('chamber_serials.done.next', ['serial' => $in->label()]));
        });
    }

    public function step(Request $request, string $serial): RedirectResponse
    {
        $to = $request->validate(['to' => ['required', Rule::in([ChamberSerial::WAITING, ChamberSerial::IN, ChamberSerial::DONE, ChamberSerial::ABSENT])]])['to'];

        return $this->changed(fn () => Serials::step(self::own($serial), $to, (string) $request->user()->getKey()), 'step');
    }

    public function undo(Request $request, string $serial): RedirectResponse
    {
        return $this->changed(fn () => Serials::undo(self::own($serial), (string) $request->user()->getKey()), 'undone');
    }

    public function cancel(Request $request, string $serial): RedirectResponse
    {
        $why = $request->validate(['why' => ['required', Rule::in(ChamberSerial::WHY)]], attributes: ['why' => __('chamber_serials.fields.why')])['why'];

        return $this->changed(fn () => Serials::cancel(self::own($serial), $why, (string) $request->user()->getKey()), 'cancelled');
    }

    public function move(Request $request, string $serial): RedirectResponse
    {
        $data = self::later($request);

        return $this->doing(fn () => self::to(Serials::move(self::own($serial), $data['day'], $data, (string) $request->user()->getKey()), 'moved'));
    }

    /** "আবার আসবেন": a serial of a later day that comes after this visit. */
    public function again(Request $request, string $serial): RedirectResponse
    {
        $data = self::later($request);

        return $this->doing(fn () => self::to(Serials::give(self::business(), $data + ['kind' => 'old', 'follows' => (string) self::own($serial)->getKey(), 'by_phone' => true], (string) $request->user()->getKey()), 'again'));
    }

    /** Who comes again and when, and who has not come. */
    public function coming(Request $request): View
    {
        $business = self::business();
        $here = Here::look($request, $business);
        $today = CarbonImmutable::parse(ChamberSettings::today());
        $rows = fn () => Serials::query($business)->whereNotNull('follows_id')->when($here, fn ($q) => $q->where('place_id', $here->getKey()))->with(['patient', 'follows'])->limit(300);

        return view('chamber_serials::serials.coming', [
            'ahead' => $rows()->whereBetween('day', [$today->toDateString(), $today->addDays((int) ChamberSettings::get('coming_days'))->toDateString()])->whereIn('state', ChamberSerial::OPEN)->orderBy('day')->orderBy('from_time')->orderBy('number')->get()->groupBy(fn (ChamberSerial $s) => $s->day->toDateString()),
            'missed' => $rows()->whereBetween('day', [$today->subDays(30)->toDateString(), $today->subDay()->toDateString()])->whereIn('state', [ChamberSerial::BOOKED, ChamberSerial::ABSENT])->orderByDesc('day')->orderBy('number')->get(), 'names' => PatientGate::names($business), 'place' => $here,
        ]);
    }

    /** For a TV or tablet in the waiting room: numbers only, for everybody. Of several chambers the one of the address, which stays there whatever somebody else chooses. */
    public function screen(Request $request): View
    {
        $business = self::business();
        $here = Here::given($request, $business) ?? Places::now($business) ?? Places::active($business)->first();
        $sittings = Serials::day($business, ChamberSettings::today(), $here?->getKey())->reject(fn (object $s) => $s->off)->values();
        // The sitting in which somebody is called, else the one of now, else the next.
        $now = $sittings->first(fn (object $s) => $s->in->isNotEmpty()) ?? $sittings->first(fn (object $s) => $s->until === null || $s->until >= ChamberSettings::clock()) ?? $sittings->last();

        return view('chamber_serials::serials.screen', ['business' => $business, 'place' => $here, 'sitting' => $now, 'seconds' => (int) ChamberSettings::of($business)['screen_seconds']]);
    }

    public function paper(Request $request): View
    {
        $business = self::business();
        $day = self::dayOf($request, 'day', ChamberSettings::today());
        $here = Here::given($request, $business);

        return view('chamber_serials::print.day', [
            'layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($business, 'invoice', paper: 'a4'), 'title' => __('chamber_serials.paper'), 'docNumber' => '', 'docDate' => CarbonImmutable::parse($day)->format('d-m-Y'),
            'sittings' => Serials::day($business, $day, $here?->getKey()), 'business' => $business, 'names' => PatientGate::names($business), 'back' => self::place($day),
        ]);
    }

    /** @param \Closure(): ChamberSerial $do */
    private function changed(\Closure $do, string $done): RedirectResponse
    {
        return $this->doing(function () use ($do, $done) {
            $serial = $do();

            return redirect()->to(self::place($serial->day->toDateString()))->with('success', __('chamber_serials.done.'.$done, ['serial' => $serial->label(), 'state' => __('chamber_serials.states.'.$serial->state)]));
        });
    }

    /** @return array{day: string, sitting: ?string, place: ?string, sure: bool, form_key: ?string} */
    private static function later(Request $request): array
    {
        $request->merge(['day' => self::dayOf($request, 'day', '')]);
        $data = $request->validate(['day' => ['required', ...FieldRules::planDate(), 'after_or_equal:'.ChamberSettings::today()], 'sitting' => ['nullable', 'uuid'], 'place' => ['nullable', 'uuid'], 'sure' => ['nullable', 'boolean'], 'form_key' => ['nullable', 'uuid']], attributes: (array) __('chamber_serials.fields'));

        [$sitting, $place] = [$data['sitting'] ?? null, Places::find(self::business(), $data['place'] ?? null)?->getKey()];
        // The hours in the form are those of the chamber before: whoever chooses another chamber means that one (M76.04).
        $place !== null && ($row = Hours::find(self::business(), $sitting)) !== null && Hours::place($row) !== (string) $place && $sitting = null;

        return ['day' => $data['day'], 'sitting' => $sitting, 'place' => $data['place'] ?? null, 'sure' => $request->boolean('sure'), 'form_key' => $data['form_key'] ?? null];
    }

    private static function to(ChamberSerial $serial, string $done): RedirectResponse
    {
        return redirect()->route('panel.chamber_serials.show', $serial)->with('success', __('chamber_serials.done.'.$done, ['serial' => $serial->plain()]));
    }

    /** A later day is on the page of the appointments, today and before on that of the queue. */
    private static function place(string $day): string
    {
        return $day > ChamberSettings::today() ? route('panel.chamber_serials.book', ['day' => $day]) : route('panel.chamber_serials.index', $day === ChamberSettings::today() ? [] : ['day' => $day]);
    }

    /** @param list<string> $ids @return array<string, mixed> serial id => fee (M76.02) */
    private static function fees(array $ids): array
    {
        return class_exists(VisitFees::class) && Access::allows('health.chamber.fee.view') ? VisitFees::ofMany(self::business(), $ids) : [];
    }

    private static function own(string $id): ChamberSerial
    {
        return Serials::find(self::business(), $id) ?? abort(404);
    }
}
