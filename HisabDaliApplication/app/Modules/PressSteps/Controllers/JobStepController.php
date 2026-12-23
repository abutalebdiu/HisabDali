<?php

namespace App\Modules\PressSteps\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressSteps\Requests\JobStepsRequest;
use App\Modules\PressSteps\Support\JobSteps;
use App\Modules\PressSteps\Support\Steps;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M46.03 One job through its steps: begin, done, one step back, and its own list of steps. Added by hand (batch 29). */
class JobStepController extends Controller
{
    public function begin(Request $request, PressJob $pressJob): RedirectResponse
    {
        return $this->trying($request, $pressJob, fn () => JobSteps::begin($pressJob, $this->answers($request)));
    }

    public function done(Request $request, PressJob $pressJob): RedirectResponse
    {
        return $this->trying($request, $pressJob, fn () => JobSteps::done($pressJob, $this->step($request), (string) $request->user()->getKey(), $this->answers($request)));
    }

    public function back(Request $request, PressJob $pressJob): RedirectResponse
    {
        return $this->trying($request, $pressJob, fn () => JobSteps::back($pressJob, $this->step($request) ?: null));
    }

    /** Leave one out, add one, another order: for this job only. */
    public function edit(PressJob $pressJob): View|RedirectResponse
    {
        if (! in_array($pressJob->state, PressJob::TO_DO, true)) {
            return redirect()->route('panel.press_jobs.show', $pressJob)->with('error', (new PressException('state', ['state' => $pressJob->stateLabel()]))->userMessage());
        }

        $rows = JobSteps::of($pressJob);
        $start = $rows->isNotEmpty() ? $rows : Steps::forKind(CurrentBusiness::get(), $pressJob->kind);

        return view('press_steps::steps.job', ['job' => $pressJob, 'fixed' => $rows->filter->isFixed()->values(), 'open' => $start->reject(fn ($s) => $rows->isNotEmpty() && $s->isFixed())->values(), 'copied' => $rows->isNotEmpty()]);
    }

    public function update(JobStepsRequest $request, PressJob $pressJob): RedirectResponse
    {
        try {
            JobSteps::arrange($pressJob, $request->rows());
        } catch (PressException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->to(route('panel.press_jobs.show', $pressJob).'#steps')->with('success', __('press_steps.done.arranged'));
    }

    private function step(Request $request): string
    {
        return is_string($request->input('step')) ? (string) $request->input('step') : '';
    }

    /** @return array{no_proof: ?string, no_advance: bool} */
    private function answers(Request $request): array
    {
        return ['no_proof' => is_string($request->input('no_proof')) ? (string) $request->input('no_proof') : null, 'no_advance' => $request->boolean('no_advance')];
    }

    /** From the board back to the board, with the same step picked; what has to be asked is asked on the page of the job. @param Closure(): PressJob $do */
    private function trying(Request $request, PressJob $job, Closure $do): RedirectResponse
    {
        $page = route('panel.press_jobs.show', $job).'#steps';

        try {
            $row = $do();
        } catch (PressException $e) {
            return redirect()->to($page)->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }

        $step = JobSteps::current(JobSteps::of($row));
        $words = $row->state === PressJob::ACTIVE && $step !== null ? __('press_steps.done.step', ['n' => $row->number(), 'step' => $step->name]) : __('press_jobs.done.moved', ['n' => $row->number(), 'state' => $row->stateLabel()]);
        $board = $request->boolean('board') ? route('panel.press_steps.index', array_filter(['step' => is_string($request->input('at')) ? $request->input('at') : null])) : $page;

        return redirect()->to($board)->with('success', $words);
    }
}
