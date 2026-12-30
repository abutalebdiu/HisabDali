<?php

namespace App\Modules\GarageJobs\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageJobs\Models\GarageJobProblem;
use App\Modules\GarageJobs\Requests\GarageJobStepRequest;
use App\Modules\GarageJobs\Support\Board;
use App\Modules\GarageJobs\Support\Consents;
use App\Modules\GarageJobs\Support\Lines;
use App\Modules\GarageJobs\Support\Problems;
use App\Modules\GarageJobs\Support\Steps;
use App\Modules\GarageMechanics\Support\Hands;
use App\Modules\GarageVehicles\Controllers\Refuses;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M84.02 The page of the mechanic (/panel/garage_work): what is not done yet, his own first; "done" by line, "parts needed", what he found, one step on or back. No price, no name and no mobile of the customer. Written by hand: a process, not a list with a form. Added by hand (batch 47). */
class GarageWorkPageController extends Controller
{
    use Refuses;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();

        return view('garage_jobs::work', Board::work($business, (string) $request->user()->getKey()));
    }

    public function show(GarageJob $garageJob): View
    {
        $lines = Lines::of($garageJob);

        return view('garage_jobs::work_show', ['job' => $garageJob->load(['vehicle', 'problems']), 'lines' => $lines, 'hands' => Hands::of($lines->map(fn (GarageJobLine $l) => (string) $l->getKey())->all()), 'asks' => in_array($garageJob->step, [GarageJob::LOOKING, GarageJob::WAITING_YES], true) && Consents::missing($garageJob, null, CurrentBusiness::get())]);
    }

    public function step(GarageJobStepRequest $request, GarageJob $garageJob): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageJob) {
            Steps::step($garageJob, (string) $request->validated('step'), (string) $request->user()->getKey());

            return $this->said($garageJob);
        });
    }

    public function back(GarageJob $garageJob): RedirectResponse
    {
        return $this->doing(function () use ($garageJob) {
            Steps::back($garageJob);

            return $this->said($garageJob);
        });
    }

    public function wait(GarageJobStepRequest $request, GarageJob $garageJob): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageJob) {
            Steps::waitForParts($garageJob, $request->validated('wait_words'), (string) $request->user()->getKey());

            return $this->said($garageJob);
        });
    }

    /** on=1 done, on=0 not yet after all */
    public function line(Request $request, GarageJobLine $garageJobLine): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageJobLine) {
            $done = $request->boolean('on');
            Lines::done($garageJobLine, $done, (string) $request->user()->getKey());

            return back()->with('success', __('garage_jobs.done.'.($done ? 'line_done' : 'line_undone'), ['name' => $garageJobLine->name]));
        });
    }

    /** What was found, and whether it was done. */
    public function problem(GarageJobStepRequest $request, GarageJobProblem $garageJobProblem): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageJobProblem) {
            Problems::write($garageJobProblem, $request->safe()->only(['found', 'state', 'reason']));

            return back()->with('success', __('garage_jobs.done.problem'));
        });
    }

    private function said(GarageJob $job): RedirectResponse
    {
        return back()->with('success', __('garage_jobs.done.step', ['n' => $job->number(), 'step' => __('garage_jobs.steps.'.$job->step)]));
    }
}
