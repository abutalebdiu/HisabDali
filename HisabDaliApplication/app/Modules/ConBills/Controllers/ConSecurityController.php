<?php

namespace App\Modules\ConBills\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ConBills\Models\ConSecurity;
use App\Modules\ConBills\Requests\SecurityRequest;
use App\Modules\ConBills\Requests\StepRequest;
use App\Modules\ConBills\Support\BillReports;
use App\Modules\ConBills\Support\BillSettings;
use App\Modules\ConBills\Support\Securities;
use App\Modules\ConBills\Support\SecurityList;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\Sales\Support\SalesBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M45.05 What clients hold: retention by project, tender and performance money, guarantees of banks. Added by hand (batch 28). */
class ConSecurityController extends Controller
{
    use ForContractor;

    public function index(Request $request): View|Response
    {
        $business = self::business();
        $all = $request->boolean('all');
        $securities = ConSecurity::query()->whereIn('project_id', Projects::seen($business)->select('con_projects.id'))->with(['project.party', 'voucher', 'creator:id,name'])->orderByRaw('ends_on asc nulls last')->orderBy('given_on')->get();
        $held = Securities::heldMany($securities);
        $rows = $securities->map(fn (ConSecurity $s) => ['row' => $s, 'held' => $held[(string) $s->getKey()], 'state' => Securities::state($s, $held[(string) $s->getKey()])]);
        $rows = $all ? $rows : $rows->reject(fn (array $r) => in_array($r['state'], ['done', 'void'], true))->values();
        $retentions = SecurityList::retentions($business, Projects::seen($business));

        return BillReports::export($request, BillReports::HELD, fn () => BillReports::held($retentions, $rows->all()))
            ?? view('con_bills::securities.index', ['retentions' => $retentions, 'rows' => $rows, 'all' => $all, 'formats' => BillReports::formats($request, BillReports::HELD), 'today' => BillSettings::today(),
                'sums' => ['retention' => (int) array_sum(array_column($retentions, 'held')), 'money' => (int) array_sum($held), 'guarantee' => (int) $rows->filter(fn (array $r) => ! $r['row']->isMoney() && $r['row']->closed_on === null)->sum(fn (array $r) => $r['row']->amount_paisa)]]);
    }

    public function create(Request $request): View
    {
        $business = self::business();
        $project = self::picked($request->query('project'));

        return view('con_bills::securities.create', ['project' => $project, 'projects' => Projects::options($business), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => SalesBook::cashAccountId($business), 'key' => (string) old('form_key', Str::uuid()), 'today' => BillSettings::today()]);
    }

    public function store(SecurityRequest $request): RedirectResponse
    {
        $project = self::seenProject($request->input('project_id'));

        return $this->trying(function () use ($request, $project) {
            Securities::give($project, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.con_bills.securities')->with('success', __('con_bills.done.security'));
        });
    }

    public function show(ConSecurity $security): View
    {
        self::mayUse($security->project);
        $security->load(['project.party', 'voucher', 'creator:id,name', 'steps' => fn ($q) => $q->with('voucher')]);
        $held = Securities::held($security);

        return view('con_bills::securities.show', ['security' => $security, 'held' => $held, 'state' => Securities::state($security, $held), 'today' => BillSettings::today()]);
    }

    public function update(SecurityRequest $request, ConSecurity $security): RedirectResponse
    {
        return $this->step($security, 'security_changed', fn () => Securities::change($security, $request->details()));
    }

    public function close(StepRequest $request, ConSecurity $security): RedirectResponse
    {
        return $this->step($security, 'closed', fn () => Securities::close($security, (string) $request->validated('day'), $request->validated('words')));
    }

    /** Security money written by mistake. */
    public function reverse(StepRequest $request, ConSecurity $security): RedirectResponse
    {
        abort_if($security->voucher === null, 404);

        return $this->step($security, 'reversed', fn () => self::takeBack($security->voucher, (string) $request->validated('why'), (string) $request->user()->getKey()));
    }

    private function step(ConSecurity $security, string $done, \Closure $do): RedirectResponse
    {
        self::mayUse($security->project);

        return $this->trying(function () use ($security, $done, $do) {
            $do();

            return redirect()->route('panel.con_bills.securities.show', $security)->with('success', __('con_bills.done.'.$done));
        }, route('panel.con_bills.securities.show', $security));
    }
}
