<?php

namespace App\Modules\ConLabour\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ConLabour\Models\ConWageRun;
use App\Modules\ConLabour\Requests\LabourRequest;
use App\Modules\ConLabour\Support\ConLabourSettings;
use App\Modules\ConLabour\Support\WageRuns;
use App\Modules\ConLabour\Support\WorkerAdvances;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\Labour\Models\Attendance;
use App\Modules\Labour\Models\WagePayment;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M45.03 Wages paid to one or to many at once. Added by hand (batch 28). */
class WagePayController extends Controller
{
    use LabourPages;

    /** Times of paying, newest first. */
    public function index(): View
    {
        $runs = $this->runs()->with(['project', 'account', 'rows.payment.party', 'advances.party'])->orderByDesc('paid_on')->orderByDesc('created_at')->paginate((int) ConLabourSettings::get('per_page'));

        return view('con_labour::payments', ['runs' => $runs]);
    }

    /** Who is owed what: ?project=…&until=… (work up to that day), &worker=… for one person. */
    public function create(Request $request): View
    {
        $business = self::business();
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        $project = $this->chosen($request);
        $until = is_string($request->query('until')) && preg_match('/^20\d\d-\d\d-\d\d$/', $request->query('until')) === 1 ? min($request->query('until'), $today) : $today;
        $people = $this->people($project, is_string($request->query('worker')) ? $request->query('worker') : null);
        $ids = $people->keys()->all();
        $owed = array_filter(WageBook::shown((string) $business->getKey(), $ids), fn (int $v) => $v > 0);
        // What was earned after that day waits for the next time.
        $later = $until === $today ? [] : Attendance::query()->done()->whereIn('party_id', array_keys($owed))->where('worked_on', '>', $until)->groupBy('party_id')->selectRaw('party_id, sum(amount_paisa) as n')->pluck('n', 'party_id')->all();
        $sums = collect($owed)->map(fn (int $v, string $id) => max(0, $v - (int) ($later[$id] ?? 0)));
        // As much of an advance as the wages allow is proposed to be taken off; it can be changed.
        $advance = WorkerAdvances::left((string) $business->getKey(), array_keys($owed));
        $off = $sums->map(fn (int $v, string $id) => min($v, $advance[$id] ?? 0))->all();
        $accounts = WageBook::paymentAccounts();

        return view('con_labour::pay', [
            'people' => $people->intersectByKeys($owed)->values(), 'owed' => $owed, 'sums' => $sums->all(), 'advance' => $advance, 'off' => $off,
            'project' => $project, 'projects' => Projects::options($business, $project === null ? null : (string) $project->getKey()), 'until' => $until, 'today' => $today, 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(LabourRequest $request): RedirectResponse
    {
        $project = filled($request->validated('project_id')) ? $this->project($request->validated('project_id')) : null;
        $sums = $request->sums();
        $off = $request->offs();
        // Only people whose work the member may see.
        abort_if(array_diff(array_keys($sums + $off), $this->people(null, null)->keys()->all()) !== [], 404);

        return $this->doing(function () use ($request, $project, $sums, $off) {
            $v = $request->validated();
            $run = WageRuns::pay(self::business(), $sums, ['account_id' => (string) $v['account_id'], 'day' => $v['day'], 'key' => $request->key(), 'note' => $v['note'] ?? null, 'project_id' => $project === null ? null : (string) $project->getKey()], (string) $request->user()->getKey(), $off);
            $words = __('con_labour.done.paid', ['count' => Display::number(count($sums + $off)), 'sum' => Money::show(array_sum($sums))]);

            return redirect()->route('panel.con_labour.payment', $run)->with('success', $off === [] ? $words : $words.' '.__('con_labour.done.paid_off', ['sum' => Money::show(array_sum($off))]));
        }, route('panel.con_labour.pay', array_filter(['project' => $project?->getKey()])));
    }

    public function show(ConWageRun $run): View
    {
        $this->runs()->findOrFail($run->getKey());
        $run->load(['project', 'account', 'rows.payment.party', 'advances.party']);
        $ids = $run->rows->toBase()->map(fn ($r) => (string) $r->payment->party_id)->merge($run->advances->map(fn ($a) => (string) $a->party_id))->unique()->values()->all();

        return view('con_labour::payment', ['run' => $run, 'payments' => $run->rows->pluck('payment')->sortBy(fn (WagePayment $p) => $p->party?->name)->values(), 'offs' => $run->advances->sortBy(fn ($a) => $a->party?->name)->values(), 'workers' => Worker::query()->whereIn('party_id', $ids)->pluck('id', 'party_id'), 'owed' => WageBook::shown((string) $run->business_id, $ids),
            'mayUndo' => Access::allows('service.contractor.labour.manage') && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse())]);
    }

    public function undo(LabourRequest $request, WagePayment $payment): RedirectResponse
    {
        $worker = Worker::query()->where('party_id', $payment->party_id)->firstOrFail();

        return $this->doing(function () use ($request, $payment, $worker) {
            VoucherAccess::assertMayTakeBack();
            WageRuns::undo($payment, (string) $request->validated('reason'));

            return redirect()->route('panel.con_labour.worker', $worker)->with('success', __('con_labour.done.payment_undone'));
        }, route('panel.con_labour.worker', $worker).'#payments');
    }

    public function undoAll(LabourRequest $request, ConWageRun $run): RedirectResponse
    {
        $this->runs()->findOrFail($run->getKey());

        return $this->doing(function () use ($request, $run) {
            VoucherAccess::assertMayTakeBack();
            WageRuns::undoAll($run, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.con_labour.payment', $run)->with('success', __('con_labour.done.payment_undone'));
        }, route('panel.con_labour.payment', $run));
    }

    /** Payments the member may see: all, or with only the own sites those with somebody of these sites in them. */
    private function runs(): Builder
    {
        return ConWageRun::query()->when(! $this->everySite(), function ($q) {
            $mine = fn ($p) => $p->whereIn('party_id', Attendance::query()->done()->whereIn('operation_id', $this->operations())->select('party_id'));
            $q->where(fn ($q) => $q->whereHas('rows.payment', $mine)->orWhereHas('advances', $mine));
        });
    }

    /** Workers of the sites the member may see, or of one of them; everybody when all sites may be seen. @return Collection<string, Worker> by party id, by name */
    private function people(?ConProject $project, ?string $partyId): Collection
    {
        $all = $project === null && $this->everySite();

        return Worker::query()->with('party')->when($partyId !== null && Str::isUuid($partyId), fn ($q) => $q->where('party_id', $partyId))
            ->when(! $all, fn ($q) => $q->whereIn('party_id', Attendance::query()->done()->whereIn('operation_id', $this->operations($project))->select('party_id')))->get()
            ->sortBy(fn (Worker $w) => $w->name())->keyBy(fn (Worker $w) => (string) $w->party_id);
    }
}
