<?php

namespace App\Modules\ConLabour\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ConLabour\Models\ConGangJob;
use App\Modules\ConLabour\Models\ConLabourAdvance;
use App\Modules\ConLabour\Requests\LabourRequest;
use App\Modules\ConLabour\Support\ConLabourSettings;
use App\Modules\ConLabour\Support\GangJobs;
use App\Modules\ConLabour\Support\LabourException;
use App\Modules\ConLabour\Support\Rates;
use App\Modules\ConLabour\Support\Sheets;
use App\Modules\ConLabour\Support\WorkerAdvances;
use App\Modules\ConLabour\Support\Workers;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\Labour\Models\Attendance;
use App\Modules\Labour\Models\WagePayment;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M45.03 The workers and gang leaders of a contractor. Added by hand (batch 28). */
class LabourWorkerController extends Controller
{
    use LabourPages;

    public function index(Request $request): View
    {
        $business = self::business();
        $filter = in_array($request->query('filter'), ['owed', 'advance', 'left'], true) ? (string) $request->query('filter') : null;
        $trade = in_array($request->query('trade'), ConLabourSettings::trades(), true) ? (string) $request->query('trade') : null;
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $owed = WageBook::shown((string) $business->getKey(), Worker::query()->pluck('party_id')->map(strval(...))->all());
        $advance = WorkerAdvances::left((string) $business->getKey(), array_map(strval(...), Worker::query()->pluck('party_id')->all()));

        return view('con_labour::workers', [
            'workers' => Worker::query()->with('party')->search($search)->when($filter === 'left', fn ($q) => $q->whereNotNull('labour_workers.archived_at'), fn ($q) => $q->active())->when($trade, fn ($q) => $q->where('skill', $trade))
                ->when($filter === 'owed', fn ($q) => $q->whereIn('labour_workers.party_id', array_keys(array_filter($owed, fn ($v) => $v > 0))))
                ->when($filter === 'advance', fn ($q) => $q->whereIn('labour_workers.party_id', array_keys($advance)))
                ->join('parties', 'parties.id', '=', 'labour_workers.party_id')->orderBy('parties.name')->select('labour_workers.*')->paginate((int) ConLabourSettings::get('per_page'))->withQueryString(),
            'owed' => $owed, 'total' => (int) array_sum(array_filter($owed, fn ($v) => $v > 0)), 'advance' => $advance, 'filter' => $filter, 'trade' => $trade, 'search' => $search, 'trades' => ConLabourSettings::tradeOptions(),
        ]);
    }

    public function store(LabourRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $worker = Workers::add(self::business(), ['rate' => $request->paisa('rate')] + $request->validated(), (string) $request->user()->getKey(), $request->boolean('same'));

            return redirect()->to($worker->skill === 'sardar' ? route('panel.con_labour.worker', $worker) : route('panel.con_labour.workers'))->with('success', __('con_labour.done.worker', ['name' => $worker->name()]));
        }, route('panel.con_labour.workers').'#add');
    }

    public function show(Worker $worker): View
    {
        $worker->load('party');
        $businessId = (string) $worker->business_id;
        $party = (string) $worker->party_id;
        $sites = Projects::seen(self::business())->with('party')->get()->keyBy(fn ($p) => (string) $p->operation_id);
        $rows = Attendance::query()->where('party_id', $party)->whereIn('operation_id', $sites->keys()->all())->orderByDesc('worked_on')->orderByDesc('created_at')->limit(40)->get();
        $jobs = ConGangJob::query()->where('party_id', $party)->whereIn('project_id', $sites->map(fn ($p) => $p->getKey())->values()->all())->with('project')->orderByDesc('agreed_on')->limit(20)->get();
        $month = Carbon::now('Asia/Dhaka')->startOfMonth()->toDateString();
        $live = Attendance::query()->done()->where('party_id', $party)->where('worked_on', '>=', $month);

        return view('con_labour::worker', [
            'worker' => $worker, 'owed' => WageBook::shown($businessId, [$party])[$party] ?? 0, 'rows' => $rows, 'details' => Sheets::details($rows), 'sites' => $sites, 'jobs' => $jobs, 'figures' => GangJobs::figures($jobs),
            'payments' => WagePayment::query()->where('party_id', $party)->with('account')->orderByDesc('paid_on')->orderByDesc('created_at')->limit(30)->get(), 'month' => ['days' => (float) (clone $live)->sum('qty'), 'wage' => (int) $live->sum('amount_paisa')],
            // An employee has his advances with his salary (M79), and only who may see salaries sees them there.
            'advance' => WorkerAdvances::left($businessId, [$party])[$party] ?? 0, 'employee' => WorkerAdvances::employees($businessId, [$party]) !== [], 'advances' => ConLabourAdvance::query()->where('party_id', $party)->with(['account', 'project'])->orderByDesc('day')->orderByDesc('created_at')->limit(30)->get(),
            'projects' => Projects::options(self::business()), 'everySite' => $this->everySite(), 'accounts' => $accounts = WageBook::paymentAccounts(), 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => Carbon::now('Asia/Dhaka')->toDateString(), 'formKey' => (string) Str::uuid(),
            'rates' => Rates::of($businessId, [$party])[$party] ?? [], 'trades' => ConLabourSettings::tradeOptions(), 'mobile' => Access::allows('service.contractor.labour.manage') || Access::allows('service.contractor.labour.pay'),
            'mayUndo' => Access::allows('service.contractor.labour.manage') && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse()),
        ]);
    }

    public function update(LabourRequest $request, Worker $worker): RedirectResponse
    {
        return $this->doing(function () use ($request, $worker) {
            Workers::change($worker, ['rate' => $request->paisa('rate')] + $request->validated());

            return redirect()->route('panel.con_labour.worker', $worker)->with('success', __('con_labour.done.saved'));
        }, route('panel.con_labour.worker', $worker).'#change');
    }

    /** A rate of a gang for a trade, or of overtime. */
    public function rate(LabourRequest $request, Worker $worker): RedirectResponse
    {
        Rates::set($worker->load('party'), (string) $request->validated('kind'), $request->paisa('rate'), (string) $request->user()->getKey());

        return redirect()->to(route('panel.con_labour.worker', $worker).'#rates')->with('success', __('con_labour.done.saved'));
    }

    /** Money before the work. Who sees only his own sites says for which of them. */
    public function advance(LabourRequest $request, Worker $worker): RedirectResponse
    {
        $project = filled($request->validated('project_id')) ? $this->project($request->validated('project_id')) : null;

        return $this->doing(function () use ($request, $worker, $project) {
            $project === null && ! $this->everySite() && throw new LabourException('advance_site', [], 'project_id');
            WorkerAdvances::give($worker, ['project' => $project] + $request->money(), (string) $request->user()->getKey());

            return redirect()->to(route('panel.con_labour.worker', $worker).'#advances')->with('success', __('con_labour.done.advance'));
        }, route('panel.con_labour.worker', $worker).'#advances');
    }

    /** He gives of it back in money. */
    public function advanceBack(LabourRequest $request, Worker $worker): RedirectResponse
    {
        return $this->doing(function () use ($request, $worker) {
            WorkerAdvances::payBack($worker, $request->money(), (string) $request->user()->getKey());

            return redirect()->to(route('panel.con_labour.worker', $worker).'#advances')->with('success', __('con_labour.done.advance_back'));
        }, route('panel.con_labour.worker', $worker).'#advances');
    }

    public function advanceUndo(LabourRequest $request, ConLabourAdvance $advance): RedirectResponse
    {
        $worker = Worker::query()->where('party_id', $advance->party_id)->firstOrFail();

        return $this->doing(function () use ($request, $advance, $worker) {
            VoucherAccess::assertMayTakeBack();
            WorkerAdvances::undo($advance, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->to(route('panel.con_labour.worker', $worker).'#advances')->with('success', __('con_labour.done.advance_undone'));
        }, route('panel.con_labour.worker', $worker).'#advances');
    }

    public function away(LabourRequest $request, Worker $worker): RedirectResponse
    {
        return $this->doing(function () use ($request, $worker) {
            $away = $request->boolean('away');
            Workers::archive($worker->load('party'), $away);

            return redirect()->route('panel.con_labour.worker', $worker)->with('success', __('con_labour.done.'.($away ? 'archived' : 'restored'), ['name' => $worker->name()]));
        }, route('panel.con_labour.worker', $worker));
    }
}
