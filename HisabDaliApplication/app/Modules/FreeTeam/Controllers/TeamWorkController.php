<?php

namespace App\Modules\FreeTeam\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeTeam\Models\FreeTeamEarning;
use App\Modules\FreeTeam\Models\FreeTeamPerson;
use App\Modules\FreeTeam\Models\FreeTeamWork;
use App\Modules\FreeTeam\Requests\TeamRequest;
use App\Modules\FreeTeam\Support\Earnings;
use App\Modules\FreeTeam\Support\Works;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M47.04 Work agreed with somebody of the team, and what was earned of it. Added by hand (batch 29). */
class TeamWorkController extends Controller
{
    use TeamPages;

    public function agree(TeamRequest $request, FreeTeamPerson $person): RedirectResponse
    {
        $project = $this->project($request->validated('project_id'));

        return $this->doing(function () use ($request, $person, $project) {
            $v = $request->validated();
            Works::agree($project, $person, ['total' => $request->paisa('total'), 'percent_bp' => $request->basisPoints(), 'key' => $request->key()] + $v, (string) $request->user()->getKey());

            return redirect()->to(route('panel.free_team.person', $person).'#works')->with('success', __('free_team.done.work'));
        }, route('panel.free_team.person', $person).'#agree');
    }

    public function state(TeamRequest $request, FreeTeamWork $work): RedirectResponse
    {
        $this->project((string) $work->project_id);
        $back = route('panel.free_team.person', $work->person_id).'#works';

        return $this->doing(function () use ($request, $work, $back) {
            Works::move($work, (string) $request->validated('to'), $request->validated('reason'));

            return redirect()->to($back)->with('success', __('free_team.done.saved'));
        }, $back);
    }

    /** What was earned: first the project (?project=…), then hours up to a day (?until=…), agreed work or a sum. */
    public function create(Request $request, FreeTeamPerson $person): View
    {
        $person->load('party');
        $business = self::business();
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        $options = Projects::options($business);
        $chosen = old('project_id', $request->query('project'));
        $project = is_string($chosen) && Str::isUuid($chosen) ? Projects::seen($business)->with('party')->find($chosen) : null;
        $until = old('basis') === FreeTeamEarning::HOURS ? old('day') : $request->query('until');
        $until = is_string($until) && preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $until, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? min($until, $today) : $today;
        $works = $project === null ? collect() : FreeTeamWork::query()->where('person_id', $person->getKey())->where('project_id', $project->getKey())->open()->orderBy('agreed_on')->get();

        return view('free_team::earn', [
            'person' => $person, 'project' => $project, 'projects' => $options, 'until' => $until, 'today' => $today, 'works' => $works, 'done' => Works::done($works),
            'minutes' => $project === null ? 0 : Earnings::minutes($project, $person, $until), 'received' => $project !== null && $works->contains('basis', FreeTeamEarning::PERCENT) ? Earnings::received($project) : 0, 'formKey' => fn () => (string) Str::uuid(),
        ]);
    }

    public function store(TeamRequest $request, FreeTeamPerson $person): RedirectResponse
    {
        $project = $this->project($request->validated('project_id'));
        $work = filled($request->validated('work_id')) ? FreeTeamWork::query()->where('person_id', $person->getKey())->findOrFail($request->validated('work_id')) : null;

        return $this->doing(function () use ($request, $person, $project, $work) {
            $v = $request->validated();
            $earning = Earnings::write($project, $person, $work, ['basis' => $v['basis'], 'day' => $v['day'], 'key' => $request->key(), 'hour' => $request->paisa('hour'), 'amount' => $request->paisa('amount'), 'base' => $request->paisa('base'),
                'what' => $v['what'] ?? null, 'finished' => $request->boolean('finished'), 'yes' => $request->boolean('yes'), 'reason' => $v['over'] ?? null], (string) $request->user()->getKey());

            return redirect()->to(route('panel.free_team.person', $person).'#earned')->with('success', __('free_team.done.earned', ['name' => $person->load('party')->name(), 'sum' => Money::show($earning->amount_paisa)]));
        }, $this->earn($person, $project));
    }

    public function undo(TeamRequest $request, FreeTeamEarning $earning): RedirectResponse
    {
        $back = route('panel.free_team.person', $earning->person_id).'#earned';

        return $this->doing(function () use ($request, $earning, $back) {
            VoucherAccess::assertMayTakeBack();
            Earnings::undo($earning, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->to($back)->with('success', __('free_team.done.earning_undone'));
        }, $back);
    }

    private function earn(FreeTeamPerson $person, FreeProject $project): string
    {
        return route('panel.free_team.earn', [$person, 'project' => $project->getKey()]);
    }
}
