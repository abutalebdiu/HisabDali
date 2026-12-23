<?php

namespace App\Modules\ConProjects\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ConProfit\Support\Profit;
use App\Modules\ConProjects\Models\ConProgress;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Requests\ProgressRequest;
use App\Modules\ConProjects\Support\Progress;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M45.01 "কাজের অগ্রগতি": the percent of the work beside the days, the bills and the cost. Added by hand (batch 28). */
class ConProgressController extends Controller
{
    use SaysNo;

    public function index(): View
    {
        $business = CurrentBusiness::get();
        $projects = Projects::seen($business)->inState(...ConProject::OPEN)->with(['party', 'operation'])->orderByRaw("case state when 'active' then 0 when 'paused' then 1 when 'planned' then 2 else 3 end")->orderByRaw('ends_on asc nulls last')->orderBy('name')->paginate((int) ProjectSettings::get('per_page'));
        $ids = collect($projects->items())->map(fn (ConProject $p) => (string) $p->getKey())->all();
        [$contract, $cost] = [ConProjectController::seesContract(), Access::allows('service.contractor.cost.view')];

        return view('con_projects::progress', ['projects' => $projects, 'latest' => Progress::latest($ids), 'sums' => $contract || $cost ? Profit::of($business, $ids) : [], 'seesContract' => $contract, 'seesCost' => $cost,
            'warn' => ProjectSettings::of($business)['progress_warn'], 'today' => ProjectSettings::today()]);
    }

    /** One project: every entry, and the form. */
    public function show(ConProject $conProject): View
    {
        abort_unless(Projects::mayUse($conProject), 404);
        $conProject->load(['party', 'operation']);

        return view('con_projects::progress_one', ['project' => $conProject, 'entries' => $conProject->progress()->with('writer')->paginate(30), 'mayWrite' => Progress::mayWrite($conProject) && $conProject->isOpen(), 'today' => ProjectSettings::today(), 'formKey' => old('form_key', (string) Str::uuid()),
            'bag' => self::bag($conProject)]);
    }

    public function store(ProgressRequest $request, ConProject $conProject): RedirectResponse
    {
        abort_unless(Projects::mayUse($conProject), 404);
        abort_unless(Progress::mayWrite($conProject), 403);

        return $this->trying(function () use ($request, $conProject) {
            $entry = Progress::record($conProject, $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.con_progress.show', $conProject)->with('success', __('con_projects.done.progress', ['name' => $conProject->name, 'percent' => Display::number($entry->percent)]));
        }, self::bag($conProject));
    }

    public function destroy(Request $request, ConProject $conProject, ConProgress $conEntry): RedirectResponse
    {
        abort_unless(Projects::mayUse($conProject) && (string) $conEntry->project_id === (string) $conProject->getKey(), 404);
        // The one who looks after the site takes back his or her own entry of the same day; whoever keeps the projects any.
        $own = (string) $conEntry->created_by === (string) $request->user()->getKey() && $conEntry->created_at->timezone('Asia/Dhaka')->toDateString() === ProjectSettings::today();
        abort_unless(Access::allows('service.contractor.project.manage') || ($own && Progress::mayWrite($conProject)), 403);

        return $this->trying(function () use ($conProject, $conEntry) {
            Progress::remove($conEntry);

            return redirect()->route('panel.con_progress.show', $conProject)->with('success', __('con_projects.done.progress_removed'));
        });
    }

    private static function bag(ConProject $project): string
    {
        return 'p'.str_replace('-', '', (string) $project->getKey());
    }
}
