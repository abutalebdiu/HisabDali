<?php

namespace App\Modules\RentCharges\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Meters\Models\Meter;
use App\Modules\Meters\Models\MeterReading;
use App\Modules\Meters\Support\MeterException;
use App\Modules\Meters\Support\MeterReadings;
use App\Modules\Properties\Controllers\RentPages;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\Properties\Support\Units;
use App\Modules\RentCharges\Models\RentCharge;
use App\Modules\RentCharges\Requests\RentMeterRequest;
use App\Modules\RentCharges\Support\Charges;
use App\Modules\RentCharges\Support\MeterSheet;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** M55.04 A sub-meter for a unit, and all meters read on one page. The meters and readings are those of M13.14. Written by hand: a process (batch 34). */
class RentMeterController extends Controller
{
    use RentPages;

    /** Every meter with a box for what it shows now. */
    public function sheet(): View
    {
        $rows = MeterSheet::rows(self::business(), substr(RentSettings::today(), 0, 7));

        return view('rent_charges::meters.sheet', ['rows' => $rows, 'compared' => MeterSheet::compared($rows), 'today' => RentSettings::today(), 'may' => self::may(), 'ask' => (array) session('sure', [])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate(['day' => ['required', ...FieldRules::businessDate()], 'now' => ['required', 'array', 'max:1000'], 'reset' => ['nullable', 'array'], 'reset.*' => ['uuid'], 'sure' => ['nullable', 'array'], 'sure.*' => ['uuid']], attributes: ['day' => __('rent_charges.fields.reading_on')]);
        $done = MeterSheet::write(self::business(), MeterSheet::rows(self::business(), substr(RentSettings::today(), 0, 7)), (array) $v['now'], $v['day'], array_values((array) ($v['reset'] ?? [])), array_values((array) ($v['sure'] ?? [])), (string) $request->user()->getKey());
        $back = redirect()->route('panel.rent_charges.meters');
        $n = count($done['saved']);
        $n > 0 && $back->with('success', __('rent_charges.done.read', ['n' => Display::number($n)]));

        if ($done['refused'] !== []) {
            // What was kept is not typed twice.
            return $back->withInput(['day' => $v['day'], 'now' => array_diff_key((array) $v['now'], array_flip($done['saved'])), 'reset' => $v['reset'] ?? []])->withErrors(collect($done['refused'])->mapWithKeys(fn (string $w, string $id) => ['now.'.$id => $w])->all())->with('sure', $done['sure']);
        }

        return $n > 0 ? $back : $back->withErrors(['day' => __('rent_charges.errors.no_reading')]);
    }

    /** The last reading was typed wrong (not once it stands on a bill). */
    public function undo(Request $request, string $reading): RedirectResponse
    {
        $row = MeterReading::query()->where('entry_kind', MeterReading::READING)->findOrFail($reading);

        try {
            MeterReadings::delete($row, (string) $request->user()->getKey());
        } catch (MeterException $e) {
            return redirect()->route('panel.rent_charges.meters')->withErrors(['day' => $e->userMessage()]);
        }

        return redirect()->route('panel.rent_charges.meters')->with('success', __('rent_charges.done.unread'));
    }

    public function create(Request $request): View
    {
        $unit = Units::find(self::business(), is_string($request->query('unit')) ? $request->query('unit') : null) ?? abort(404);
        $kind = isset(RentCharge::METERED[$request->query('kind')]) ? (string) $request->query('kind') : 'power';
        $month = is_string($request->query('from')) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $request->query('from')) === 1 ? $request->query('from') : substr(RentSettings::today(), 0, 7);

        return view('rent_charges::meters.create', ['unit' => $unit, 'kind' => $kind, 'month' => $month, 'split' => in_array($request->query('split'), RentCharge::SPLITS, true) ? $request->query('split') : 'alike', 'today' => RentSettings::today(), 'may' => self::may(),
            'mains' => Meter::query()->active()->where('utility', RentCharge::METERED[$kind])->whereNull('parent_meter_id')->orderBy('name')->get()->mapWithKeys(fn (Meter $m) => [(string) $m->getKey() => $m->name])->all(),
            // The price of the last meter of this kind: most houses take one price.
            'price' => Meter::query()->where('utility', RentCharge::METERED[$kind])->whereNotNull('unit_price')->latest()->first(['unit_price', 'fixed_charge_paisa', 'vat_percent']), 'number' => $kind === 'power' ? $unit->content()['power_meter'] : ($kind === 'gas' ? $unit->content()['gas_meter'] : null)]);
    }

    /** The meter, its first reading and the charge in one press. */
    public function storeMeter(RentMeterRequest $request): RedirectResponse
    {
        $v = $request->validated();
        $unit = Units::find(self::business(), $v['unit']) ?? abort(404);
        $by = (string) $request->user()->getKey();

        return $this->doing(function () use ($request, $v, $unit, $by) {
            DB::transaction(function () use ($request, $v, $unit, $by) {
                $name = $unit->fullLabel().', '.__('rent_charges.options.kind.'.$v['kind'], [], 'bn');
                $n = 1;

                while (Meter::query()->active()->whereRaw('lower(name) = ?', [mb_strtolower($n === 1 ? $name : $name.' '.$n)])->exists()) {
                    $n++;
                }

                $meter = Charges::meter($unit, $v['kind'], ['name' => $n === 1 ? $name : $name.' '.$n] + $request->meter(), $by);

                try {
                    filled($v['first'] ?? null) && MeterReadings::record(self::business(), $meter, ['reading_on' => $v['first_on'], 'reading_value' => Num::parse((string) $v['first'], Num::QTY)], $by);
                } catch (MeterException $e) {
                    throw new RentException('meter_says', ['words' => $e->userMessage()], 'first', 'rent_charges');
                }

                Charges::add($unit, ['kind' => $v['kind'], 'way' => RentCharge::METER, 'meter_id' => (string) $meter->getKey(), 'from_month' => $v['from_month'], 'split' => $v['split'] ?? 'alike'], $by);
            });

            return redirect()->route('panel.rent_charges.index', ['house' => $unit->house_id])->with('success', __('rent_charges.done.meter', ['unit' => $unit->fullLabel()]));
        }, route('panel.rent_charges.meter', ['unit' => $unit->getKey(), 'kind' => $v['kind'], 'from' => $v['from_month']]));
    }
}
