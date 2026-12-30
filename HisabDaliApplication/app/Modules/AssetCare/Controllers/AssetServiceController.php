<?php

namespace App\Modules\AssetCare\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\AssetCare\Models\AssetService;
use App\Modules\AssetCare\Models\AssetServiceLog;
use App\Modules\AssetCare\Requests\AssetServiceRequest;
use App\Modules\AssetCare\Requests\CareReasonRequest;
use App\Modules\AssetCare\Requests\ServiceDoneRequest;
use App\Modules\AssetCare\Support\AssetCareException;
use App\Modules\AssetCare\Support\AssetCareSettings;
use App\Modules\AssetCare\Support\AssetServices;
use App\Modules\AssetCare\Support\Readings;
use App\Modules\AssetCare\Support\ServiceState;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\ModuleRegistry\Support\ModuleSettings;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M33.03 Services of assets: what is late or near, the plans, writing one down as done, the history and its cost. Added by hand (batch 21). */
class AssetServiceController extends Controller
{
    public const TABS = ['late', 'soon', 'all', 'stopped'];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : null;
        $assetId = Str::isUuid($request->query('asset')) ? (string) $request->query('asset') : null;
        $rows = $this->rows($assetId);
        $counts = [
            'late' => $rows->filter(fn (array $r) => ServiceState::isDue($r['at']['state']))->count(), 'soon' => $rows->where('at.state', ServiceState::SOON)->count(), 'all' => $rows->where('at.state', '!=', ServiceState::STOPPED)->count(),
            'stopped' => $rows->where('at.state', ServiceState::STOPPED)->count(),
        ];
        // Opens where there is something to do.
        $tab ??= $counts['late'] > 0 ? 'late' : ($counts['soon'] > 0 ? 'soon' : 'all');
        $shown = $rows->filter(fn (array $r) => match ($tab) {
            'late' => ServiceState::isDue($r['at']['state']),
            'soon' => $r['at']['state'] === ServiceState::SOON,
            'stopped' => $r['at']['state'] === ServiceState::STOPPED,
            default => $r['at']['state'] !== ServiceState::STOPPED,
        })->values();
        $each = (int) AssetCareSettings::get('per_page');
        $page = max(1, (int) $request->query('page', 1));

        return view('asset_care::services.index', [
            'rows' => (new LengthAwarePaginator($shown->forPage($page, $each)->values(), $shown->count(), $each, $page, ['path' => $request->url()]))->withQueryString(),
            'counts' => $counts, 'tab' => $tab, 'assetId' => $assetId, 'assets' => Asset::options(array_keys(AssetCareSettings::types('service_types', $business))),
        ]);
    }

    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $types = AssetCareSettings::types('service_types', $business);
        $asset = Str::isUuid($request->query('asset')) ? Asset::query()->active()->whereIn('asset_type', array_keys($types))->find($request->query('asset')) : null;
        $suggestions = $asset === null ? [] : AssetCareSettings::suggestions($asset->asset_type);
        $pick = $suggestions[is_string($request->query('pick')) ? $request->query('pick') : ''] ?? null;
        $kind = $asset === null ? AssetReading::KM : (AssetCareSettings::meterOf($asset) ?? AssetReading::HOUR);
        $service = new AssetService;
        $service->forceFill([
            'name' => $pick['name'] ?? null, 'every_n' => $pick['every_n'] ?? null, 'every_unit' => $pick['every_unit'] ?? 'month', 'every_run' => $pick['every_run'] ?? null, 'run_kind' => $pick['run_kind'] ?? $kind,
            'start_on' => AssetCareSettings::today(), 'remind_days' => (int) ModuleSettings::get(CurrentBusiness::get(), 'M33', 'remind_days'),
        ]);

        return view('asset_care::services.create', [
            'service' => $service, 'asset' => $asset, 'assets' => Asset::options(array_keys($types)), 'suggestions' => $suggestions, 'picked' => $pick !== null, 'meters' => $asset === null ? [] : Readings::of($asset), 'parties' => $this->parties(null),
        ]);
    }

    public function store(AssetServiceRequest $request): RedirectResponse
    {
        $asset = Asset::query()->findOrFail((string) $request->validated('asset_id'));

        return $this->doing(function () use ($request, $asset) {
            $service = AssetServices::create($asset, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.asset_services.show', $service)->with('success', __('asset_care.done.created', ['name' => $service->name]));
        });
    }

    public function show(AssetService $service): View
    {
        $service->load(['asset', 'party']);

        return view('asset_care::services.show', [
            'service' => $service, 'at' => ServiceState::of($service, $meters = Readings::of($service->asset)), 'meters' => $meters,
            'logs' => $service->logs()->with(['voucher', 'party', 'creator', 'service'])->paginate((int) AssetCareSettings::get('per_page')),
        ]);
    }

    public function edit(AssetService $service): View|RedirectResponse
    {
        if (! $service->isActive()) {
            return redirect()->route('panel.asset_services.show', $service)->with('error', __('asset_care.errors.stopped'));
        }

        return view('asset_care::services.edit', ['service' => $service->load('asset'), 'asset' => $service->asset, 'meters' => Readings::of($service->asset), 'parties' => $this->parties($service->party_id)]);
    }

    public function update(AssetServiceRequest $request, AssetService $service): RedirectResponse
    {
        return $this->doing(function () use ($request, $service) {
            AssetServices::update($service, $request->details());

            return redirect()->route('panel.asset_services.show', $service)->with('success', __('asset_care.done.updated'));
        });
    }

    public function stop(CareReasonRequest $request, AssetService $service): RedirectResponse
    {
        return $this->doing(function () use ($request, $service) {
            AssetServices::stop($service, $request->validated('reason'));

            return redirect()->route('panel.asset_services.show', $service)->with('success', __('asset_care.done.stopped'));
        });
    }

    public function start(AssetService $service): RedirectResponse
    {
        return $this->doing(function () use ($service) {
            AssetServices::start($service);

            return redirect()->route('panel.asset_services.show', $service)->with('success', __('asset_care.done.started'));
        });
    }

    public function destroy(AssetService $service): RedirectResponse
    {
        return $this->doing(function () use ($service) {
            AssetServices::delete($service);

            return redirect()->route('panel.asset_services.index')->with('success', __('asset_care.done.deleted'));
        });
    }

    public function doneForm(AssetService $service): View|RedirectResponse
    {
        $service->load(['asset', 'party']);

        if (! $service->isActive() || ! $service->asset->isActive()) {
            return redirect()->route('panel.asset_services.show', $service)->with('error', __('asset_care.errors.stopped'));
        }

        $business = CurrentBusiness::get();
        $cost = Access::allows(ServiceDoneRequest::COST_KEY);
        $pays = $cost ? MoneyAccounts::options() : [];

        return view('asset_care::services.done', [
            'service' => $service, 'at' => ServiceState::of($service, $meters = Readings::of($service->asset)), 'kind' => $kind = $service->run_kind ?? AssetCareSettings::meterOf($service->asset), 'meter' => $meters[$kind] ?? null,
            'parties' => $this->parties($service->party_id), 'mayCost' => $cost, 'mayPaper' => Access::allows(ServiceDoneRequest::PAPER_KEY),
            'headings' => $cost ? CategoryVouchers::categoryOptions('expense') : [], 'heading' => $cost ? $this->accountId(AssetCareSettings::repairCode($business)) : null,
            'payments' => $pays, 'payment' => $cost ? ($this->accountId('1010') ?? array_key_first($pays)) : null, 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function done(ServiceDoneRequest $request, AssetService $service): RedirectResponse
    {
        return $this->doing(function () use ($request, $service) {
            $log = AssetServices::done($service, $request->details(), (string) $request->user()->getKey());
            $back = redirect()->route('panel.asset_services.show', $service);

            if ($log->wasRecentlyCreated && $request->hasFile('paper')) {
                try {
                    AssetServices::bill($log, $request->file('paper'));
                } catch (\Throwable $e) {
                    // The service is written; only the picture is missing.
                    $e instanceof AssetCareException || report($e);
                    $back->with('error', __('asset_care.errors.'.($e instanceof AssetCareException ? $e->reason : 'paper')));
                }
            }

            $service->refresh();

            return $back->with('success', __('asset_care.done.'.($service->next_on === null ? 'done' : 'done_next'), ['name' => $service->name, 'day' => Display::date($service->next_on)]));
        });
    }

    /** Needs the right to reverse an expense too when there is one behind it. */
    public function undo(CareReasonRequest $request, AssetServiceLog $log): RedirectResponse
    {
        if ($log->voucher?->isPosted() && ($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        $log->load(['asset', 'service', 'voucher']);
        abort_if($log->costNow() > 0 && ! Access::allows('core.ledger.expense.reverse'), 403);

        return $this->doing(function () use ($request, $log) {
            AssetServices::undo($log, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.asset_services.show', $log->asset_service_id)->with('success', __('asset_care.done.undone'));
        });
    }

    /** Everything about the services of one asset, with what they cost. */
    public function asset(Asset $asset): View
    {
        abort_unless(AssetCareSettings::takesService($asset), 404);
        $logs = AssetServiceLog::query()->standing()->where('asset_service_logs.asset_id', $asset->getKey());
        // What the books say now: an expense reversed on its own page counts for nothing.
        $costs = (clone $logs)->join('vouchers', 'vouchers.id', '=', 'asset_service_logs.voucher_id')->where('vouchers.status', 'posted')
            ->toBase()->selectRaw('extract(year from done_on)::int as year, asset_service_id, sum(cost_paisa) as paisa, count(*) as n')->groupByRaw('1, 2')->get();

        return view('asset_care::services.asset', [
            'asset' => $asset, 'meters' => Readings::of($asset), 'plans' => $this->rows((string) $asset->getKey()),
            'logs' => AssetServiceLog::query()->where('asset_id', $asset->getKey())->with(['service', 'voucher', 'party', 'creator'])->orderByDesc('done_on')->orderByDesc('created_at')->paginate((int) AssetCareSettings::get('per_page')),
            'byYear' => $costs->groupBy('year')->map(fn (Collection $r) => (int) $r->sum('paisa'))->sortKeysDesc()->all(), 'byService' => $costs->groupBy('asset_service_id')->map(fn (Collection $r) => (int) $r->sum('paisa'))->all(),
            'total' => (int) $costs->sum('paisa'),
        ]);
    }

    /**
     * Every plan with how near it is, most urgent first.
     *
     * @return Collection<int, array{service: AssetService, at: array<string, mixed>}>
     */
    private function rows(?string $assetId): Collection
    {
        $services = AssetService::query()->when($assetId, fn ($q) => $q->where('asset_id', $assetId))->with(['asset', 'party'])->orderBy('name')->get();
        $meters = Readings::meters($services->pluck('asset_id')->map(fn ($id) => (string) $id)->unique()->values()->all());

        return $services->map(fn (AssetService $s) => ['service' => $s, 'at' => ServiceState::of($s, $meters[(string) $s->asset_id] ?? [])])
            ->sort(fn (array $a, array $b) => ServiceState::compare($a['at'], $b['at']))->values();
    }

    /** Active parties, and the one a plan has already. @return array<string, string> */
    private function parties(?string $keep): array
    {
        return Party::query()->pickable($keep)->orderBy('name')->limit(500)->get(['id', 'name', 'mobile'])
            ->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => $p->name.($p->mobile ? ' · '.Display::digits((string) $p->mobileLast4()) : '')])->all();
    }

    private function accountId(string $code): ?string
    {
        $id = Account::query()->pickable()->where('code', $code)->value('id');

        return $id === null ? null : (string) $id;
    }

    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (AssetCareException $e) {
            return back()->withInput(request()->except('paper'))->withErrors([$e->field => $e->userMessage()]);
        } catch (\Throwable $e) {
            $message = Vouchers::message($e);

            if ($message === null) {
                throw $e;
            }

            // Batch 30 (M48.05): a fund that is short is told at the fund.
            $at = $e instanceof VoucherException && in_array($e->field(), ['fund_id', 'fund_sure'], true) ? [$e->field() => $message] : [];

            $back = back()->withInput(request()->except('paper'))->with('error', $message);

            return $at === [] ? $back : $back->withErrors($at);
        }
    }
}
