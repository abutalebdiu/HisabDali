<?php

namespace App\Modules\LaundryWork\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Models\LaundryPiece;
use App\Modules\LaundryOrders\Support\Orders;
use App\Modules\LaundryWork\Models\LaundryMove;
use App\Modules\LaundryWork\Requests\PiecesRequest;
use App\Modules\LaundryWork\Support\Work;
use App\Modules\LaundryWork\Support\WorkException;
use App\Modules\LaundryWork\Support\WorkSteps;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M43.03 One order in the work: a press for all of it, for the ticked pieces, or by the tag, and the last press taken back. Added by hand (batch 27). */
class LaundryStepController extends Controller
{
    use Refuses;

    public function show(LaundryOrder $order): View
    {
        $order->load(['operation', 'lines.garment', 'lines.work', 'pieces.garment', 'pieces.line.garment', 'pieces.line.work']);
        $history = Work::history($order);

        return view('laundry_work::work.show', [
            'order' => $order, 'steps' => WorkSteps::of(CurrentBusiness::get()), 'history' => $history, 'last' => $history->firstWhere('undone_at', null), 'may' => Access::allows('service.laundry.work.manage') && $order->state !== LaundryOrder::CANCELLED,
            'money' => Access::allows('service.laundry.bill.view') ? Bills::figures($order) : null,
        ]);
    }

    /** The whole order one step on, or ready. */
    public function step(Request $request, LaundryOrder $order): RedirectResponse
    {
        $step = is_string($request->input('step')) ? $request->input('step') : '';
        $back = $request->input('to') === 'show' ? route('panel.laundry_work.show', $order) : route('panel.laundry_work.index').'#o-'.$order->getKey();

        return $this->doing(function () use ($request, $order, $step, $back) {
            $move = Work::press($order, $step, (string) $request->user()->getKey());
            $words = $move === null ? __('laundry_work.done.there', ['order' => LaundryWorkController::called($order)])
                : __($step === WorkSteps::READY ? 'laundry_work.done.ready' : 'laundry_work.done.step', ['order' => LaundryWorkController::called($order), 'step' => $step === WorkSteps::READY ? '' : __('laundry_work.went.'.$step)]);

            return redirect()->to($back)->with('success', $words);
        }, $back);
    }

    /** The ticked pieces: a step, ready, or one that cannot be found, is spoilt, is here again. */
    public function pieces(PiecesRequest $request, LaundryOrder $order): RedirectResponse
    {
        $what = (string) $request->validated('what');
        $by = (string) $request->user()->getKey();
        $back = route('panel.laundry_work.show', $order);

        return $this->doing(function () use ($request, $order, $what, $by, $back) {
            $pieces = $order->pieces()->whereIn('id', (array) $request->validated('pieces'))->get();

            if ($pieces->isEmpty()) {
                throw new WorkException('none', [], 'pieces');
            }

            if (in_array($what, [LaundryMove::MISSING, LaundryMove::DAMAGED, LaundryMove::FOUND], true)) {
                $pieces->each(fn (LaundryPiece $p) => $what === LaundryMove::FOUND ? Work::found($p, $by) : Work::mark($p, $what, $request->validated('note'), $by));
            } else {
                Work::move($pieces, $what, $by);
            }

            return redirect()->to($back)->with('success', __('laundry_work.done.pieces', ['count' => Display::number($pieces->count()), 'what' => __((in_array($what, WorkSteps::ALL, true) ? 'laundry_work.went.' : 'laundry_work.kinds.').$what)]));
        }, $back);
    }

    public function undo(Request $request, LaundryOrder $order): RedirectResponse
    {
        $back = route('panel.laundry_work.show', $order);

        return $this->doing(function () use ($request, $order, $back) {
            $move = Work::undo($order, (string) $request->user()->getKey(), is_string($request->input('move')) ? $request->input('move') : null);

            return redirect()->to($back)->with('success', __('laundry_work.done.undone', ['what' => $move->label()]));
        }, $back);
    }

    /** One tag after the other; the step that was chosen stays. */
    public function scan(Request $request): View
    {
        $business = CurrentBusiness::get();
        $steps = WorkSteps::of($business);
        $step = in_array($request->query('step'), [...$steps, WorkSteps::READY], true) ? (string) $request->query('step') : $steps[0];
        $mine = LaundryMove::query()->where('made_by', $request->user()->getKey())->whereNull('undone_at')->where('made_at', '>=', now()->subHours(12))->with(['tags.garment', 'order'])->orderByDesc('made_at')->orderByDesc('no')->limit(12)->get();

        return view('laundry_work::work.scan', ['steps' => $steps, 'step' => $step, 'mine' => $mine]);
    }

    public function scanned(Request $request): RedirectResponse
    {
        $step = is_string($request->input('step')) ? $request->input('step') : '';
        $tag = is_string($request->input('tag')) ? mb_substr(trim($request->input('tag')), 0, 40) : '';
        $back = route('panel.laundry_work.scan', ['step' => $step]);

        return $this->doing(function () use ($request, $step, $tag, $back) {
            $piece = Orders::byTag(CurrentBusiness::get(), $tag) ?? throw new WorkException('no_tag', ['tag' => $tag], 'tag');

            try {
                $moved = Work::move([$piece], $step, (string) $request->user()->getKey());
            } catch (WorkException $e) {
                throw new WorkException($e->reason, $e->values, 'tag');
            }

            $words = ['tag' => $piece->tagText(), 'name' => $piece->garment?->label() ?? $piece->line->label()];

            return redirect()->to($back)->with('success', $moved === [] ? __('laundry_work.done.scan_there', $words) : __('laundry_work.done.scanned', $words + ['what' => $moved[0]->label()]));
        }, $back);
    }
}
