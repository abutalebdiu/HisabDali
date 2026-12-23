<?php

namespace App\Modules\ConBills\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ConBills\Models\ConBill;
use App\Modules\ConBills\Models\ConMoneyEntry;
use App\Modules\ConBills\Models\ConSecurity;
use App\Modules\ConBills\Requests\BillRequest;
use App\Modules\ConBills\Requests\BillSettingsRequest;
use App\Modules\ConBills\Requests\StepRequest;
use App\Modules\ConBills\Support\BillList;
use App\Modules\ConBills\Support\Bills;
use App\Modules\ConBills\Support\BillSettings;
use App\Modules\ConBills\Support\Securities;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vat\Support\VatSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M45.05 Running bills: the list, all of one project, writing one, giving it to the client, passing it into the books, printing it. Added by hand (batch 28). */
class ConBillController extends Controller
{
    use ForContractor;

    public function index(Request $request): View
    {
        $business = self::business();
        $project = self::picked($request->query('project'));
        $state = in_array($request->query('state'), BillList::SHOW, true) ? (string) $request->query('state') : null;
        $bills = BillList::page($business, $project, $state);

        return view('con_bills::index', ['bills' => $bills, 'worths' => Bills::worths($bills->pluck('project_id')->unique()->values()->all()), 'dues' => Bills::dues($bills->getCollection()), 'project' => $project, 'state' => $state,
            'projects' => BillList::projects($business), 'sums' => BillList::sums($business)]);
    }

    /** Everything of one project: bills, the client's money, securities. */
    public function project(string $project): View
    {
        $project = self::seenProject($project);
        $bills = ConBill::query()->where('project_id', $project->getKey())->where('state', '!=', ConBill::CANCELLED)->orderByDesc('no')->get();
        $securities = ConSecurity::query()->where('project_id', $project->getKey())->with('voucher')->orderByDesc('given_on')->get();

        return view('con_bills::project', ['project' => $project, 'money' => Bills::figures($project), 'bills' => $bills, 'worths' => Bills::worths([(string) $project->getKey()]), 'dues' => Bills::dues($bills),
            'entries' => ConMoneyEntry::query()->where('project_id', $project->getKey())->with(['voucher', 'deductions'])->orderByDesc('day')->orderByDesc('created_at')->limit(100)->get(), 'securities' => $securities, 'held' => Securities::heldMany($securities), 'accounts' => SalesBook::paymentAccounts(self::business()), 'cash' => SalesBook::cashAccountId(self::business())]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $project = self::picked($request->query('project'));

        if ($project === null || ! $project->isOpen()) {
            $options = Projects::options(self::business());

            return count($options) === 1 && $request->query('project') === null ? redirect()->route('panel.con_bills.create', ['project' => array_key_first($options)]) : view('con_bills::pick', ['options' => $options, 'to' => 'panel.con_bills.create', 'keep' => [], 'title' => __('con_bills.new')]);
        }

        return view('con_bills::form', $this->form($project, null));
    }

    public function edit(ConBill $bill): View|RedirectResponse
    {
        self::mayUse($bill->project);

        return $bill->isEditable() ? view('con_bills::form', $this->form($bill->project, $bill->load('lines'))) : redirect()->route('panel.con_bills.show', $bill);
    }

    /** More rows for pieces of work, with all that was typed; nothing is saved. */
    public function more(Request $request): RedirectResponse
    {
        $rows = array_values(array_filter((array) $request->input('lines'), 'is_array'));

        for ($i = 0; $i < 5 && count($rows) < BillSettings::get('max_lines'); $i++) {
            $rows[] = ['what' => ''];
        }

        return back()->withInput(['lines' => $rows] + $request->except(['_token', '_method', 'lines']));
    }

    public function store(BillRequest $request): RedirectResponse
    {
        $project = self::seenProject($request->input('project_id'));

        return $this->trying(function () use ($request, $project) {
            $bill = Bills::make($project, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.con_bills.show', $bill)->with('success', __('con_bills.done.saved'));
        });
    }

    public function update(BillRequest $request, ConBill $bill): RedirectResponse
    {
        self::mayUse($bill->project);

        return $this->trying(function () use ($request, $bill) {
            Bills::change($bill, $request->details());

            return redirect()->route('panel.con_bills.show', $bill)->with('success', __('con_bills.done.saved'));
        });
    }

    public function show(ConBill $bill): View
    {
        self::mayUse($bill->project);
        $bill->load(['project.party', 'project.operation', 'lines', 'voucher', 'creator:id,name', 'payments' => fn ($q) => $q->with('entry.voucher')]);
        $worth = Bills::worths([(string) $bill->project_id])[(string) $bill->getKey()] ?? ['before' => 0, 'this' => $bill->claim_paisa, 'upto' => $bill->claim_paisa];

        return view('con_bills::show', ['bill' => $bill, 'project' => $bill->project, 'worth' => $worth, 'due' => Bills::dues([$bill])[(string) $bill->getKey()], 'money' => Bills::figures($bill->project),
            'proposal' => Bills::retentionOf($bill->project, $worth['this']), 'today' => BillSettings::today(), 'vat' => VatSettings::own(self::business())['enabled'],
            // Bills are passed in their order.
            'earlier' => $bill->isEditable() ? ConBill::query()->where('project_id', $bill->project_id)->where('no', '<', $bill->no)->whereIn('state', [ConBill::DRAFT, ConBill::SENT])->orderBy('no')->first() : null]);
    }

    public function send(StepRequest $request, ConBill $bill): RedirectResponse
    {
        return $this->step($bill, 'sent', fn () => Bills::send($bill, (string) $request->validated('sent_on')));
    }

    public function certify(StepRequest $request, ConBill $bill): RedirectResponse
    {
        return $this->step($bill, 'certified', fn () => Bills::certify($bill, [
            'day' => (string) $request->validated('day'), 'upto' => $request->sum('upto'), 'this' => $request->sum('this'), 'retention' => $request->sum('retention'), 'advance' => $request->sum('advance') ?? 0, 'other' => $request->sum('other') ?? 0,
            'other_words' => $request->validated('other_words'), 'over_ok' => $request->boolean('over_ok'),
        ], (string) $request->user()->getKey()));
    }

    public function cancel(StepRequest $request, ConBill $bill): RedirectResponse
    {
        return $this->step($bill, 'cancelled', fn () => Bills::cancel($bill, (string) $request->validated('why')));
    }

    /** The voucher of a passed bill is taken back; BillKeeper watches the order. */
    public function reverse(StepRequest $request, ConBill $bill): RedirectResponse
    {
        abort_if($bill->voucher === null, 404);

        return $this->step($bill, 'uncertified', fn () => self::takeBack($bill->voucher, (string) $request->validated('why'), (string) $request->user()->getKey()));
    }

    /** The bill on paper, for the client. */
    public function print(ConBill $bill): View
    {
        self::mayUse($bill->project);
        $bill->load(['project.party', 'project.operation', 'lines']);
        $layout = PrintLayout::for(self::business(), 'invoice');

        return view('con_bills::print', ['layout' => $layout, 'title' => __('con_bills.paper.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, $bill->project->number().'/'.$bill->no), 'docDate' => PrintLayout::date($layout, $bill->billed_on),
            'bill' => $bill, 'project' => $bill->project, 'worth' => Bills::worths([(string) $bill->project_id])[(string) $bill->getKey()] ?? ['before' => 0, 'this' => $bill->claim_paisa, 'upto' => $bill->claim_paisa], 'rate' => $bill->project->retention_bp]);
    }

    public function settings(BillSettingsRequest $request): RedirectResponse
    {
        ProjectSettings::save(self::business(), $request->values());

        return back()->with('success', __('con_bills.done.settings'));
    }

    private function step(ConBill $bill, string $done, \Closure $do): RedirectResponse
    {
        self::mayUse($bill->project);

        return $this->trying(function () use ($bill, $done, $do) {
            $do();

            return redirect()->route($done === 'cancelled' ? 'panel.con_bills.project' : 'panel.con_bills.show', $done === 'cancelled' ? $bill->project_id : $bill)->with('success', __('con_bills.done.'.$done));
        }, route('panel.con_bills.show', $bill));
    }

    /** @return array<string, mixed> */
    private function form(ConProject $project, ?ConBill $bill): array
    {
        $worths = Bills::worths([(string) $project->getKey()]);
        $own = $bill === null ? null : $worths[(string) $bill->getKey()];
        $before = $own['before'] ?? (int) array_sum(array_column($worths, 'this'));
        $rows = $bill === null ? [] : $bill->lines->map(fn ($l) => ['what' => $l->what, 'quantity' => rtrim(rtrim((string) $l->quantity, '0'), '.'), 'unit' => $l->unit, 'rate' => rtrim(rtrim(number_format($l->rate_paisa / 100, 2, '.', ''), '0'), '.')])->all();

        return ['project' => $project->loadMissing(['party', 'operation']), 'bill' => $bill, 'no' => $bill->no ?? Bills::nextNo($project), 'before' => $before, 'rows' => $rows, 'count' => min((int) BillSettings::get('max_lines'), max(count((array) old('lines', [])), count($rows), 3)),
            'key' => (string) old('form_key', $bill->form_key ?? Str::uuid()), 'today' => BillSettings::today(), 'max' => BillSettings::get('max_lines')];
    }
}
