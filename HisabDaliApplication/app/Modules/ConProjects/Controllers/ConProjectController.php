<?php

namespace App\Modules\ConProjects\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Operation;
use App\Modules\ConProfit\Support\Profit;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Models\ConProjectChange;
use App\Modules\ConProjects\Requests\ProjectChangeRequest;
use App\Modules\ConProjects\Requests\ProjectRequest;
use App\Modules\ConProjects\Requests\SettingsRequest;
use App\Modules\ConProjects\Support\Progress;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\ConProjects\Support\StillOpen;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M45.01 The projects of a contractor: list, one project, form, steps, extra work, settings. Added by hand (batch 28). */
class ConProjectController extends Controller
{
    use SaysNo;

    /** The lists of the first page. */
    public const LISTS = ['running', 'late', 'planned', 'handed', 'over'];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $today = ProjectSettings::today();
        $show = in_array($request->query('show'), self::LISTS, true) ? (string) $request->query('show') : 'running';
        $search = trim((string) (is_string($request->query('q')) ? $request->query('q') : ''));
        // A search looks through all of them.
        $query = Projects::seen($business)->with(['party', 'operation'])->when($search !== '', fn (Builder $q) => $q->search($search), fn (Builder $q) => self::inList($q, $show, $today));
        $projects = $query->orderByRaw($show === 'over' ? 'con_projects.updated_at desc' : 'con_projects.ends_on asc nulls last')->orderBy('con_projects.name')->paginate((int) ProjectSettings::get('per_page'))->withQueryString();
        $ids = collect($projects->items())->map(fn (ConProject $p) => (string) $p->getKey())->all();

        return view('con_projects::index', [
            'projects' => $projects, 'sums' => self::seesMoney() ? Profit::of($business, $ids) : [], 'progress' => Progress::latest($ids), 'show' => $show, 'search' => $search, 'today' => $today,
            'counts' => self::counts($business, $today), 'any' => ConProject::query()->exists(), 'seesContract' => self::seesContract(), 'seesCost' => Access::allows('service.contractor.cost.view'),
        ]);
    }

    public function create(): View
    {
        $business = CurrentBusiness::get();

        return $this->form((new ConProject)->forceFill(['district' => $business->district, 'upazila' => $business->upazila, 'starts_on' => ProjectSettings::today()]));
    }

    public function store(ProjectRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $project = Projects::create(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());

            return $this->to($project, 'created', ['name' => $project->name]);
        });
    }

    public function show(ConProject $conProject): View
    {
        self::mine($conProject);
        $conProject->load(['party', 'operation', 'manager', 'store', 'extras']);
        $business = CurrentBusiness::get();
        $flow = StatusFlow::for('operation', Operation::PROJECT);
        $id = (string) $conProject->getKey();
        $steps = $flow->allowedFrom($conProject->state);

        return view('con_projects::show', [
            'project' => $conProject, 'sums' => self::seesMoney() ? Profit::of($business, [$id])[$id] : null, 'last' => Progress::latest([$id])[$id] ?? null, 'days' => Progress::daysPercent($conProject),
            'steps' => $steps, 'still' => array_intersect($steps, [ConProject::CLOSED, ConProject::CANCELLED]) === [] || ! Access::allows('service.contractor.project.manage') ? [] : StillOpen::lines($conProject, self::seesContract()),
            'papers' => ModuleSwitch::on($business, 'M34'), 'today' => ProjectSettings::today(), 'extraKey' => (string) Str::uuid(), 'mayWrite' => Progress::mayWrite($conProject),
            'seesContract' => self::seesContract(), 'seesCost' => Access::allows('service.contractor.cost.view'), 'warn' => ProjectSettings::of($business)['progress_warn'],
        ]);
    }

    public function edit(ConProject $conProject): View|RedirectResponse
    {
        self::mine($conProject);

        if ($conProject->isOver()) {
            return redirect()->route('panel.con_projects.show', $conProject)->with('error', __('con_projects.errors.over', ['state' => $conProject->stateLabel()]));
        }

        return $this->form($conProject->load(['party', 'operation']));
    }

    public function update(ProjectRequest $request, ConProject $conProject): RedirectResponse
    {
        self::mine($conProject);

        return $this->trying(function () use ($request, $conProject) {
            $project = Projects::update($conProject, $request->details(), (string) $request->user()->getKey());

            return $this->to($project, 'updated', ['name' => $project->name]);
        });
    }

    public function move(Request $request, ConProject $conProject): RedirectResponse
    {
        self::mine($conProject);
        $day = ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'];
        $data = $request->validate(['to' => ['required', 'string', 'in:'.implode(',', ConProject::STATES)], 'on' => $day, 'defects_until' => $day, 'reason' => ['nullable', 'string', 'max:250'], 'sure' => ['nullable', 'boolean']], attributes: (array) __('con_projects.move.fields'));
        $data['reason'] = BanglaInput::text($data['reason'] ?? null);

        return $this->trying(function () use ($request, $conProject, $data) {
            $project = Projects::move($conProject, $data['to'], $data, (string) $request->user()->getKey());

            return $this->to($project, 'moved', ['name' => $project->name, 'state' => $project->stateLabel()]);
        });
    }

    public function addChange(ProjectChangeRequest $request, ConProject $conProject): RedirectResponse
    {
        self::mine($conProject);

        return $this->trying(function () use ($request, $conProject) {
            Projects::addChange($conProject, $request->details(), (string) $request->user()->getKey());

            return $this->to($conProject, 'extra', []);
        });
    }

    public function cancelChange(Request $request, ConProject $conProject, ConProjectChange $conChange): RedirectResponse
    {
        self::mine($conProject);
        abort_unless((string) $conChange->project_id === (string) $conProject->getKey(), 404);
        $reason = $request->validate(['extra_reason' => ['required', 'string', 'min:3', 'max:250']], attributes: ['extra_reason' => __('con_projects.move.fields.reason')])['extra_reason'];

        return $this->trying(function () use ($request, $conProject, $conChange, $reason) {
            Projects::cancelChange($conChange, (string) BanglaInput::text($reason), (string) $request->user()->getKey());

            return $this->to($conProject, 'extra_back', []);
        });
    }

    public function settings(): View
    {
        return view('con_projects::settings', ['settings' => ProjectSettings::of(CurrentBusiness::get())]);
    }

    public function saveSettings(SettingsRequest $request): RedirectResponse
    {
        ProjectSettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.con_projects.settings')->with('success', __('con_projects.done.settings'));
    }

    /** What was agreed with the client is seen by who keeps the projects, the bills or the profit. */
    public static function seesContract(): bool
    {
        return Access::allowsAny(['service.contractor.project.manage', 'service.contractor.bill.view', 'service.contractor.profit.view']);
    }

    private static function seesMoney(): bool
    {
        return self::seesContract() || Access::allows('service.contractor.cost.view');
    }

    private static function mine(ConProject $project): void
    {
        abort_unless(Projects::mayUse($project), 404);
    }

    private static function inList(Builder $query, string $list, string $today): Builder
    {
        return match ($list) {
            'late' => $query->inState(ConProject::PLANNED, ConProject::ACTIVE, ConProject::PAUSED)->where('con_projects.ends_on', '<', $today),
            'planned' => $query->inState(ConProject::PLANNED),
            'handed' => $query->inState(ConProject::COMPLETED),
            'over' => $query->inState(ConProject::CLOSED, ConProject::CANCELLED),
            default => $query->inState(ConProject::ACTIVE, ConProject::PAUSED),
        };
    }

    /** @return array<string, int> */
    private static function counts(Business $business, string $today): array
    {
        $row = Projects::seen($business)->toBase()->selectRaw("count(*) filter (where state in ('active', 'paused')) as running, count(*) filter (where state in ('planned', 'active', 'paused') and ends_on < ?) as late, count(*) filter (where state = 'planned') as planned, count(*) filter (where state = 'completed') as handed, count(*) filter (where state in ('closed', 'cancelled')) as over", [$today])->first();

        return array_map(fn (string $list) => (int) $row->{$list}, array_combine(self::LISTS, self::LISTS));
    }

    private function form(ConProject $project): View
    {
        $business = CurrentBusiness::get();
        $clients = Party::query()->where(fn ($q) => $q->where('status', Party::ACTIVE)->when($project->party_id, fn ($k) => $k->orWhere('id', $project->party_id)))
            ->whereHas('roles', fn ($r) => $r->where('role_key', 'customer'))->orderBy('name')->limit(500)->pluck('name', 'id')->all();

        if ($project->party_id !== null && ! isset($clients[$project->party_id])) {
            $clients = [$project->party_id => $project->party->name] + $clients;
        }

        return view('con_projects::form', ['project' => $project, 'clients' => $clients, 'managers' => Projects::managers($business, $project->manager_membership_id), 'formKey' => old('form_key', (string) Str::uuid())]);
    }

    /** @param array<string, string> $values */
    private function to(ConProject $project, string $message, array $values): RedirectResponse
    {
        return redirect()->route('panel.con_projects.show', $project)->with('success', __('con_projects.done.'.$message, $values));
    }
}
