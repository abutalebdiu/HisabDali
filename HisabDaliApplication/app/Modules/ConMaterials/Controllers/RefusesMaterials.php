<?php

namespace App\Modules\ConMaterials\Controllers;

use App\Modules\ConMaterials\Support\MaterialException;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\ProjectException;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\Sales\Support\SalesForms;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M45.04 A refusal goes back to the form with its words; a site the member may not see is not there. Added by hand (batch 28). */
trait RefusesMaterials
{
    /** @param Closure(): RedirectResponse $do */
    protected function trying(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (MaterialException|ProjectException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }
    }

    protected function mine(ConProject $project): ConProject
    {
        abort_unless(Projects::mayUse($project), 404);

        return $project->loadMissing(['party', 'operation', 'store']);
    }
}
