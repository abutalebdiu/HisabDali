<?php

namespace App\Modules\Hatchery\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hatchery\Models\HatchRun;
use App\Modules\Hatchery\Requests\HatchFinishRequest;
use App\Modules\Hatchery\Requests\HatchLotRequest;
use App\Modules\Hatchery\Requests\HatchRunRequest;
use App\Modules\Hatchery\Support\Broods;
use App\Modules\Hatchery\Support\HatchFigures;
use App\Modules\Hatchery\Support\HatchPlaces;
use App\Modules\Hatchery\Support\HatchSettings;
use App\Modules\Hatchery\Support\Lots;
use App\Modules\Hatchery\Support\Rounds;
use App\Modules\LivestockBooks\Requests\UndoTradeRequest;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M85.05 Rounds of breeding: list, a new one, the page of one with what was used and what came out, finishing. Added by hand (batch 47). */
class HatchRunController extends Controller
{
    use HatchPages;

    public function index(Request $request): View
    {
        $period = $this->period($request, 'this_year');
        $runs = Rounds::query($this->business())->whereBetween('day', [$period->from->toDateString(), $period->to->toDateString()])->with(['operation', 'pond.asset'])->orderByDesc('day')->orderByDesc('created_at')->paginate((int) HatchSettings::get('per_page'))->withQueryString();

        return view('hatchery::rounds.index', ['runs' => $runs, 'made' => HatchFigures::made($runs->getCollection()->modelKeys()), 'period' => $period, 'mayRecord' => Access::allows('agri.fishery.hatchery.record')]);
    }

    public function create(Request $request): View
    {
        return view('hatchery::rounds.create', ['run' => new HatchRun, 'brood' => is_string($id = $request->query('brood')) ? $id : null] + $this->lists());
    }

    public function store(HatchRunRequest $request): RedirectResponse
    {
        return $this->doing(fn () => redirect()->route('panel.hatchery.rounds.show', Rounds::open($this->business(), $request->details(), (string) $request->user()->getKey()))->with('success', __('hatchery.done.round')));
    }

    public function show(string $round): View
    {
        $b = $this->business();
        $run = Rounds::find($b, $round);
        $run->load(['costs' => fn ($q) => $q->with(['party', 'item']), 'lots' => fn ($q) => $q->with(['pond.asset', 'fromLot'])]);
        $lots = $run->lots->filter(fn ($l) => ! $l->isUndone())->values();

        return view('hatchery::rounds.show', [
            'run' => $run, 'lots' => $lots, 'sums' => Lots::sums($lots->modelKeys()), 'money' => $this->money() ? HatchFigures::money([(string) $run->getKey() => (string) $run->operation_id])[(string) $run->getKey()] : null, 'sales' => Access::allows('agri.fishery.hatchery.sell') ? HatchFigures::salesOf($run) : collect(),
            'cycles' => HatchFigures::cyclesOf($run), 'ponds' => HatchPlaces::options($b), 'today' => HatchSettings::today(), 'formKey' => (string) Str::uuid(), 'mayRecord' => Access::allows('agri.fishery.hatchery.record'), 'mayUndo' => Access::allows('agri.fishery.hatchery.manage'),
        ]);
    }

    public function edit(string $round): View
    {
        $run = Rounds::find($this->business(), $round);
        abort_if($run->state === HatchRun::CANCELLED, 404);

        return view('hatchery::rounds.edit', ['run' => $run] + $this->lists());
    }

    public function update(HatchRunRequest $request, string $round): RedirectResponse
    {
        return $this->doing(function () use ($request, $round) {
            Rounds::update($run = Rounds::find($this->business(), $round), $request->details());

            return redirect()->route('panel.hatchery.rounds.show', $run)->with('success', __('hatchery.done.updated'));
        });
    }

    public function finish(HatchFinishRequest $request, string $round): RedirectResponse
    {
        return $this->doing(function () use ($request, $round) {
            Rounds::finish($run = Rounds::find($this->business(), $round), (string) $request->validated('finished_on'), $request->validated('finish_note'), (string) $request->user()->getKey());

            return redirect()->route('panel.hatchery.rounds.show', $run)->with('success', __('hatchery.done.finished'));
        });
    }

    public function reopen(string $round): RedirectResponse
    {
        return $this->doing(function () use ($round) {
            Rounds::reopen($run = Rounds::find($this->business(), $round));

            return redirect()->route('panel.hatchery.rounds.show', $run)->with('success', __('hatchery.done.reopened'));
        });
    }

    public function cancel(UndoTradeRequest $request, string $round): RedirectResponse
    {
        return $this->doing(function () use ($request, $round) {
            Rounds::cancel($run = Rounds::find($this->business(), $round), (string) $request->validated('reason'));

            return redirect()->route('panel.hatchery.rounds.show', $run)->with('success', __('hatchery.done.cancelled'));
        });
    }

    /** Spawn or fry that came out. */
    public function lot(HatchLotRequest $request, string $round): RedirectResponse
    {
        return $this->doing(function () use ($request, $round) {
            Lots::make($run = Rounds::find($this->business(), $round), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.hatchery.rounds.show', $run)->with('success', __('hatchery.done.lot'));
        });
    }

    /** @return array<string, mixed> */
    private function lists(): array
    {
        $b = $this->business();

        return ['ponds' => HatchPlaces::options($b), 'broods' => Broods::options($b), 'species' => Rounds::species($b), 'formKey' => (string) Str::uuid(), 'today' => HatchSettings::today()];
    }
}
