<?php

namespace App\Modules\GarageJobs\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageJobs\Requests\GarageJobStepRequest;
use App\Modules\GarageJobs\Support\Lines;
use App\Modules\GarageJobs\Support\Problems;
use App\Modules\GarageVehicles\Controllers\Refuses;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M84.02 Work, parts and problems of a job card from its page, one press each. Added by hand (batch 47). */
class GarageLineController extends Controller
{
    use Refuses;

    public function store(GarageJobStepRequest $request, GarageJob $garageJob): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageJob) {
            $line = Lines::add($garageJob, ['price_paisa' => $request->paisa('price')] + $request->validated(), (string) $request->user()->getKey());

            return $this->to($garageJob, __('garage_jobs.done.line', ['name' => $line->name]));
        });
    }

    public function update(GarageJobStepRequest $request, GarageJobLine $garageJobLine): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageJobLine) {
            Lines::change($garageJobLine, ['price_paisa' => $request->paisa('price')] + array_filter($request->safe()->only(['name', 'qty']), filled(...)) + $request->safe()->only(['unit', 'problem_id']));

            return $this->to($garageJobLine->job, __('garage_jobs.done.line_changed', ['name' => $garageJobLine->name]));
        });
    }

    /** back=1 takes a dropped one in again. */
    public function drop(Request $request, GarageJobLine $garageJobLine): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageJobLine) {
            $back = $request->boolean('back');
            Lines::drop($garageJobLine, $back);

            return $this->to($garageJobLine->job, __('garage_jobs.done.'.($back ? 'line_back' : 'line_dropped'), ['name' => $garageJobLine->name]));
        });
    }

    public function problem(GarageJobStepRequest $request, GarageJob $garageJob): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageJob) {
            Problems::add($garageJob, $request->validated('words'));

            return $this->to($garageJob, __('garage_jobs.done.problem'));
        });
    }

    private function to(GarageJob $job, string $said): RedirectResponse
    {
        return redirect()->route('panel.garage_jobs.show', $job)->with('success', $said);
    }
}
