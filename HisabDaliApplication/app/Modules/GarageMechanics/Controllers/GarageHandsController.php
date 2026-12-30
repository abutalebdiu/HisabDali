<?php

namespace App\Modules\GarageMechanics\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageMechanics\Requests\GarageHandsRequest;
use App\Modules\GarageMechanics\Support\Hands;
use Illuminate\Http\RedirectResponse;

/** M84.04 Who does the job, and who did one line of labour with his share: the forms of partials.hands on the page of a job card and of a bill. Added by hand (batch 47). */
class GarageHandsController extends Controller
{
    use MechanicPages;

    public function put(GarageHandsRequest $request, string $line): RedirectResponse
    {
        $row = GarageJobLine::query()->findOrFail($line);

        return $this->doing(function () use ($request, $row) {
            Hands::put($row, $request->shares(), (string) $request->user()->getKey());

            return back()->with('success', __('garage_commission.done.hands'));
        });
    }

    public function lead(GarageHandsRequest $request, string $job): RedirectResponse
    {
        $row = GarageJob::query()->findOrFail($job);

        return $this->doing(function () use ($request, $row) {
            Hands::lead(self::business(), (string) $row->getKey(), $request->validated('mechanic_id'), (string) $request->user()->getKey());

            return back()->with('success', __('garage_commission.done.hands'));
        });
    }
}
