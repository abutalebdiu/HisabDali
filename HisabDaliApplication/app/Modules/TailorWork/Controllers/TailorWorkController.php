<?php

namespace App\Modules\TailorWork\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\TailorMeasures\Controllers\Refuses;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Modules\TailorOrders\Models\TailorPiece;
use App\Modules\TailorWork\Support\Board;
use App\Modules\TailorWork\Support\Work;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M62.03 The work for who sews (/panel/tailor_work): what comes first, one press on, one press back, the trial, who does it. No price, no mobile, no dues; measurements only with measure.view. Added by hand (batch 37). */
class TailorWorkController extends Controller
{
    use Refuses;

    /** ?step=… only orders with a piece at this step */
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $step = in_array($request->query('step'), TailorPiece::STEPS, true) ? (string) $request->query('step') : null;

        return view('tailor_work::index', ['groups' => Board::groups($business, $step === TailorPiece::DONE ? ['ready', ...Board::WORK] : Board::WORK, $step), 'steps' => Board::steps($business), 'step' => $step]);
    }

    public function show(TailorOrder $tailorOrder): View
    {
        return view('tailor_work::show', ['order' => $tailorOrder->load(['party', 'lines.garment', 'pieces']), 'names' => Work::names(CurrentBusiness::get())]);
    }

    /** steps[piece id] = the step it had on the page; only ticked ones when pieces[] is sent. */
    public function step(Request $request, TailorOrder $tailorOrder): RedirectResponse
    {
        $given = $request->validate(['steps' => ['required', 'array', 'max:200'], 'steps.*' => ['string', 'max:10'], 'one' => ['nullable', 'string', 'max:40'], 'pieces' => ['nullable', 'array', 'max:200'], 'pieces.*' => ['string', 'max:40']]);
        $seen = isset($given['one']) ? array_intersect_key($given['steps'], [$given['one'] => true]) : array_intersect_key($given['steps'], array_flip($given['pieces'] ?? []));

        return $this->doing(function () use ($request, $tailorOrder, $seen) {
            $done = Work::step($tailorOrder, $seen, (string) $request->user()->getKey());

            return back()->with('success', __('tailor_work.done.'.($tailorOrder->state === TailorOrder::READY ? 'ready' : 'step'), ['n' => Display::number($done), 'order' => $tailorOrder->number()]));
        });
    }

    public function back(TailorPiece $tailorPiece): RedirectResponse
    {
        return $this->doing(function () use ($tailorPiece) {
            Work::back($tailorPiece);

            return back()->with('success', __('tailor_work.done.back', ['tag' => $tailorPiece->tagText()]));
        });
    }

    public function trial(Request $request, TailorPiece $tailorPiece): RedirectResponse
    {
        $what = $request->validate(['what' => ['nullable', 'string', 'max:300']], [], ['what' => __('tailor_work.trial.what')])['what'] ?? null;

        return $this->doing(function () use ($request, $tailorPiece, $what) {
            $fits = $request->boolean('fits');
            Work::trial($tailorPiece, $fits, $what, (string) $request->user()->getKey());

            return back()->with('success', __('tailor_work.done.'.($fits ? 'fits' : 'fix'), ['tag' => $tailorPiece->tagText()]));
        });
    }

    public function worker(Request $request, TailorOrder $tailorOrder): RedirectResponse
    {
        $v = $request->validate(['worker' => ['nullable', 'string', 'max:60'], 'pieces' => ['nullable', 'array', 'max:200'], 'pieces.*' => ['string', 'max:40']], [], ['worker' => __('tailor_work.worker.name')]);

        return $this->doing(function () use ($v, $tailorOrder) {
            Work::worker($tailorOrder, $v['pieces'] ?? [], $v['worker'] ?? null);

            return back()->with('success', __('tailor_work.done.worker'));
        });
    }

    /** Behind measure.view (route): what to sew with the figures; no mobile, no price. */
    public function slip(TailorOrder $tailorOrder): View
    {
        $layout = PrintLayout::for(CurrentBusiness::get(), 'receipt', null, 'a5');

        return view('tailor_work::slip', ['layout' => $layout, 'title' => __('tailor_work.slip.title', [], $layout['language']), 'docNumber' => (string) $tailorOrder->serial, 'docDate' => PrintLayout::num($layout, $tailorOrder->taken_on->format('d-m-Y')), 'order' => $tailorOrder->load(['party', 'lines.garment', 'pieces'])]);
    }
}
