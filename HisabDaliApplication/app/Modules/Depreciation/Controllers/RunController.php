<?php

namespace App\Modules\Depreciation\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Depreciation\Models\DepreciationRun;
use App\Modules\Depreciation\Requests\ReasonRequest;
use App\Modules\Depreciation\Requests\RunRequest;
use App\Modules\Depreciation\Support\DepreciationSettings;
use App\Modules\Depreciation\Support\Runs;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M33.05 Periods that wait, the table of one before it is posted, what was posted, and a period taken back. Added by hand (batch 25). */
class RunController extends Controller
{
    use Refuses;

    public function index(): View
    {
        return view('depreciation::runs.index', ['waiting' => Runs::waiting(CurrentBusiness::get()), 'period' => DepreciationSettings::of(CurrentBusiness::get())['period'],
            'runs' => DepreciationRun::query()->withCount('lines')->with(['voucher:id,number,status', 'creator:id,name'])->orderByDesc('ends_on')->orderByDesc('created_at')->paginate((int) DepreciationSettings::get('per_page'))]);
    }

    /** The oldest period that waits, asset by asset; nothing is written. */
    public function create(): View|RedirectResponse
    {
        $waiting = Runs::waiting(CurrentBusiness::get());

        if ($waiting['periods'] === []) {
            return redirect()->route('panel.depreciation.runs.index');
        }

        $period = $waiting['periods'][0];
        $rows = array_slice($period['rows'], 0, (int) DepreciationSettings::get('assets_per_run'));

        return view('depreciation::runs.create', ['period' => $period, 'rows' => $rows, 'total' => array_sum(array_column($rows, 'amount')), 'waiting' => $waiting]);
    }

    public function store(RunRequest $request): RedirectResponse|View
    {
        return $this->doing(function () use ($request) {
            $run = Runs::post(CurrentBusiness::get(), (string) $request->validated('ends_on'), (int) $request->validated('seen'), (string) $request->validated('form_key'), (string) $request->user()->getKey());

            return redirect()->route('panel.depreciation.runs.show', $run)->with('success', __('depreciation.done.posted', ['amount' => Money::show($run->total_paisa)]));
        }, 'run', route('panel.depreciation.runs.create'));
    }

    public function show(DepreciationRun $run): View
    {
        return view('depreciation::runs.show', ['run' => $run->load(['lines.asset', 'voucher', 'creator:id,name'])]);
    }

    public function undo(ReasonRequest $request, DepreciationRun $run): RedirectResponse|View
    {
        return $this->ownersOnly() ?? $this->doing(function () use ($request, $run) {
            Runs::undo($run, $request->reason(), (string) $request->user()->getKey());

            return redirect()->route('panel.depreciation.runs.show', $run)->with('success', __('depreciation.done.undone'));
        });
    }
}
