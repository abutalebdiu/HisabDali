<?php

namespace App\Modules\Hatchery\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hatchery\Models\HatchMove;
use App\Modules\Hatchery\Requests\HatchMoveRequest;
use App\Modules\Hatchery\Requests\HatchNurseRequest;
use App\Modules\Hatchery\Support\HatchPlaces;
use App\Modules\Hatchery\Support\HatchSettings;
use App\Modules\Hatchery\Support\Lots;
use App\Modules\LivestockBooks\Requests\UndoTradeRequest;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M85.05 One lot of spawn or fry: what is left, into a nursery, counted, died, given away. Added by hand (batch 47). */
class HatchLotController extends Controller
{
    use HatchPages;

    public function show(string $lot): View
    {
        $row = Lots::find($this->business(), $lot);
        $row->load(['moves' => fn ($q) => $q->with(['toLot', 'saleLine.sale.party', 'batch.unit.asset', 'batch.operation'])]);

        return view('hatchery::lots.show', [
            'lot' => $row, 'left' => Lots::left($row), 'sums' => Lots::sums([(string) $row->getKey()])[(string) $row->getKey()] ?? [], 'ponds' => $row->isSpawn() ? HatchPlaces::options($this->business()) : [], 'today' => HatchSettings::today(), 'formKey' => (string) Str::uuid(),
            'mayRecord' => Access::allows('agri.fishery.hatchery.record') && ! $row->isUndone(), 'maySell' => Access::allows('agri.fishery.hatchery.sell') && ! $row->isUndone(), 'mayUndo' => Access::allows('agri.fishery.hatchery.manage') && ! $row->isUndone(),
        ]);
    }

    public function nurse(HatchNurseRequest $request, string $lot): RedirectResponse
    {
        return $this->doing(function () use ($request, $lot) {
            $fry = Lots::nurse(Lots::find($this->business(), $lot), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.hatchery.lots.show', $fry)->with('success', __('hatchery.done.nursed'));
        }, 'nurse');
    }

    public function counted(HatchNurseRequest $request, string $lot): RedirectResponse
    {
        return $this->doing(function () use ($request, $lot) {
            Lots::counted($row = Lots::find($this->business(), $lot), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.hatchery.lots.show', $row)->with('success', __('hatchery.done.counted'));
        }, 'nurse');
    }

    public function move(HatchMoveRequest $request, string $lot): RedirectResponse
    {
        return $this->doing(function () use ($request, $lot) {
            $move = Lots::write($row = Lots::find($this->business(), $lot), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.hatchery.lots.show', $row)->with('success', __('hatchery.done.'.($move === null ? 'same' : 'move')));
        }, 'move');
    }

    public function undo(UndoTradeRequest $request, string $lot): RedirectResponse
    {
        return $this->doing(function () use ($request, $lot) {
            Lots::undoLot($row = Lots::find($this->business(), $lot), (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.hatchery.rounds.show', $row->hatch_run_id)->with('success', __('hatchery.done.undone'));
        });
    }

    public function undoMove(UndoTradeRequest $request, string $move): RedirectResponse
    {
        return $this->doing(function () use ($request, $move) {
            $row = HatchMove::query()->with(['lot', 'toLot'])->findOrFail($move);
            Lots::undoMove($row, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.hatchery.lots.show', $row->hatch_lot_id)->with('success', __('hatchery.done.undone'));
        });
    }
}
