<?php

namespace App\Modules\ChamberSerials\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Schedule;
use App\Modules\ChamberPatients\Controllers\ChamberPages;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberPatients\Support\PatientGate;
use App\Modules\ChamberPlaces\Support\Here;
use App\Modules\ChamberPlaces\Support\Places;
use App\Modules\ChamberSerials\Requests\ChamberSettingRequest;
use App\Modules\ChamberSerials\Requests\SittingRequest;
use App\Modules\ChamberSerials\Support\Hours;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M76.01 When the doctor sits, days off, and the rules of the SMS on serials. Added by hand (batch 44). */
class ChamberHourController extends Controller
{
    use ChamberPages;

    public function index(): View
    {
        $business = self::business();

        return view('chamber_serials::hours.index', ['sittings' => Hours::all($business), 'changes' => Hours::changes($business, ChamberSettings::today()), 'settings' => ChamberSettings::of($business), 'open' => PatientGate::open($business), 'today' => ChamberSettings::today(), 'several' => Places::on($business)]);
    }

    public function create(Request $request): View
    {
        return view('chamber_serials::hours.form', ['sitting' => null, 'first' => ChamberSettings::today(), 'places' => Places::options(self::business()), 'place' => Here::at($request, self::business())]);
    }

    public function store(SittingRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            Hours::write(self::business(), $request->values(), (string) $request->user()->getKey());

            return self::done('written');
        });
    }

    public function edit(string $sitting): View
    {
        $row = self::own($sitting);

        return view('chamber_serials::hours.form', ['sitting' => $row, 'first' => max(ChamberSettings::today(), $row->starts_on->toDateString()), 'places' => [], 'place' => Places::find(self::business(), Hours::place($row))]);
    }

    public function update(SittingRequest $request, string $sitting): RedirectResponse
    {
        return $this->doing(function () use ($request, $sitting) {
            Hours::change(self::own($sitting), $request->values(), (string) $request->user()->getKey(), $request->boolean('sure'));

            return self::done('changed');
        });
    }

    public function stop(Request $request, string $sitting): RedirectResponse
    {
        $request->merge(['last' => is_string($v = $request->input('last')) ? trim((string) BanglaInput::digits($v)) : $v]);
        $last = $request->validate(['last' => ['required', ...FieldRules::planDate(), 'after_or_equal:'.ChamberSettings::today()]], attributes: ['last' => __('chamber_hours.fields.last')])['last'];

        return $this->doing(function () use ($request, $sitting, $last) {
            Hours::stop(self::own($sitting), $last, $request->boolean('sure'));

            return self::done('stopped');
        });
    }

    /** A day off, or another time on one day. */
    public function day(Request $request): View
    {
        $day = self::dayOf($request, 'day', ChamberSettings::today());

        return view('chamber_serials::hours.day', ['day' => $day, 'sittings' => Hours::on(self::business(), $day), 'today' => ChamberSettings::today(), 'places' => Places::options(self::business())]);
    }

    public function off(Request $request): RedirectResponse
    {
        $fix = fn (string $k) => is_string($v = $request->input($k)) ? trim((string) BanglaInput::digits($v)) : $v;
        $request->merge(['day' => $fix('day'), 'last' => $fix('last'), 'from' => $fix('from'), 'until' => $fix('until')]);
        $day = [...FieldRules::planDate(), 'after_or_equal:'.ChamberSettings::today()];
        $data = $request->validate([
            'day' => ['required', ...$day], 'last' => ['nullable', ...$day, 'after_or_equal:day'], 'sitting' => ['nullable', 'uuid'], 'what' => ['required', 'in:off,moved'], 'why' => ['nullable', ...FieldRules::shortText(60)],
            'from' => ['nullable', 'required_if:what,moved', 'date_format:H:i'], 'until' => ['nullable', 'required_if:what,moved', 'date_format:H:i'], 'sure' => ['nullable', 'boolean'], 'place' => ['nullable', 'uuid'],
        ], attributes: (array) __('chamber_hours.fields'));

        return $this->doing(function () use ($request, $data) {
            $sure = $request->boolean('sure');

            if ($data['what'] === 'moved' || filled($data['sitting'] ?? null)) {
                // Of several chambers only the hours of the one that was chosen (M76.04).
                $only = Hours::on(self::business(), $data['day'], Places::find(self::business(), $data['place'] ?? null)?->getKey());
                $row = filled($data['sitting'] ?? null) ? self::own($data['sitting']) : ($only->count() === 1 ? $only->first()->schedule : throw new ChamberException($only->isEmpty() ? 'not_a_day' : 'which', [], $only->isEmpty() ? 'day' : 'sitting', 'chamber_hours'));
                Hours::off($row, $data['day'], $data['why'] ?? null, $data['what'] === 'moved' ? ['from' => $data['from'], 'until' => $data['until']] : null, $sure);
            } else {
                Hours::closed(self::business(), $data['day'], $data['last'] ?? $data['day'], $data['why'] ?? null, $sure, Places::find(self::business(), $data['place'] ?? null)?->getKey());
            }

            return self::done($data['what']);
        });
    }

    public function back(Request $request, string $sitting): RedirectResponse
    {
        return $this->doing(function () use ($request, $sitting) {
            Hours::offBack(self::own($sitting), self::dayOf($request, 'day', ''));

            return self::done('back');
        });
    }

    public function settings(ChamberSettingRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            ChamberSettings::save(self::business(), $request->values());

            return self::done('settings');
        });
    }

    private static function own(string $id): Schedule
    {
        return Hours::find(self::business(), $id) ?? abort(404);
    }

    private static function done(string $what): RedirectResponse
    {
        return redirect()->route('panel.chamber_hours.index')->with('success', __('chamber_hours.done.'.$what));
    }
}
