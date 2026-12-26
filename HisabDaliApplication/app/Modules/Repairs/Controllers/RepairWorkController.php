<?php

namespace App\Modules\Repairs\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\Repairs\Models\RepairPart;
use App\Modules\Repairs\Models\RepairTicket;
use App\Modules\Repairs\Requests\RepairWorkRequest;
use App\Modules\Repairs\Support\Board;
use App\Modules\Repairs\Support\Parts;
use App\Modules\Repairs\Support\RepairException;
use App\Modules\Repairs\Support\Steps;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M63.03 The work for who repairs (/panel/repair_work): what comes first, one press on, one press back, what was found, parts used, "could not be done". No customer, no price, no dues; the price of a part only for who may see prices. Written by hand: a process, not a list with a form. Added by hand (batch 38). */
class RepairWorkController extends Controller
{
    use Refuses;

    /** ?step=… */
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $step = in_array($request->query('step'), RepairTicket::WORK, true) ? (string) $request->query('step') : null;
        $groups = Board::groups($business, $step);
        $waits = collect($groups)->pluck('tickets')->flatten()->mapWithKeys(fn (RepairTicket $t) => [(string) $t->getKey() => Steps::waitsYes($t, $business)])->all();

        return view('repairs::work', ['groups' => $groups, 'steps' => Board::steps($business), 'step' => $step, 'waits' => $waits, 'held' => Parts::heldList($business)]);
    }

    public function show(RepairTicket $repairTicket): View
    {
        $business = CurrentBusiness::get();
        $price = Access::allows('commerce.phone_shop.repair.view');

        return view('repairs::work_show', ['ticket' => $repairTicket->load(['faultKind', 'parts.item.baseUnit', 'moves.maker:id,name', 'earlier']), 'waits' => $waits = Steps::waitsYes($repairTicket, $business), 'price' => $price, 'names' => Steps::names($business), 'options' => $repairTicket->isOpen() && ! $repairTicket->failed() && ! $waits ? Parts::options($business, $price) : []]);
    }

    public function step(RepairWorkRequest $request, RepairTicket $repairTicket): RedirectResponse
    {
        return $this->doing(function () use ($request, $repairTicket) {
            $userId = (string) $request->user()->getKey();
            $request->boolean('wait') ? Steps::waitForParts($repairTicket, $userId) : Steps::step($repairTicket, (string) $request->validated('step'), $userId);

            return back()->with('success', __('repairs.done.'.($repairTicket->state === RepairTicket::READY ? 'ready' : 'step'), ['n' => $repairTicket->number(), 'step' => __('repairs.steps.'.$repairTicket->step)]));
        });
    }

    public function back(RepairTicket $repairTicket): RedirectResponse
    {
        return $this->doing(function () use ($repairTicket) {
            Steps::back($repairTicket);

            return back()->with('success', __('repairs.done.step', ['n' => $repairTicket->number(), 'step' => __('repairs.steps.'.$repairTicket->step)]));
        });
    }

    public function fail(RepairWorkRequest $request, RepairTicket $repairTicket): RedirectResponse
    {
        return $this->doing(function () use ($request, $repairTicket) {
            Steps::fail($repairTicket, $request->validated('why'), (string) $request->user()->getKey());

            return back()->with('success', __('repairs.done.failed', ['n' => $repairTicket->number()]));
        });
    }

    /** Who does it and what was found. */
    public function note(RepairWorkRequest $request, RepairTicket $repairTicket): RedirectResponse
    {
        return $this->doing(function () use ($request, $repairTicket) {
            Steps::worker($repairTicket, $request->validated('worker'));
            Steps::found($repairTicket, $request->validated('found'));

            return back()->with('success', __('repairs.done.noted'));
        });
    }

    public function part(RepairWorkRequest $request, RepairTicket $repairTicket): RedirectResponse
    {
        return $this->doing(function () use ($request, $repairTicket) {
            $v = $request->validated();
            $rate = filled($v['rate'] ?? null) ? $v['rate'] : null;

            if ($rate !== null && ! Access::allows('commerce.phone_shop.repair.view')) {
                throw new RepairException('price_right', [], 'rate');
            }

            $part = Parts::add($repairTicket, ['item_id' => $v['item_id'] ?? null, 'name' => $v['name'] ?? null, 'qty' => $v['qty'] ?? '1'] + ($rate === null ? [] : ['rate_paisa' => Money::toPaisa((string) $rate)]), (string) $request->user()->getKey());

            return back()->with('success', __('repairs.done.part', ['name' => $part->name]));
        });
    }

    public function dropPart(RepairPart $repairPart): RedirectResponse
    {
        return $this->doing(function () use ($repairPart) {
            Parts::drop($repairPart);

            return back()->with('success', __('repairs.done.part_gone', ['name' => $repairPart->name]));
        });
    }
}
