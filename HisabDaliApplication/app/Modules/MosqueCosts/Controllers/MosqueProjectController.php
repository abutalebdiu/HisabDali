<?php

namespace App\Modules\MosqueCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\Funds\Controllers\SaysNo;
use App\Modules\Funds\Support\Funds;
use App\Modules\MosqueCosts\Models\MosqueProject;
use App\Modules\MosqueCosts\Requests\ProjectRequest;
use App\Modules\MosqueCosts\Support\Projects;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M48.04 Building and repair of the mosque (/panel/mosque_costs/projects). Added by hand (batch 30). */
class MosqueProjectController extends Controller
{
    use SaysNo;

    public function index(Request $request): View
    {
        $business = self::business();
        $words = trim((string) $request->query('q', ''));
        $rows = Projects::query($business)->with(['operation', 'fund'])->search($words)
            ->join('operations', 'operations.id', '=', 'mosque_projects.operation_id')->select('mosque_projects.*')
            ->orderByRaw("case operations.status when 'active' then 0 when 'planned' then 1 when 'paused' then 2 when 'completed' then 3 else 4 end")->orderByDesc('mosque_projects.starts_on')->paginate(20)->withQueryString();

        return view('mosque_costs::projects.index', ['projects' => $rows, 'q' => $words, 'figures' => Projects::manyFigures((string) $business->getKey(), $rows->map(fn ($p) => (string) $p->getKey())->all()), 'may' => Access::allows('community.mosque.cost.manage')]);
    }

    public function show(MosqueProject $project): View
    {
        return view('mosque_costs::projects.show', $this->data($project) + [
            'costs' => $this->costs($project)->orderByDesc('voucher_date')->orderByDesc('created_at')->paginate(50), 'steps' => Projects::steps($project), 'today' => CommunitySettings::today(),
            'may' => Access::allows('community.mosque.cost.record'), 'manage' => Access::allows('community.mosque.cost.manage'), 'canOpen' => Access::allows('core.ledger.expense.view'),
        ]);
    }

    /** For the committee, on paper. */
    public function paper(MosqueProject $project): View
    {
        $layout = PrintLayout::for(self::business(), 'invoice', paper: 'a4');

        return view('mosque_costs::projects.print', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + $layout, 'title' => $project->name, 'docNumber' => $project->load('operation')->number(), 'docDate' => Display::date(now('Asia/Dhaka')),
            'costs' => $this->costs($project)->where('status', Voucher::POSTED)->orderBy('voucher_date')->orderBy('created_at')->limit(500)->get()] + $this->data($project));
    }

    public function create(): View
    {
        return view('mosque_costs::projects.form', ['project' => new MosqueProject, 'funds' => Funds::options(self::business()), 'today' => CommunitySettings::today(), 'key' => (string) old('form_key', Str::uuid())]);
    }

    public function store(ProjectRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $project = Projects::save(self::business(), null, $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.mosque_costs.projects.show', $project)->with('success', __('ui.saved', ['item' => $project->name]));
        });
    }

    public function edit(MosqueProject $project): View|RedirectResponse
    {
        if (! $project->load('operation')->isOpen()) {
            return redirect()->route('panel.mosque_costs.projects.show', $project)->with('error', __('mosque_costs.errors.over', ['state' => $project->stateLabel()]));
        }

        return view('mosque_costs::projects.form', ['project' => $project, 'funds' => Funds::options(self::business(), $project->fund_id), 'today' => CommunitySettings::today(), 'key' => null]);
    }

    public function update(ProjectRequest $request, MosqueProject $project): RedirectResponse
    {
        return $this->trying(function () use ($request, $project) {
            $row = Projects::save(self::business(), $project, $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.mosque_costs.projects.show', $row)->with('success', __('ui.updated', ['item' => $row->name]));
        });
    }

    public function move(Request $request, MosqueProject $project): RedirectResponse
    {
        $request->merge(['reason' => BanglaInput::text($request->input('reason'))]);
        $data = $request->validate(['to' => ['required', ...FieldRules::oneOf(MosqueProject::STATES)], 'on' => ['nullable', ...FieldRules::businessDate()], 'reason' => ['nullable', ...FieldRules::shortText(200)], 'sure' => ['nullable', 'boolean']], attributes: (array) __('mosque_costs.fields'));

        return $this->trying(function () use ($project, $data, $request) {
            $row = Projects::move($project, $data['to'], ['sure' => $request->boolean('sure')] + $data);

            return redirect()->route('panel.mosque_costs.projects.show', $row)->with('success', __('mosque_costs.done.moved', ['name' => $row->name, 'state' => $row->stateLabel()]));
        });
    }

    /** @return array<string, mixed> */
    private function data(MosqueProject $project): array
    {
        $project->load(['operation', 'fund']);

        return ['project' => $project, 'heads' => Projects::spentByHead($project), 'fundHas' => Funds::money((string) $project->business_id, $project->fund_id), 'fundName' => Funds::name($project->fund_id)] + Projects::figures($project);
    }

    private function costs(MosqueProject $project): Builder
    {
        return Voucher::query()->where('voucher_type', 'expense')->where('operation_id', $project->getKey())->with('lines.account');
    }
}
