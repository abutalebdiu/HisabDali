<?php

namespace App\Modules\GarageBills\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageBills\Requests\BillRequest;
use App\Modules\GarageBills\Requests\JobMoneyRequest;
use App\Modules\GarageBills\Support\BillList;
use App\Modules\GarageBills\Support\JobMoney;
use App\Modules\GarageBills\Support\Others;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Support\Consents;
use App\Modules\GarageJobs\Support\Jobs;
use App\Modules\GarageJobs\Support\Lines;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Stock\Support\Num;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M84.03 Bills of a garage (/panel/garage_bills): what waits for a bill, what is owed, the form of a bill, its page and papers, money before and after it. Written by hand: a bill is a process, not a list with a form. Added by hand (batch 47). */
class GarageBillController extends Controller
{
    use RefusesGarage;

    /** ?tab=ready|owed|all, ?q=… the number of a vehicle, a customer or a card, ?from= & ?to= days of the bills */
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $words = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $tab = in_array($request->query('tab'), BillList::TABS, true) ? (string) $request->query('tab') : BillList::TABS[0];
        [$from, $to] = [$this->day($request, 'from'), $this->day($request, 'to')];
        $jobs = $bills = null;

        if ($words !== '') {
            $jobs = BillList::matching(BillList::ready($business), $business, $words)->with(['vehicle', 'party'])->limit(BillList::PER_PAGE)->get();
            $bills = BillList::matching(BillList::bills($business), $business, $words)->with(['job.vehicle', 'job.party'])->paginate(BillList::PER_PAGE)->withQueryString();
        } elseif ($tab === 'ready') {
            $jobs = BillList::ready($business)->with(['vehicle', 'party'])->paginate(BillList::PER_PAGE)->withQueryString();
        } elseif ($tab === 'owed') {
            $owed = BillList::owed($business);
            $page = max(1, (int) $request->query('page', 1));
            $mine = $owed->forPage($page, BillList::PER_PAGE)->pluck('bill');
            GarageBill::query()->getModel()->newCollection($mine->all())->load(['job.vehicle', 'job.party']);
            $bills = new LengthAwarePaginator($mine, $owed->count(), BillList::PER_PAGE, $page, ['path' => $request->url(), 'query' => $request->query()]);
        } else {
            $bills = BillList::bills($business)->when($from, fn ($q) => $q->where('given_on', '>=', $from))->when($to, fn ($q) => $q->where('given_on', '<=', $to))->with(['job.vehicle', 'job.party'])->paginate(BillList::PER_PAGE)->withQueryString();
        }

        $all = collect($jobs?->all() ?? [])->concat(collect($bills?->items() ?? [])->pluck('job'));

        return view('garage_bills::index', ['tab' => $tab, 'tabs' => BillList::TABS, 'words' => $words, 'jobs' => $jobs, 'bills' => $bills, 'money' => JobMoney::figuresOf($business, $all), 'from' => $from, 'to' => $to, 'sum' => isset($owed) ? $owed->sum('money.due') : null]);
    }

    /** The form of the bill, filled with what stands on the card. */
    public function create(GarageJob $garageJob): View|RedirectResponse
    {
        if (($bill = JobMoney::standing($garageJob)) !== null) {
            return redirect()->route('panel.garage_bills.show', $bill);
        }
        if ($garageJob->step !== GarageJob::READY) {
            return redirect()->route('panel.garage_jobs.show', $garageJob)->with('error', __('garage_bills.errors.not_ready'));
        }

        $business = CurrentBusiness::get();
        $draft = JobMoney::draft($garageJob);

        return view('garage_bills::create', ['job' => $garageJob->load(['vehicle', 'party']), 'draft' => $draft, 'money' => JobMoney::figures($garageJob), 'here' => $this->here($business, $draft['rows']), // A price that is not written yet makes it more than he agreed to.
            'ask' => $draft['rows'] !== [] && ($draft['total'] > 0 || $draft['missing'] > 0) && Consents::missing($garageJob, $draft['missing'] > 0 ? ['pays' => PHP_INT_MAX, 'sum' => PHP_INT_MAX] : ['pays' => $draft['total'], 'sum' => $draft['subtotal']], $business), 'agreed' => Consents::last($garageJob),
            'stores' => SalesForms::storeOptions($business), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => $this->key()]);
    }

    public function store(BillRequest $request, GarageJob $garageJob): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageJob) {
            $bill = JobMoney::bill($garageJob, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.garage_bills.show', $bill)->with('success', __('garage_bills.done.'.($garageJob->step === GarageJob::DELIVERED ? 'made_delivered' : 'made'), ['n' => $garageJob->number()]));
        });
    }

    /** The bill as it would be now, on paper and marked as not final. */
    public function draft(Request $request, GarageJob $garageJob): View|RedirectResponse
    {
        if (($bill = JobMoney::standing($garageJob)) !== null) {
            return redirect()->route('panel.garage_bills.paper', $bill);
        }

        [$layout, $paper] = $this->paper($request);
        $draft = JobMoney::draft($garageJob);
        $rows = array_map(fn (array $r) => ['kind' => $r['line']->kind, 'name' => $r['line']->name, 'qty' => $r['line']->qtyText(), 'amount' => $r['rate'] === null ? null : $r['amount'], 'free' => $r['free']], $draft['rows']);

        return view('garage_bills::paper', ['layout' => $layout, 'paper' => $paper, 'title' => __('garage_bills.paper.draft_title', [], $layout['language']), 'docNumber' => (string) $garageJob->serial, 'docDate' => PrintLayout::num($layout, date('d-m-Y', strtotime(JobMoney::today()))),
            'job' => $garageJob->load(['vehicle', 'party', 'problems']), 'bill' => null, 'rows' => $rows, 'sums' => ['subtotal' => $draft['subtotal'], 'discount' => 0, 'vat' => $draft['vat'], 'total' => $draft['total']], 'money' => JobMoney::figures($garageJob), 'warranty' => [], 'next' => []]);
    }

    public function show(GarageBill $garageBill): View
    {
        $business = CurrentBusiness::get();
        $bill = $garageBill->load(['job.vehicle', 'job.party', 'lines', 'voucher']);

        return view('garage_bills::show', ['bill' => $bill, 'job' => $bill->job, 'money' => JobMoney::figures($bill->job), 'papers' => JobMoney::papers($bill->job), 'sums' => $this->sums($bill), 'warranty' => Others::warranty($bill->job), 'next' => Others::next($bill->job),
            'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => $this->key()]);
    }

    /** What the customer takes home: the vehicle, km, the work and parts, the warranty and the next service. */
    public function printed(Request $request, GarageBill $garageBill): View
    {
        [$layout, $paper] = $this->paper($request);
        $bill = $garageBill->load(['job.vehicle', 'job.party', 'job.problems', 'lines.jobLine', 'voucher']);
        $rows = $bill->lines->map(fn ($l) => ['kind' => $l->kind, 'name' => $l->name, 'qty' => $l->jobLine?->qtyText() ?? $l->qtyText(), 'amount' => Num::mulDiv(Num::parse((string) $l->qty, Num::QTY), $l->rate_paisa, 1000), 'free' => $l->free])->all();

        return view('garage_bills::paper', ['layout' => $layout, 'paper' => $paper, 'title' => __('garage_bills.paper.title', [], $layout['language']), 'docNumber' => (string) ($bill->voucher?->number ?? $bill->job->serial), 'docDate' => PrintLayout::num($layout, $bill->given_on->format('d-m-Y')),
            'job' => $bill->job, 'bill' => $bill, 'rows' => $rows, 'sums' => $this->sums($bill), 'money' => JobMoney::figures($bill->job), 'warranty' => $bill->stands() ? Others::warranty($bill->job) : [], 'next' => $bill->stands() ? Others::next($bill->job) : []]);
    }

    /** Money of one job: an advance or a payment, what goes back, the papers. */
    public function money(GarageJob $garageJob): View
    {
        $business = CurrentBusiness::get();

        return view('garage_bills::money', ['job' => $garageJob->load(['vehicle', 'party']), 'money' => JobMoney::figures($garageJob), 'papers' => JobMoney::papers($garageJob), 'accounts' => SalesBook::paymentAccounts($business), 'cash' => (string) SalesBook::cashAccountId($business), 'key' => $this->key()]);
    }

    public function take(JobMoneyRequest $request, GarageJob $garageJob): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageJob) {
            $voucher = JobMoney::take($garageJob, ['form_key' => $request->validated('form_key'), 'amount' => $request->validated('paid'), 'account_id' => $request->validated('account_id')], (string) $request->user()->getKey());

            return back()->with('success', __('garage_bills.done.paid', ['sum' => Money::show((int) $voucher->total_paisa)]));
        });
    }

    /** Money that was given for the job goes back, or is kept by an own press. */
    public function back(JobMoneyRequest $request, GarageJob $garageJob): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageJob) {
            $userId = (string) $request->user()->getKey();
            $sum = $request->paisa('back');
            $keep = $request->validated('how') === 'keep';
            $key = $request->validated('form_key');
            $keep ? JobMoney::keep($garageJob, $sum, $userId, $key) : JobMoney::giveBack($garageJob, $sum, $request->validated('account_id'), $userId, $key);

            return back()->with('success', __('garage_bills.done.'.($keep ? 'kept' : 'back'), ['sum' => Money::show($sum)]));
        });
    }

    public function deliver(JobMoneyRequest $request, GarageBill $garageBill): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageBill) {
            $garageBill->stands() || abort(404);
            Jobs::deliver($garageBill->job, JobMoney::today(), (string) $request->user()->getKey(), $request->validated('taken_by'));

            return redirect()->route('panel.garage_bills.show', $garageBill)->with('success', __('garage_bills.done.delivered', ['n' => $garageBill->job->number()]));
        });
    }

    public function undo(JobMoneyRequest $request, GarageBill $garageBill): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageBill) {
            JobMoney::undo($garageBill, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.garage_jobs.show', $garageBill->job_id)->with('success', __('garage_bills.done.undone', ['n' => $garageBill->job->number()]));
        });
    }

    // -------------------------------------------------------------- inside

    /** @return array{subtotal: int, discount: int, vat: int, total: int} of the sale; total less what came back */
    private function sums(GarageBill $bill): array
    {
        $lines = $bill->voucher === null ? collect() : SalesBook::lines($bill->voucher, 'item');

        return ['subtotal' => (int) $lines->sum('amount_paisa'), 'discount' => (int) $lines->sum('discount_paisa'), 'vat' => (int) ($bill->voucher?->metaValue('vat_total_paisa') ?? 0), 'total' => (int) ($bill->voucher?->total_paisa ?? 0)];
    }

    /** What lies in the store of the parts of the stock. @return array<string, int> item id => thousandths */
    private function here(Business $business, array $rows): array
    {
        return Lines::inStock($business, collect($rows)->pluck('line')->filter(fn ($l) => $l->item?->track_stock)->pluck('item_id')->map(strval(...))->unique()->values()->all());
    }

    /** @return array{0: array<string, mixed>, 1: string} */
    private function paper(Request $request): array
    {
        $paper = $request->query('paper') === 'thermal80' ? 'thermal80' : 'a5';

        return [PrintLayout::for(CurrentBusiness::get(), 'receipt', null, $paper), $paper];
    }

    private function key(): string
    {
        return is_string(old('form_key')) ? old('form_key') : (string) Str::uuid();
    }

    private function day(Request $request, string $name): ?string
    {
        $day = BanglaInput::digits(is_string($request->query($name)) ? (string) $request->query($name) : '');

        return is_string($day) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 && strtotime($day) !== false ? $day : null;
    }
}
