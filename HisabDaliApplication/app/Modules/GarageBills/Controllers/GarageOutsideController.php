<?php

namespace App\Modules\GarageBills\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\GarageBills\Models\GarageOutsidePart;
use App\Modules\GarageBills\Requests\OutsidePartRequest;
use App\Modules\GarageBills\Requests\OutsidePartsRequest;
use App\Modules\GarageBills\Support\JobMoney;
use App\Modules\GarageBills\Support\OutsideParts;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M84.03 Parts bought at another shop (/panel/garage_outside): the list, one form for several jobs, exchanged, taken back. What they cost only for report.view. Added by hand (batch 47). */
class GarageOutsideController extends Controller
{
    use RefusesGarage;

    public const PER_PAGE = 30;

    /** ?owed=1 only what is owed to a shop */
    public function index(Request $request): View
    {
        $parts = GarageOutsidePart::query()->with(['job.vehicle', 'party', 'voucher'])->when($request->query('owed') === '1', fn ($q) => $q->where('state', GarageOutsidePart::STANDS)->where(fn ($w) => $w->whereNull('account_id')->orWhereHas('voucher', fn ($v) => $v->whereColumn('paid_paisa', '<', 'total_paisa'))))->orderByDesc('day')->orderByDesc('created_at')->paginate(self::PER_PAGE)->withQueryString();

        return view('garage_bills::outside', ['parts' => $parts, 'owed' => $request->query('owed') === '1', 'cost' => self::seesCost()]);
    }

    /** ?job=… the card it is for, ?line=… a part that stands on a card */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $waiting = OutsideParts::waiting($business);
        $jobs = GarageJob::query()->whereIn('state', GarageJob::OPEN)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('garage_bills as b')->whereColumn('b.job_id', 'garage_jobs.id')->where('b.state', 'open'))->with('vehicle')->orderByDesc('serial')->limit(200)->get()->concat(GarageJob::query()->whereIn('id', $waiting->pluck('job_id'))->with('vehicle')->get())->unique('id')->keyBy(fn (GarageJob $j) => (string) $j->getKey());
        $label = fn (GarageJob $j) => $j->number().' · '.$j->vehicle?->label();
        $suppliers = Suppliers::options();

        return view('garage_bills::outside_create', [
            'jobs' => $jobs->map($label)->all(), 'waiting' => $waiting->mapWithKeys(fn (GarageJobLine $l) => [(string) $l->getKey() => ($jobs->has((string) $l->job_id) ? $label($jobs[(string) $l->job_id]).': ' : '').$l->name])->all(),
            'job' => is_string($request->query('job')) && $jobs->has($request->query('job')) ? (string) $request->query('job') : null, 'line' => is_string($request->query('line')) ? $waiting->firstWhere('id', $request->query('line')) : null,
            'suppliers' => $suppliers['suppliers'], 'others' => $suppliers['others'], 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'today' => JobMoney::today(), 'rows' => 5, 'key' => is_string(old('form_key')) ? old('form_key') : (string) Str::uuid(),
        ]);
    }

    public function store(OutsidePartsRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $parts = OutsideParts::buy(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());
            $jobs = $parts->pluck('job_id')->unique();

            return ($jobs->count() === 1 ? redirect()->route('panel.garage_jobs.show', $jobs->first()) : redirect()->route('panel.garage_outside.index'))->with('success', __('garage_bills.done.bought', ['n' => Display::number($parts->count())]));
        });
    }

    public function edit(GarageOutsidePart $garageOutsidePart): View|RedirectResponse
    {
        if (! $garageOutsidePart->stands()) {
            return redirect()->route('panel.garage_jobs.show', $garageOutsidePart->job_id)->with('error', __('garage_bills.errors.gone'));
        }

        return view('garage_bills::outside_edit', ['part' => $garageOutsidePart->load(['job.vehicle', 'party']), 'cost' => self::seesCost(), 'billed' => JobMoney::standing($garageOutsidePart->job) !== null]);
    }

    /** Exchanged, or another sum. */
    public function update(OutsidePartRequest $request, GarageOutsidePart $garageOutsidePart): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageOutsidePart) {
            OutsideParts::change($garageOutsidePart, (string) ($request->validated('qty') ?: $garageOutsidePart->qty), $request->cost(), (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.garage_jobs.show', $garageOutsidePart->job_id)->with('success', __('garage_bills.done.outside_changed'));
        });
    }

    /** Taken back to the shop, or written by mistake. */
    public function undo(OutsidePartRequest $request, GarageOutsidePart $garageOutsidePart): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageOutsidePart) {
            OutsideParts::undo($garageOutsidePart, (string) $request->validated('reason'), $request->boolean('drop'), (string) $request->user()->getKey());

            return redirect()->route('panel.garage_jobs.show', $garageOutsidePart->job_id)->with('success', __('garage_bills.done.outside_undone'));
        });
    }

    public static function seesCost(): bool
    {
        return Access::allows('service.garage.report.view');
    }
}
