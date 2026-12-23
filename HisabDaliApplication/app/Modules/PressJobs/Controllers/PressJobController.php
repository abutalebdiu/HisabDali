<?php

namespace App\Modules\PressJobs\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Operation;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\PressEstimates\Support\Estimates;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Requests\JobRequest;
use App\Modules\PressJobs\Support\JobBoard;
use App\Modules\PressJobs\Support\JobMoney;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\QuotationException;
use App\Modules\SalonPackages\Support\Buyers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M46.01 Jobs of a press: the board, one job, its steps, the job card, and the quotation its money is with. Added by hand (batch 28). */
class PressJobController extends Controller
{
    private const TABS = ['board', 'delivered', 'cancelled'];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $words = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);
        $party = Str::isUuid($request->query('party')) ? (string) $request->query('party') : null;
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'board';
        $list = match (true) {
            $words !== '' => Jobs::search($business, $words),
            $party !== null => Jobs::query($business)->where('party_id', $party),
            $tab !== 'board' => Jobs::query($business)->where('state', $tab),
            default => null,
        };

        return view('press_jobs::index', [
            'words' => $words, 'party' => $party, 'tab' => $list === null || $tab !== 'board' ? $tab : null, 'tabs' => self::TABS, 'customers' => Buyers::options($business), 'any' => Jobs::query($business)->exists(),
            'board' => $list === null ? JobBoard::of($business) : null, 'jobs' => $list?->orderByDesc('serial')->paginate((int) PressSettings::get('per_page'))->withQueryString(),
        ]);
    }

    /** ?estimate=…&option=0, ?quotation=…&line=1, ?like=… or an empty page. */
    public function create(Request $request): View|RedirectResponse
    {
        $business = CurrentBusiness::get();
        $given = fn (string $name, string $box) => ($id = old($box, $request->query($name))) !== null && Str::isUuid($id) ? (string) $id : null;
        $start = Jobs::start($business, $given('estimate', 'estimate_id'), (int) old('estimate_option', $request->query('option', 0)), $given('quotation', 'quotation_id'), (int) old('quotation_line', $request->query('line', 1)), $given('like', 'like'));

        if (isset($start['quotation_id'])) {
            $q = Quotation::query()->findOrFail($start['quotation_id']);

            if (($there = Jobs::ofQuotation($q)[$start['quotation_line']] ?? null) !== null) {
                return redirect()->route('panel.press_jobs.show', $there);
            }
            if (! Jobs::agreed($q)) {
                return redirect()->route('panel.quotations.show', $q)->with('error', (new PressException('not_agreed', ['number' => $q->number]))->userMessage());
            }
        }

        return $this->form(null, $start + ['party_id' => Str::isUuid($request->query('party')) ? $request->query('party') : null, 'kind' => null], isset($start['quotation_id']));
    }

    public function store(JobRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $job = Jobs::create(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.press_jobs.show', $job)->with('success', __('press_jobs.done.created', ['n' => $job->number()]));
        });
    }

    public function show(PressJob $pressJob): View
    {
        $pressJob->load(['operation', 'party:id,name', 'estimate', 'quotation', 'creator:id,name']);
        $q = $pressJob->liveQuotation();
        $prices = Access::allows('service.press.estimate.view');

        return view('press_jobs::show', [
            'job' => $pressJob, 'quotation' => $q, 'prices' => $prices, 'money' => $q !== null && $prices ? JobMoney::of($q) : null, 'sisters' => $q === null ? 0 : count(Jobs::ofQuotation($q)) - ($pressJob->state === PressJob::CANCELLED ? 0 : 1),
            'steps' => StatusFlow::for('operation', Operation::PRESS_JOB)->allowedFrom($pressJob->state), 'mayQuote' => Estimates::mayQuote(CurrentBusiness::get()),
        ]);
    }

    public function edit(PressJob $pressJob): View|RedirectResponse
    {
        if (! $pressJob->isOpen()) {
            return redirect()->route('panel.press_jobs.show', $pressJob)->with('error', (new PressException('state', ['state' => $pressJob->stateLabel()]))->userMessage());
        }

        return $this->form($pressJob, ['customer_name' => $pressJob->party_id === null ? $pressJob->customer_name : null, 'mobile' => $pressJob->party_id === null ? $pressJob->mobile : null, 'due_on' => $pressJob->due_on->toDateString(), 'proof_on' => $pressJob->proof_on?->toDateString()] + $pressJob->attributesToArray(), $pressJob->liveQuotation() !== null);
    }

    public function update(JobRequest $request, PressJob $pressJob): RedirectResponse
    {
        return $this->trying(function () use ($request, $pressJob) {
            Jobs::change($pressJob, $request->details());

            return redirect()->route('panel.press_jobs.show', $pressJob)->with('success', __('press_jobs.done.updated', ['n' => $pressJob->number()]));
        });
    }

    public function move(Request $request, PressJob $pressJob): RedirectResponse
    {
        return $this->trying(function () use ($request, $pressJob) {
            $to = is_string($request->input('to')) ? (string) $request->input('to') : '';
            Jobs::move($pressJob, $to, is_string($request->input('reason')) ? (string) $request->input('reason') : null);

            return redirect()->route('panel.press_jobs.show', $pressJob)->with('success', __('press_jobs.done.moved', ['n' => $pressJob->number(), 'state' => $pressJob->stateLabel()]));
        });
    }

    /** A quotation for a job without one; ordered at once by who may do that, so an advance can be taken. */
    public function quote(Request $request, PressJob $pressJob): RedirectResponse
    {
        abort_unless(Estimates::mayQuote(CurrentBusiness::get()), 403);

        return $this->trying(function () use ($request, $pressJob) {
            $q = Jobs::quote($pressJob, (string) $request->user()->getKey(), Access::allows('core.sales.quotation.update'));

            return redirect()->route('panel.press_jobs.show', $pressJob)->with('success', __('press_jobs.done.quoted', ['number' => $q->displayNumber()]));
        });
    }

    /** For the workshop: what to print, never what it costs and no mobile. */
    public function card(Request $request, PressJob $pressJob): View
    {
        $layout = PrintLayout::for(CurrentBusiness::get(), 'invoice', paper: $request->query('paper') === 'a5' ? 'a5' : 'a4');

        return view('press_jobs::print.card', ['layout' => ['show_signature' => false] + $layout, 'job' => $pressJob->load(['operation', 'estimate']), 'title' => __('press_jobs.card.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, $pressJob->code()), 'docDate' => PrintLayout::num($layout, $pressJob->created_at->timezone('Asia/Dhaka')->format('d-m-Y'))]);
    }

    /** @param array<string, mixed> $start */
    private function form(?PressJob $job, array $start, bool $fixed): View
    {
        return view('press_jobs::form', ['job' => $job, 'start' => $start, 'fixed' => $fixed, 'prices' => Access::allows('service.press.estimate.view'), 'key' => (string) old('form_key', Str::uuid()), 'customers' => $fixed ? [] : Buyers::options(CurrentBusiness::get())]);
    }

    /** @param Closure(): RedirectResponse $do */
    private function trying(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (PressException|QuotationException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }
    }
}
