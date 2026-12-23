<?php

namespace App\Modules\PressEstimates\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PressEstimates\Models\PressEstimate;
use App\Modules\PressEstimates\Requests\EstimateRequest;
use App\Modules\PressEstimates\Support\EstimateForm;
use App\Modules\PressEstimates\Support\Estimates;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\Quotations\Support\QuotationException;
use App\Modules\SalonPackages\Support\Buyers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M46.02 Estimates of a press: list, work out, save, one estimate, and the quotation made from it. Added by hand (batch 28). */
class PressEstimateController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $words = mb_substr(trim((string) BanglaInput::digits(is_string($request->query('q')) ? $request->query('q') : '')), 0, 60);

        return view('press_estimates::index', [
            'estimates' => Estimates::search($business, $words)->with(['party:id,name', 'quotation:id,number,status'])->orderByDesc('serial')->paginate((int) PressSettings::get('per_page'))->withQueryString(),
            'words' => $words, 'any' => $words !== '' || Estimates::query($business)->exists(),
        ]);
    }

    /** Without a kind the page asks for it first: the questions depend on it. ?like= takes an old one. */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $like = Str::isUuid($request->query('like')) ? Estimates::query($business)->find($request->query('like')) : null;
        $kind = old('kind', $like?->kind ?? $request->query('kind'));

        if (! in_array($kind, PressEstimate::KINDS, true)) {
            return view('press_estimates::kinds');
        }

        return $this->form(null, $like === null ? EstimateForm::fresh($business, $kind) + ['party_id' => $request->query('party')] : EstimateForm::of($like, false, false), $like);
    }

    public function store(EstimateRequest $request): RedirectResponse
    {
        return $this->keep($request, null);
    }

    public function show(PressEstimate $pressEstimate): View
    {
        $pressEstimate->load(['party', 'quotation', 'creator:id,name']);

        return view('press_estimates::show', [
            'estimate' => $pressEstimate, 'open' => Estimates::isOpen($pressEstimate), 'cost' => Access::allows('service.press.estimate.cost'), 'quotation' => $pressEstimate->liveQuotation(),
            'mayQuote' => $may = Estimates::mayQuote(CurrentBusiness::get()), 'drafts' => $may && Access::allows('core.sales.quotation.update') ? Estimates::drafts(CurrentBusiness::get(), $pressEstimate) : collect(), 'jobs' => PressJob::query()->with('operation')->where('estimate_id', $pressEstimate->getKey())->orderBy('created_at')->get(),
        ]);
    }

    public function edit(PressEstimate $pressEstimate): View|RedirectResponse
    {
        $cost = Access::allows('service.press.estimate.cost');
        $why = match (true) {
            ! Estimates::isOpen($pressEstimate) => ($q = $pressEstimate->liveQuotation()) !== null ? new PressException('quoted', ['number' => $q->number]) : new PressException('has_job'),
            ! $cost && Estimates::hasMoney((array) $pressEstimate->data) => new PressException('cost_right'),
            default => null,
        };

        return $why !== null
            ? redirect()->route('panel.press_estimates.show', $pressEstimate)->with('error', $why->userMessage())
            : $this->form($pressEstimate, EstimateForm::of($pressEstimate, $cost), $pressEstimate);
    }

    public function update(EstimateRequest $request, PressEstimate $pressEstimate): RedirectResponse
    {
        return $this->keep($request, $pressEstimate);
    }

    public function destroy(PressEstimate $pressEstimate): RedirectResponse
    {
        return $this->trying(function () use ($pressEstimate) {
            Estimates::delete($pressEstimate);

            return redirect()->route('panel.press_estimates.index')->with('success', __('press_estimates.done.deleted', ['n' => $pressEstimate->number()]));
        });
    }

    /** "কোটেশন বানান" */
    public function quote(Request $request, PressEstimate $pressEstimate): RedirectResponse
    {
        abort_unless(Estimates::mayQuote(CurrentBusiness::get()), 403);
        $request->merge(['mobile' => BanglaInput::mobile($request->input('mobile'))]);
        $v = $request->validate(['into' => ['nullable', 'uuid'], 'options' => ['nullable', 'array', 'max:'.PressSettings::get('quantities')], 'options.*' => ['integer', 'min:0'], 'customer_name' => ['nullable', ...FieldRules::shortText(100)], 'mobile' => ['nullable', ...FieldRules::mobile()]], [], (array) __('press_estimates.fields'));

        abort_if(filled($v['into'] ?? null) && ! Access::allows('core.sales.quotation.update'), 403);

        return $this->trying(function () use ($request, $pressEstimate, $v) {
            $quotation = Estimates::quote(CurrentBusiness::get(), $pressEstimate, array_map(intval(...), $v['options'] ?? []), $v, (string) $request->user()->getKey(), $v['into'] ?? null);

            return redirect()->route('panel.quotations.show', $quotation)->with('success', __('press_estimates.done.quoted', ['number' => $quotation->number]));
        });
    }

    private function keep(EstimateRequest $request, ?PressEstimate $row): RedirectResponse
    {
        [$business, $data, $cost] = [CurrentBusiness::get(), $request->details(), Access::allows('service.press.estimate.cost')];
        $page = $row === null ? redirect()->route('panel.press_estimates.create', ['kind' => $data['kind']]) : redirect()->route('panel.press_estimates.edit', $row);
        $page->setTargetUrl($page->getTargetUrl().'#result');
        // Back on the page: the boxes as they were understood (empty quantities closed up, figures that no longer belong let go).
        $input = array_replace($request->except(['look', '_token', '_method', 'typed_for', 'typed_qty']), ['quantities' => $data['quantities'], 'typed' => EstimateForm::boxes($data['typed'], $cost)]);
        $look = fn () => $page->withInput($input)->with('press_look', Estimates::look($business, $data, $cost)['result'])->with('press_let_go', $request->letGo ? __('press_estimates.let_go') : null);

        return $this->trying(function () use ($request, $row, $business, $data, $cost, $look) {
            if ($request->looking() || $request->letGo) {
                return $look();
            }

            try {
                $saved = Estimates::save($business, $row, $data, $request->about(), (string) $request->user()->getKey(), $cost);
            } catch (PressException $e) {
                return $e->reason === 'missing' ? $look()->with('error', $e->userMessage()) : throw $e;
            }

            return redirect()->route('panel.press_estimates.show', $saved)->with('success', __('press_estimates.done.saved', ['n' => $saved->number()]));
        });
    }

    /** @param array<string, mixed> $start */
    private function form(?PressEstimate $row, array $start, ?PressEstimate $lists): View
    {
        $business = CurrentBusiness::get();

        return view('press_estimates::form', ['estimate' => $row, 'start' => $start, 'key' => (string) old('form_key', Str::uuid()), 'look' => session('press_look') ?? (session()->hasOldInput() ? null : $row?->result), 'cost' => Access::allows('service.press.estimate.cost'), 'letGo' => session('press_let_go'), 'like' => $row === null ? $lists : null,
            'customers' => Buyers::options($business), 'kind' => (string) (old('kind') ?? $start['kind'])] + EstimateForm::lists($business, $lists));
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
