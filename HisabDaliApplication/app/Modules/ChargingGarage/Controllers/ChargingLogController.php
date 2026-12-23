<?php

namespace App\Modules\ChargingGarage\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ChargingGarage\Models\ChargingLog;
use App\Modules\ChargingGarage\Models\ChargingRate;
use App\Modules\ChargingGarage\Models\ChargingVehicle;
use App\Modules\ChargingGarage\Requests\LogRequest;
use App\Modules\ChargingGarage\Requests\UndoRequest;
use App\Modules\ChargingGarage\Support\ChargingReport;
use App\Modules\ChargingGarage\Support\ChargingSettings;
use App\Modules\ChargingGarage\Support\Logs;
use App\Modules\ChargingGarage\Support\Rates;
use App\Modules\ChargingGarage\Support\Sheet;
use App\Modules\Parties\Support\PartyBalances;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M40.04 The charge book: the list of a period, one night of one vehicle, writing it with everything about it, changing it, taking it back, its receipt. Added by hand (batch 26). */
class ChargingLogController extends Controller
{
    use Refuses;

    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request);
        $vehicles = ChargingVehicle::query()->with('party')->orderBy('name')->get()->mapWithKeys(fn (ChargingVehicle $v) => [(string) $v->getKey() => $v->optionLabel()])->all();
        $vehicle = isset($vehicles[(string) $request->query('vehicle')]) ? (string) $request->query('vehicle') : null;
        $state = in_array($request->query('state'), ChargingLog::STATES, true) ? (string) $request->query('state') : null;
        $query = ChargingLog::query()->standing()->whereBetween('night_on', [$period->from->toDateString(), $period->to->toDateString()])->when($vehicle, fn ($q) => $q->where('charging_vehicle_id', $vehicle))->when($state, fn ($q) => $q->where('state', $state));
        $listed = (clone $query)->with(['party', 'voucher'])->orderByDesc('night_on')->orderBy('vehicle_name')->orderBy('turn');
        $sum = (clone $query)->leftJoin('vouchers as v', 'v.id', '=', 'charging_logs.voucher_id')->toBase()->selectRaw("count(*) filter (where state = 'charged') as charged, coalesce(sum(units), 0) as units, coalesce(sum(amount_paisa), 0) as amount, coalesce(sum(v.paid_paisa), 0) as paid")->first();
        $sums = ['charged' => (int) $sum->charged, 'units' => (int) round((float) $sum->units * 1000), 'amount' => (int) $sum->amount, 'paid' => (int) $sum->paid, 'due' => (int) $sum->amount - (int) $sum->paid];

        if (filled($format = $request->query('export')) && is_string($format)) {
            return ChargingReport::logs($business, $request->user(), $period, $listed->limit((int) ChargingSettings::get('export_max') + 1)->get(), $sums, array_filter([__('charging.fields.vehicle_id') => $vehicles[$vehicle] ?? null, __('charging.fields.state') => $state === null ? null : __('charging.states.'.$state)]), $format);
        }

        $logs = $listed->paginate((int) ChargingSettings::get('per_page'))->withQueryString();

        return view('charging_garage::logs.index', [
            'logs' => $logs, 'sums' => $sums, 'period' => $period, 'vehicles' => $vehicles, 'vehicle' => $vehicle, 'state' => $state, 'query' => $period->query() + array_filter(['vehicle' => $vehicle, 'state' => $state]),
            'formats' => $logs->isEmpty() ? [] : $this->formats($request, ChargingReport::LOGS),
        ]);
    }

    public function create(Request $request): View
    {
        $id = $request->query('vehicle');
        $vehicle = is_string($id) && Str::isUuid($id) ? ChargingVehicle::query()->active()->find($id) : null;

        return $this->form(ChargingSheetController::night($request->query('night')), $vehicle, null);
    }

    public function store(LogRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $business = CurrentBusiness::get();
            $id = $request->validated('vehicle_id');
            $log = Logs::write($business, $id === null ? null : ChargingVehicle::query()->findOrFail($id), (string) $request->validated('night'), $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.charging.logs.show', $log)->with('success', __('charging.done.saved'));
        });
    }

    public function show(ChargingLog $log): View
    {
        $log->load(['party', 'vehicle', 'voucher', 'creator:id,name', 'undoer:id,name']);

        return view('charging_garage::logs.show', [
            'log' => $log, 'open' => ChargingSettings::isOpen(CurrentBusiness::get(), $log->night_on->toDateString()), 'owes' => $log->party_id === null ? null : PartyBalances::receivable((string) $log->business_id, (string) $log->party_id), 'mayChange' => $this->mayChange($log),
        ]);
    }

    public function edit(ChargingLog $log): View|RedirectResponse
    {
        abort_unless(! $log->voucher_id || Access::allows('transport.charging.log.reverse'), 403);

        return $this->mayChange($log) ? $this->form($log->night_on->toDateString(), $log->vehicle, $log->load(['voucher', 'party'])) : redirect()->route('panel.charging.logs.show', $log);
    }

    public function update(LogRequest $request, ChargingLog $log): RedirectResponse
    {
        abort_unless(! $log->voucher_id || Access::allows('transport.charging.log.reverse'), 403);

        return $this->doing(function () use ($request, $log) {
            $new = Logs::change($log, $request->values(), (string) $request->validated('why'), (string) $request->user()->getKey());

            return redirect()->route('panel.charging.logs.show', $new)->with('success', __('charging.done.changed'));
        });
    }

    public function undo(UndoRequest $request, ChargingLog $log): RedirectResponse
    {
        return $this->doing(function () use ($request, $log) {
            VoucherAccess::assertMayTakeBack();
            Logs::undo($log, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.charging.index', ['night' => $log->night_on->toDateString()])->with('success', __('charging.done.undone'));
        }, 'reason');
    }

    public function receipt(Request $request, ChargingLog $log): View
    {
        abort_if($log->voucher === null, 404);

        return self::paper($request, 'log', $log);
    }

    /** The receipt of a night or of a month, on the paper of the business. */
    public static function paper(Request $request, string $what, mixed $row): View
    {
        $business = CurrentBusiness::get();
        $paper = in_array($request->query('paper'), ChargingSettings::PAPERS, true) ? (string) $request->query('paper') : ChargingSettings::of($business)['paper'];
        $layout = PrintLayout::for($business, 'receipt', null, $paper);
        $row->load(['voucher.lines', 'party', 'vehicle', 'creator:id,name']);

        return view('charging_garage::logs.receipt', [
            'layout' => $layout, 'title' => __('charging.receipt.title', [], $layout['language']), 'docNumber' => (string) $row->voucher->number, 'docDate' => $row->voucher->voucher_date->format('d/m/Y'), 'what' => $what, 'row' => $row, 'paper' => $paper, 'papers' => ChargingSettings::PAPERS,
            'owes' => $row->party_id === null ? null : PartyBalances::receivable((string) $row->business_id, (string) $row->party_id), 'paidFrom' => DB::table('voucher_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.voucher_id', $row->voucher_id)->where('l.line_kind', 'payment')->first(['a.name_bn', 'a.name_en']),
        ]);
    }

    private function form(string $night, ?ChargingVehicle $vehicle, ?ChargingLog $log): View
    {
        $business = CurrentBusiness::get();
        $book = Rates::book($business, $night);
        $price = fn (string $what): ?int => $vehicle === null ? Rates::pick($book, $what, $log?->kind ?? '') : Rates::pick($book, $what, $vehicle->kind, (string) $vehicle->getKey());

        return view('charging_garage::logs.form', [
            'night' => $night, 'vehicle' => $vehicle, 'log' => $log, 'formKey' => (string) Str::uuid(), 'first' => ChargingSettings::firstOpenNight($business), 'today' => ChargingSettings::today(),
            'vehicles' => $log !== null ? [] : ChargingVehicle::query()->active()->with('party')->orderBy('name')->get()->mapWithKeys(fn (ChargingVehicle $v) => [(string) $v->getKey() => $v->optionLabel()])->all(),
            'prices' => array_filter(array_combine(ChargingRate::WHAT, array_map($price, ChargingRate::WHAT))), 'last' => $vehicle === null ? null : (Sheet::lastReadings([(string) $vehicle->getKey()])[(string) $vehicle->getKey()] ?? null), 'accounts' => $this->accounts(),
        ]);
    }

    private function mayChange(ChargingLog $log): bool
    {
        return ! $log->isUndone() && ChargingSettings::isOpen(CurrentBusiness::get(), $log->night_on->toDateString()) && ($log->vehicle === null || $log->vehicle->isActive()) && Access::allows('transport.charging.log.create') && ($log->voucher_id === null || Access::allows('transport.charging.log.reverse'));
    }
}
