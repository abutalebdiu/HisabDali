<?php

namespace App\Modules\FreeProjects\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FreeProjects\Models\FreeMilestone;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Requests\FreeMilestoneRequest;
use App\Modules\FreeProjects\Support\Milestones;
use App\Modules\FreeProjects\Support\Projects;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M47.01 The milestones on the page of a project. Added by hand (batch 29). */
class FreeMilestoneController extends Controller
{
    use SaysNo;

    public function store(FreeMilestoneRequest $request, FreeProject $freeProject): RedirectResponse
    {
        abort_unless(Projects::mayUse($freeProject), 404);

        return $this->trying(function () use ($request, $freeProject) {
            $row = Milestones::add($freeProject, $request->details(), (string) $request->user()->getKey());

            return $this->to($freeProject, 'milestone', $row->name);
        });
    }

    public function update(FreeMilestoneRequest $request, FreeProject $freeProject, FreeMilestone $freeMilestone): RedirectResponse
    {
        self::mine($freeProject, $freeMilestone);

        return $this->trying(function () use ($request, $freeProject, $freeMilestone) {
            $row = Milestones::change($freeMilestone, $request->details());

            return $this->to($freeProject, 'milestone', $row->name);
        });
    }

    public function done(Request $request, FreeProject $freeProject, FreeMilestone $freeMilestone): RedirectResponse
    {
        self::mine($freeProject, $freeMilestone);
        $done = $request->boolean('done');

        return $this->trying(function () use ($request, $freeProject, $freeMilestone, $done) {
            $row = Milestones::done($freeMilestone, $done, null, (string) $request->user()->getKey());

            return $this->to($freeProject, $done ? 'milestone_done' : 'milestone_undone', $row->name);
        });
    }

    public function destroy(FreeProject $freeProject, FreeMilestone $freeMilestone): RedirectResponse
    {
        self::mine($freeProject, $freeMilestone);

        return $this->trying(function () use ($freeProject, $freeMilestone) {
            Milestones::remove($freeMilestone);

            return $this->to($freeProject, 'milestone_removed', $freeMilestone->name);
        });
    }

    private static function mine(FreeProject $project, FreeMilestone $milestone): void
    {
        abort_unless(Projects::mayUse($project) && (string) $milestone->project_id === (string) $project->getKey(), 404);
    }

    private function to(FreeProject $project, string $message, string $name): RedirectResponse
    {
        return redirect()->to(route('panel.free_projects.show', $project).'#milestones')->with('success', __('free_projects.done.'.$message, ['name' => $name]));
    }
}
