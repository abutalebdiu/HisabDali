<?php

namespace App\Modules\Hatchery\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hatchery\Models\HatchRun;
use App\Modules\Hatchery\Support\Broods;
use App\Modules\Hatchery\Support\HatchFigures;
use App\Modules\Hatchery\Support\HatchPapers;
use App\Modules\Hatchery\Support\HatchSettings;
use App\Modules\Hatchery\Support\Lots;
use App\Modules\Hatchery\Support\Rounds;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M85.05 The first page of the hatchery, the report by month, print and Excel. Added by hand (batch 47). */
class HatcheryController extends Controller
{
    use HatchPages;

    public function index(): View
    {
        $b = $this->business();
        $running = Rounds::query($b)->where('state', HatchRun::RUNNING)->with(['operation', 'pond.asset'])->orderByDesc('day')->orderByDesc('created_at')->limit(50)->get();

        return view('hatchery::index', [
            'running' => $running, 'made' => HatchFigures::made($running->modelKeys()), 'lots' => Lots::here($b), 'broods' => array_slice(Broods::options($b), 0, 20, true), 'any' => Rounds::query($b)->exists() || Broods::query($b)->exists(), 'has' => HatchSettings::has($b),
            'mayRecord' => Access::allows('agri.fishery.hatchery.record'), 'maySell' => Access::allows('agri.fishery.hatchery.sell'), 'mayManage' => Access::allows('agri.fishery.hatchery.manage'),
        ]);
    }

    /** "আমার হ্যাচারি আছে": the papers of a hatchery then stand in the list of licences. */
    public function have(Request $request): RedirectResponse
    {
        HatchSettings::say($this->business(), $on = $request->boolean('on'));

        return redirect()->route('panel.hatchery.index')->with('success', __('hatchery.done.'.($on ? 'has' : 'has_not')));
    }

    public function report(Request $request): View
    {
        $period = $this->period($request, 'this_year');

        return view('hatchery::report', ['months' => HatchFigures::months($this->business(), $period->from->toDateString(), $period->to->toDateString()), 'period' => $period, 'money' => $this->money()]);
    }

    public function paper(Request $request, string $what): Response
    {
        return $this->file($request, $what, false);
    }

    public function export(Request $request, string $what): Response
    {
        return $this->file($request, $what, true);
    }

    private function file(Request $request, string $what, bool $excel): Response
    {
        abort_if($what === 'sales' && ! Access::allows('agri.fishery.hatchery.sell'), 403);
        $period = $this->period($request, $what === 'sales' ? 'this_month' : 'this_year');

        return match ($what) {
            'sales' => HatchPapers::sales($this->business(), $request->user(), $period, $excel), 'rounds' => HatchPapers::rounds($this->business(), $request->user(), $period, $this->money(), $excel), default => HatchPapers::report($this->business(), $request->user(), $period, $this->money(), $excel)
        };
    }
}
