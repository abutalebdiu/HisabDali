<?php

namespace App\Modules\GarageWarranties\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageReminders\Support\Meters;
use App\Modules\GarageVehicles\Support\Vehicles;
use App\Modules\GarageWarranties\Models\GarageWarranty;
use App\Modules\GarageWarranties\Requests\WarrantyRequest;
use App\Modules\GarageWarranties\Support\Comebacks;
use App\Modules\GarageWarranties\Support\Cover;
use App\Modules\GarageWarranties\Support\WarrantyException;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M84.05 Warranties of a garage: those that run and those that are over, what was said at a bill, which lines of a job are done under warranty, and what came back in a month. Added by hand (batch 47). */
class GarageWarrantyController extends Controller
{
    public const TABS = ['running', 'over'];

    /** Who writes down which work is under warranty: at the job card. */
    public const FREE = 'service.garage.job.record';

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'running';
        $search = is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : '';
        $today = Cover::today();
        // The meter as it was read last, in the same query, so that pages hold.
        $meter = '(select r.km from garage_vehicle_readings r where r.vehicle_id = garage_warranties.vehicle_id order by r.read_on desc, r.created_at desc, r.id desc limit 1)';
        $over = "(until_on is not null and until_on < ?) or (until_km is not null and coalesce({$meter}, 0) > until_km)";
        $rows = Cover::query($business)->where('state', GarageWarranty::STANDS)->whereRaw($tab === 'over' ? "({$over})" : "not ({$over})", [$today])
            ->when($search !== '', fn ($q) => $q->whereIn('vehicle_id', Vehicles::matching(Vehicles::query($business), $search)->select('garage_vehicles.id')))
            ->with(['vehicle.party', 'job'])->when($tab === 'over', fn ($q) => $q->orderByDesc('starts_on'), fn ($q) => $q->orderByRaw('until_on is null')->orderBy('until_on'))->orderBy('id')->paginate(30)->withQueryString();

        return view('garage_warranties::index', ['rows' => $rows, 'tab' => $tab, 'search' => $search, 'meters' => Meters::last(collect($rows->items())->map(fn (GarageWarranty $w) => (string) $w->vehicle_id)->all())]);
    }

    public function edit(GarageBill $garageBill): View
    {
        abort_unless($garageBill->stands(), 404);

        return view('garage_warranties::edit', ['bill' => $garageBill, 'job' => $garageBill->job->load('vehicle')]);
    }

    public function update(WarrantyRequest $request, GarageBill $garageBill): RedirectResponse
    {
        try {
            Cover::rewrite($garageBill, $request->validated(), (string) $request->user()->getKey());
        } catch (WarrantyException $e) {
            return redirect()->route('panel.garage_warranties.index')->with('error', $e->userMessage());
        }

        return redirect()->route('panel.garage_warranties.index')->with('success', __('garage_warranties.done.said'));
    }

    /** Which lines of a job are done under warranty: from the page of the job. */
    public function free(Request $request, GarageJob $garageJob): RedirectResponse
    {
        $data = $request->validate(['lines' => ['nullable', 'array', 'max:100'], 'lines.*' => ['uuid'], 'warranty_id' => ['nullable', 'uuid']], attributes: (array) __('garage_warranties.fields'));

        try {
            $n = Comebacks::set($garageJob, $data['lines'] ?? [], $data['warranty_id'] ?? null, (string) $request->user()->getKey());
        } catch (WarrantyException $e) {
            return back()->with('error', $e->userMessage());
        }

        return back()->with('success', $n === 0 ? __('garage_warranties.done.free_none') : __('garage_warranties.done.free', ['n' => Display::number($n)]));
    }

    public function back(Request $request): View
    {
        $now = CarbonImmutable::now('Asia/Dhaka')->startOfMonth();
        $month = is_string($request->query('month')) && preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $request->query('month')) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $request->query('month').'-01', 'Asia/Dhaka') : $now;
        $month = $month->gt($now) ? $now : $month;

        return view('garage_warranties::back', [
            'report' => Comebacks::report(CurrentBusiness::get(), $month->toDateString(), $month->endOfMonth()->toDateString()), 'month' => $month, 'months' => collect(range(0, 11))->map(fn (int $n) => $now->subMonthsNoOverflow($n)),
            // What parts cost, and whose work came back, are not for everybody.
            'costs' => Access::allows('service.garage.report.view'), 'people' => Access::allowsAny(['service.garage.report.view', 'service.garage.wage.view']),
        ]);
    }
}
