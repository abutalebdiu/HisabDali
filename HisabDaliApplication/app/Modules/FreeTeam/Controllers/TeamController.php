<?php

namespace App\Modules\FreeTeam\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeTeam\Models\FreeTeamEarning;
use App\Modules\FreeTeam\Models\FreeTeamPerson;
use App\Modules\FreeTeam\Models\FreeTeamWork;
use App\Modules\FreeTeam\Requests\TeamRequest;
use App\Modules\FreeTeam\Support\Earnings;
use App\Modules\FreeTeam\Support\People;
use App\Modules\FreeTeam\Support\Team;
use App\Modules\FreeTeam\Support\TeamSettings;
use App\Modules\FreeTeam\Support\Works;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M47.04 The people of the team: list, one person, adding and changing. Added by hand (batch 29). */
class TeamController extends Controller
{
    use TeamPages;

    public function index(Request $request): View
    {
        $business = self::business();
        $filter = in_array($request->query('filter'), ['owed', 'left'], true) ? (string) $request->query('filter') : null;
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $balances = Team::balances((string) $business->getKey());
        $owed = array_filter(array_map(fn (array $b) => $b['owed'], $balances), fn (int $v) => $v > 0);

        return view('free_team::index', [
            'people' => FreeTeamPerson::query()->with('party')->when($filter === 'left', fn ($q) => $q->whereNotNull('free_team_people.archived_at'), fn ($q) => $q->active())->when($filter === 'owed', fn ($q) => $q->whereIn('free_team_people.id', array_keys($owed)))
                ->join('parties', 'parties.id', '=', 'free_team_people.party_id')->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw('lower(parties.name) like ?', ['%'.addcslashes(mb_strtolower($search), '%_\\').'%'])->orWhereRaw('lower(free_team_people.skill) like ?', ['%'.addcslashes(mb_strtolower($search), '%_\\').'%'])))
                ->orderBy('parties.name')->orderBy('free_team_people.id')->select('free_team_people.*')->paginate((int) TeamSettings::get('per_page'))->withQueryString(),
            'balances' => $balances, 'total' => (int) array_sum($owed), 'count' => count($owed), 'filter' => $filter, 'search' => $search,
            'month' => (int) FreeTeamEarning::query()->standing()->where('on_day', '>=', Carbon::now('Asia/Dhaka')->startOfMonth()->toDateString())->sum('amount_paisa'),
            'logins' => Access::allows('service.freelance.team.manage') ? People::freeLogins($business) : [],
        ]);
    }

    public function store(TeamRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $person = People::add(self::business(), $this->data($request), (string) $request->user()->getKey(), $request->boolean('same'));

            return redirect()->route('panel.free_team.person', $person)->with('success', __('free_team.done.person', ['name' => $person->name()]));
        }, route('panel.free_team.index').'#add');
    }

    public function show(FreeTeamPerson $person): View
    {
        $person->load(['party', 'membership']);
        $business = self::business();
        $rows = (int) TeamSettings::get('rows_on_page');
        $works = FreeTeamWork::query()->where('person_id', $person->getKey())->with('project.operation')->orderByRaw("case state when 'open' then 0 else 1 end")->orderByDesc('agreed_on')->orderByDesc('created_at')->limit($rows)->get();
        $manage = Access::allows('service.freelance.team.manage');

        return view('free_team::person', [
            'person' => $person, 'balance' => Team::balances((string) $business->getKey(), [$person])[(string) $person->getKey()], 'works' => $works, 'done' => Works::done($works),
            'earnings' => FreeTeamEarning::query()->where('person_id', $person->getKey())->with(['project.operation', 'voucher'])->orderByDesc('on_day')->orderByDesc('created_at')->limit($rows)->get(),
            'payments' => $person->payments()->with(['run.account', 'voucher'])->join('free_team_runs', 'free_team_runs.id', '=', 'free_team_payments.run_id')->orderByDesc('free_team_runs.paid_on')->orderByDesc('free_team_payments.created_at')->select('free_team_payments.*')->limit($rows)->get(),
            'waiting' => $waiting = $manage ? Earnings::waiting($person) : [], 'projects' => $manage ? Projects::options($business) : [],
            'names' => $waiting === [] ? collect() : Projects::seen($business)->whereIn('free_projects.id', array_keys($waiting))->get()->keyBy(fn ($p) => (string) $p->getKey()),
            'employee' => People::employees($business, [(string) $person->party_id]) !== [], 'manage' => $manage, 'mayUndo' => self::mayUndo(), 'mobile' => $manage || Access::allows('service.freelance.team.pay'),
            'logins' => $manage ? People::freeLogins($business, $person->membership_id === null ? null : (string) $person->membership_id) : [], 'formKey' => (string) Str::uuid(), 'today' => Carbon::now('Asia/Dhaka')->toDateString(),
        ]);
    }

    public function update(TeamRequest $request, FreeTeamPerson $person): RedirectResponse
    {
        return $this->doing(function () use ($request, $person) {
            People::change($person, $this->data($request));

            return redirect()->route('panel.free_team.person', $person)->with('success', __('free_team.done.saved'));
        }, route('panel.free_team.person', $person).'#change');
    }

    public function away(TeamRequest $request, FreeTeamPerson $person): RedirectResponse
    {
        return $this->doing(function () use ($request, $person) {
            $away = $request->boolean('away');
            People::archive($person, $away);

            return redirect()->route('panel.free_team.person', $person)->with('success', __('free_team.done.'.($away ? 'archived' : 'restored'), ['name' => $person->load('party')->name()]));
        }, route('panel.free_team.person', $person));
    }

    /** @return array<string, mixed> */
    private function data(TeamRequest $request): array
    {
        return ['hour' => $request->paisa('hour'), 'percent_bp' => $request->basisPoints()] + $request->safe()->only(['name', 'mobile', 'kind', 'membership_id', 'skill', 'note']);
    }
}
