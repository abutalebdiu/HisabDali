<?php

namespace App\Modules\ConBills\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ConBills\Models\ConBill;
use App\Modules\ConBills\Models\ConDeduction;
use App\Modules\ConBills\Models\ConMoneyEntry;
use App\Modules\ConBills\Models\ConSecurity;
use App\Modules\ConBills\Requests\MoneyRequest;
use App\Modules\ConBills\Requests\StepRequest;
use App\Modules\ConBills\Support\BillList;
use App\Modules\ConBills\Support\Bills;
use App\Modules\ConBills\Support\BillSettings;
use App\Modules\ConBills\Support\ClientMoney;
use App\Modules\ConBills\Support\Deductions;
use App\Modules\ConBills\Support\Securities;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Sales\Support\SalesBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M45.05 Money of clients: taking it, looking at one entry, writing off what does not come back, the papers of what was taken off, and taking an entry back. Added by hand (batch 28). */
class ConMoneyController extends Controller
{
    use ForContractor;

    /** Sizes a receipt can be printed on. */
    private const PAPERS = ['a4', 'a5', 'thermal80'];

    public function create(Request $request): View
    {
        $business = self::business();
        $kind = array_key_exists((string) (is_string($request->query('kind')) ? $request->query('kind') : ''), ClientMoney::PARTS) ? (string) $request->query('kind') : 'bill';
        $project = self::picked($request->query('project'));

        if ($project === null) {
            // Money also comes after a project is over.
            return view('con_bills::pick', ['options' => BillList::projects($business), 'to' => 'panel.con_bills.money.create', 'keep' => ['kind' => $kind], 'title' => __('con_bills.money.title')]);
        }

        $bills = ConBill::query()->where('project_id', $project->getKey())->where('state', ConBill::CERTIFIED)->orderBy('no')->get();
        $dues = array_filter(Bills::dues($bills), fn (int $due) => $due > 0);
        $securities = ConSecurity::query()->where('project_id', $project->getKey())->where('form', 'money')->with('voucher')->orderBy('given_on')->get();
        $held = array_filter(Securities::heldMany($securities), fn (int $n) => $n > 0);

        return view('con_bills::money.create', ['project' => $project, 'kind' => $kind, 'parts' => ClientMoney::PARTS[$kind], 'money' => Bills::figures($project), 'bills' => $bills->filter(fn (ConBill $b) => isset($dues[(string) $b->getKey()])), 'dues' => $dues,
            'securities' => $securities->filter(fn (ConSecurity $s) => isset($held[(string) $s->getKey()])), 'held' => $held, 'bill' => is_string($request->query('bill')) ? $request->query('bill') : null, 'security' => is_string($request->query('security')) ? $request->query('security') : null,
            'accounts' => SalesBook::paymentAccounts($business), 'cash' => SalesBook::cashAccountId($business), 'key' => (string) old('form_key', Str::uuid()), 'today' => BillSettings::today(), 'decided' => BillSettings::isDecided($business)]);
    }

    public function store(MoneyRequest $request): RedirectResponse
    {
        $project = self::seenProject($request->input('project_id'));

        return $this->trying(function () use ($request, $project) {
            $entry = ClientMoney::receive($project, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.con_bills.money.show', $entry)->with('success', __('con_bills.done.money'));
        });
    }

    public function show(string $entry): View
    {
        $entry = $this->entry($entry);
        $entry->load(['project.party', 'security', 'voucher', 'creator:id,name', 'payments.bill', 'deductions']);

        return view('con_bills::money.show', ['entry' => $entry, 'settled' => str_ends_with($entry->kind, '_settled') ? ConDeduction::query()->where('settled_entry_id', $entry->getKey())->with(['project', 'entry'])->get() : collect()]);
    }

    /** What is left of the client's advance, or some of it, goes back to him. */
    public function giveBack(StepRequest $request, string $project): RedirectResponse
    {
        $project = self::seenProject($project);

        return $this->trying(function () use ($request, $project) {
            $entry = ClientMoney::giveBack($project, ['amount' => (int) $request->sum('amount'), 'day' => $request->validated('day'), 'account_id' => $request->validated('account_id'), 'note' => $request->validated('words'), 'form_key' => $request->validated('form_key')], (string) $request->user()->getKey());

            return redirect()->route('panel.con_bills.money.show', $entry)->with('success', __('con_bills.done.given_back'));
        });
    }

    /** A receipt for the client's money (?paper=a4|a5|thermal80), or a paper for the advance he got back. */
    public function print(Request $request, string $entry): View
    {
        $entry = $this->entry($entry);
        abort_unless($entry->hasReceipt(), 404);
        $entry->load(['project.party', 'project.operation', 'voucher', 'deductions', 'payments.bill']);
        $paper = in_array($request->query('paper'), self::PAPERS, true) ? (string) $request->query('paper') : null;
        $layout = PrintLayout::for(self::business(), 'receipt', null, $paper);
        $back = $entry->kind === ConMoneyEntry::ADVANCE_BACK;

        return view('con_bills::money.print', ['layout' => $layout, 'title' => __('con_bills.receipt.'.($back ? 'title_back' : 'title'), [], $layout['language']), 'docNumber' => PrintLayout::num($layout, $entry->voucher->number), 'docDate' => PrintLayout::date($layout, $entry->day),
            'entry' => $entry, 'back' => $back, 'papers' => self::PAPERS]);
    }

    /** Retention or security money that will not come back. */
    public function lose(StepRequest $request, string $project): RedirectResponse
    {
        $project = self::seenProject($project);

        return $this->trying(function () use ($request, $project) {
            $entry = ClientMoney::lose($project, ['kind' => $request->validated('kind'), 'security_id' => $request->validated('security_id'), 'amount' => (int) $request->sum('amount'), 'day' => $request->validated('day'), 'reason' => $request->validated('why'), 'form_key' => $request->validated('form_key')], (string) $request->user()->getKey());

            return redirect()->route('panel.con_bills.money.show', $entry)->with('success', __('con_bills.done.lost'));
        });
    }

    public function reverse(StepRequest $request, string $entry): RedirectResponse
    {
        $entry = $this->entry($entry);

        return $this->trying(function () use ($request, $entry) {
            self::takeBack($entry->voucher, (string) $request->validated('why'), (string) $request->user()->getKey());

            return redirect()->route('panel.con_bills.money.show', $entry)->with('success', __('con_bills.done.reversed'));
        }, route('panel.con_bills.money.show', $entry));
    }

    public function paper(StepRequest $request, string $deduction): RedirectResponse
    {
        $row = Deductions::seen(self::business())->findOrFail($deduction);
        Deductions::paper($row, ['no' => $request->validated('no'), 'on' => $request->validated('on'), 'got' => $request->boolean('got')], (string) $request->user()->getKey());

        return back()->with('success', __('con_bills.done.paper'));
    }

    /** An entry of a project the member may see; one that settles several projects only for who sees them all. */
    private function entry(string $id): ConMoneyEntry
    {
        $entry = ConMoneyEntry::query()->with(['project', 'voucher'])->findOrFail($id);

        if ($entry->project !== null) {
            self::mayUse($entry->project);
        } else {
            $projects = ConDeduction::query()->where('settled_entry_id', $entry->getKey())->with('project')->get()->pluck('project')->unique('id');
            $projects->each(fn ($p) => self::mayUse($p));
        }

        return $entry;
    }
}
