<?php

namespace App\Modules\MillRuns\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LivestockBooks\Requests\UndoTradeRequest;
use App\Modules\MillRuns\Models\MillGood;
use App\Modules\MillRuns\Models\MillRun;
use App\Modules\MillRuns\Requests\MillPlanRequest;
use App\Modules\MillRuns\Requests\MillRunRequest;
use App\Modules\MillRuns\Support\Kilos;
use App\Modules\MillRuns\Support\MillFigures;
use App\Modules\MillRuns\Support\MillGoods;
use App\Modules\MillRuns\Support\MillPapers;
use App\Modules\MillRuns\Support\MillSettings;
use App\Modules\MillRuns\Support\RunView;
use App\Modules\MillRuns\Support\Runs;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M61.01 Drying and milling: the list, a form for each, one run with what it gave, a note of what is planned, taking back, and the report from paddy to rice. Added by hand (batch 37). */
class MillRunController extends Controller
{
    use RefusesMill;

    public function index(Request $request): View
    {
        $b = CurrentBusiness::get();
        $period = $this->period($request);
        $kind = in_array($request->query('kind'), MillRun::KINDS, true) ? (string) $request->query('kind') : null;
        $runs = Runs::query($b)->whereIn('state', [MillRun::DONE, MillRun::UNDONE])->whereBetween('day', [$period->from->toDateString(), $period->to->toDateString()])->when($kind, fn ($q) => $q->where('kind', $kind))
            ->with(['item', 'operation'])->orderByDesc('day')->orderByDesc('created_at')->paginate((int) config('hisabdali.lists.per_page'))->withQueryString();

        return view('mill_runs::mill_runs.index', [
            'runs' => $runs, 'outs' => MillFigures::outs($runs->getCollection()->map(fn (MillRun $r) => (string) $r->getKey())->all()), 'period' => $period, 'kind' => $kind, 'maund' => Kilos::maund($b), 'planned' => Runs::query($b)->where('state', MillRun::PLANNED)->with('item')->orderBy('day')->orderBy('created_at')->limit(50)->get(),
            'goods' => MillGoods::options($b, MillGood::PADDY), 'mayWrite' => Access::allows('agri.rice_mill.mill.record'), 'formKey' => (string) Str::uuid(), 'today' => MillSettings::today(),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $b = CurrentBusiness::get();
        $plan = is_string($id = $request->query('run')) ? Runs::find($b, $id) : null;
        abort_if($plan !== null && ! $plan->isPlanned(), 404);
        $kind = $plan?->kind ?? ($request->query('kind') === MillRun::DRY ? MillRun::DRY : MillRun::MILL);
        $paddy = MillGoods::options($b, MillGood::PADDY);
        $outs = $kind === MillRun::DRY ? $paddy : MillGoods::options($b, ['rice']);

        if ($paddy === [] || $outs === []) {
            return redirect()->route('panel.mill_goods.index')->with('error', __('mill_runs.no_goods.'.$kind));
        }

        $stores = Stores::options($b);

        return view('mill_runs::mill_runs.create', ['kind' => $kind, 'plan' => $plan, 'paddy' => $paddy, 'outs' => $outs, 'beside' => $kind === MillRun::DRY ? collect() : MillGoods::all($b, MillGood::BESIDE)->take((int) MillSettings::get('beside_max')), 'prices' => $kind === MillRun::DRY ? [] : Runs::lastPrices($b),
            // Wet paddy is what is dried, dry paddy what comes back and what is milled, when he keeps them apart.
            'first' => $this->first($b, $kind), 'stock' => $this->stock($b), 'maund' => Kilos::maund($b), 'formKey' => (string) Str::uuid(), 'today' => MillSettings::today(), 'stores' => count($stores) > 1 ? $stores : [], 'store' => (string) Stores::ensureDefault($b)->id]);
    }

    public function store(MillRunRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $b = CurrentBusiness::get();
            $item = MillGoods::need($b, $request->validated('item_id'), MillGood::PADDY, 'item_id')->item;
            $run = Runs::write($b, $request->details(Kilos::maund($b, $item, (string) $request->validated('day'))), (string) $request->user()->getKey());

            return redirect()->route('panel.mill_runs.show', $run)->with('success', __('mill_runs.done.'.$run->kind));
        });
    }

    public function plan(MillPlanRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $b = CurrentBusiness::get();
            Runs::plan($b, $request->details(Kilos::maund($b)), (string) $request->user()->getKey());

            return redirect()->route('panel.mill_runs.index')->with('success', __('mill_runs.done.planned'));
        });
    }

    public function drop(Request $request, string $run): RedirectResponse
    {
        return $this->doing(function () use ($request, $run) {
            Runs::drop(Runs::find(CurrentBusiness::get(), $run), (string) $request->user()->getKey());

            return redirect()->route('panel.mill_runs.index')->with('success', __('mill_runs.done.dropped'));
        });
    }

    public function show(string $run): View|RedirectResponse
    {
        $b = CurrentBusiness::get();
        $row = Runs::find($b, $run);

        if ($row->isPlanned()) {
            return redirect()->route('panel.mill_runs.index');
        }
        abort_if($row->state === MillRun::DROPPED, 404);

        return view('mill_runs::mill_runs.show', ['run' => $row, 'f' => (Access::allows('agri.rice_mill.cost.view') ? [] : ['costs' => null]) + RunView::of($b, $row), 'maund' => Kilos::maund($b, $row->item, $row->day->toDateString()), 'money' => $this->money(), 'mayUndo' => $row->isDone() && Access::allows('agri.rice_mill.mill.manage')]);
    }

    public function undo(UndoTradeRequest $request, string $run): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $run) {
            $row = Runs::find(CurrentBusiness::get(), $run);
            Runs::undo($row, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.mill_runs.show', $row)->with('success', __('mill_runs.done.undone'));
        });
    }

    /** "ধান থেকে চাল". */
    public function report(Request $request): View
    {
        $b = CurrentBusiness::get();
        $period = $this->period($request);

        return view('mill_runs::mill_runs.report', ['r' => MillFigures::report($b, $period->from->toDateString(), $period->to->toDateString()), 'period' => $period, 'maund' => Kilos::maund($b), 'money' => $this->money()]);
    }

    public function paper(Request $request, string $what): Response
    {
        return $this->file($request, $what, false);
    }

    public function export(Request $request, string $what): Response
    {
        return $this->file($request, $what, true);
    }

    // ------------------------------------------------------------------ steps

    private function file(Request $request, string $what, bool $excel): Response
    {
        $b = CurrentBusiness::get();
        $period = $this->period($request);
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];

        if ($what === 'report') {
            return MillPapers::report($b, $request->user(), $period, MillFigures::report($b, $from, $to), $this->money(), $excel);
        }

        $runs = Runs::query($b)->where('state', MillRun::DONE)->whereBetween('day', [$from, $to])->with(['item', 'operation'])->orderByDesc('day')->orderByDesc('created_at')->limit(5000)->get();

        return MillPapers::runs($b, $request->user(), $period, $runs, MillFigures::outs($runs->map(fn (MillRun $r) => (string) $r->getKey())->all()), $this->money(), $excel);
    }

    /** What stands chosen in the form. @return array{in: ?string, out: ?string} */
    private function first(\App\Models\Business $b, string $kind): array
    {
        $by = MillGoods::all($b)->groupBy('kind')->map(fn ($g) => (string) $g->first()->item_id);

        return $kind === MillRun::DRY ? ['in' => $by['wet_paddy'] ?? $by['paddy'] ?? null, 'out' => $by['paddy'] ?? $by['wet_paddy'] ?? null] : ['in' => $by['paddy'] ?? $by['wet_paddy'] ?? null, 'out' => $by['rice'] ?? null];
    }

    /** How much of each paddy is in the store, thousandths of a kilo. @return array<string, int> name => kilos */
    private function stock(\App\Models\Business $b): array
    {
        return MillGoods::all($b, MillGood::PADDY)->mapWithKeys(fn (MillGood $g) => [$g->label() => Num::parse((string) $g->item->stockQty(), Num::QTY)])->all();
    }
}
