<?php

namespace App\Modules\ConLabour\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ConLabour\Models\ConGangJob;
use App\Modules\ConLabour\Requests\LabourRequest;
use App\Modules\ConLabour\Support\ConLabourSettings;
use App\Modules\ConLabour\Support\GangJobs;
use App\Modules\ConLabour\Support\Workers;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M45.03 Work given to gangs for a fixed price. Added by hand (batch 28). */
class GangJobController extends Controller
{
    use LabourPages;

    public function index(Request $request): View
    {
        $project = $this->chosen($request);
        $state = in_array($request->query('state'), [...ConGangJob::STATES, 'all'], true) ? (string) $request->query('state') : ConGangJob::OPEN;
        $jobs = ConGangJob::query()->whereIn('project_id', $project !== null ? [$project->getKey()] : Projects::seen(self::business())->select('con_projects.id'))->when($state !== 'all', fn ($q) => $q->where('state', $state))
            ->with(['party', 'project'])->orderByDesc('agreed_on')->orderByDesc('created_at')->paginate((int) ConLabourSettings::get('per_page'))->withQueryString();

        return view('con_labour::jobs', ['jobs' => $jobs, 'figures' => GangJobs::figures($jobs->getCollection()), 'state' => $state, 'project' => $project, 'projects' => Projects::options(self::business(), $project === null ? null : (string) $project->getKey())]);
    }

    public function create(Request $request): View
    {
        $projects = Projects::options(self::business());

        return view('con_labour::job_form', ['projects' => $projects, 'project' => $this->chosen($request)?->getKey() ?? array_key_first($projects), 'leaders' => Workers::options(self::business()), 'leader' => is_string($request->query('leader')) ? $request->query('leader') : null, 'today' => Carbon::now('Asia/Dhaka')->toDateString(), 'formKey' => (string) Str::uuid()]);
    }

    public function store(LabourRequest $request): RedirectResponse
    {
        $project = $this->project($request->validated('project_id'));

        return $this->doing(function () use ($request, $project) {
            $job = GangJobs::create($project, ['rate' => $request->paisa('rate'), 'total' => $request->paisa('total'), 'key' => $request->key()] + $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.con_labour.job', $job)->with('success', __('con_labour.done.job'));
        }, route('panel.con_labour.job.create', ['project' => $project->getKey()]));
    }

    public function show(ConGangJob $job): View
    {
        $this->project((string) $job->project_id);
        $job->load(['party', 'project']);

        return view('con_labour::job', ['job' => $job, 'figures' => GangJobs::figures([$job])[(string) $job->getKey()], 'works' => $job->works()->with('attendance')->get()->sortByDesc(fn ($w) => $w->attendance->worked_on->toDateString().$w->created_at)->values(), 'today' => Carbon::now('Asia/Dhaka')->toDateString(), 'formKey' => (string) Str::uuid(),
            'worker' => \App\Modules\Labour\Models\Worker::query()->where('party_id', $job->party_id)->value('id'), 'mayUndo' => Access::allows('service.contractor.labour.manage') && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse())]);
    }

    public function work(LabourRequest $request, ConGangJob $job): RedirectResponse
    {
        $this->project((string) $job->project_id);

        return $this->doing(function () use ($request, $job) {
            $v = $request->validated();
            GangJobs::work($job, ['day' => $v['day'], 'quantity' => $v['quantity'] ?? null, 'amount' => $request->paisa('amount'), 'reason' => $v['over'] ?? null, 'yes' => $request->boolean('yes'), 'key' => $request->key()], (string) $request->user()->getKey());

            return redirect()->route('panel.con_labour.job', $job)->with('success', __('con_labour.done.work'));
        }, route('panel.con_labour.job', $job).'#work');
    }

    public function state(LabourRequest $request, ConGangJob $job): RedirectResponse
    {
        $this->project((string) $job->project_id);

        return $this->doing(function () use ($request, $job) {
            $to = (string) $request->validated('to');
            GangJobs::move($job, $to, $request->validated('reason'));

            return redirect()->route('panel.con_labour.job', $job)->with('success', __('con_labour.done.job_'.$to));
        }, route('panel.con_labour.job', $job));
    }
}
