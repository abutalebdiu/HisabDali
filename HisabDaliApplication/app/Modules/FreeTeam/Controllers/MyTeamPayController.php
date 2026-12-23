<?php

namespace App\Modules\FreeTeam\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FreeTeam\Models\FreeTeamEarning;
use App\Modules\FreeTeam\Models\FreeTeamWork;
use App\Modules\FreeTeam\Support\Earnings;
use App\Modules\FreeTeam\Support\People;
use App\Modules\FreeTeam\Support\Team;
use App\Modules\FreeTeam\Support\TeamSettings;
use App\Modules\FreeTeam\Support\Works;
use App\Support\Access\CurrentBusiness;
use Illuminate\View\View;

/** M47.04 What a member of the team earned and got, with the own login: only the person behind the login, nobody else. Added by hand (batch 29). */
class MyTeamPayController extends Controller
{
    use TeamPages;

    public function index(): View
    {
        $me = People::behind(CurrentBusiness::membership()) ?? abort(404);
        $rows = (int) TeamSettings::get('rows_on_page');
        $works = FreeTeamWork::query()->where('person_id', $me->getKey())->open()->with('project')->orderBy('agreed_on')->limit($rows)->get();

        return view('free_team::mine', [
            'me' => $me, 'balance' => Team::balances((string) $me->business_id, [$me])[(string) $me->getKey()], 'works' => $works, 'done' => Works::done($works), 'waiting' => array_sum(Earnings::waiting($me)),
            'earnings' => FreeTeamEarning::query()->where('person_id', $me->getKey())->standing()->with('project')->orderByDesc('on_day')->orderByDesc('created_at')->limit($rows)->get(),
            'payments' => $me->payments()->standing()->with('run.account')->join('free_team_runs', 'free_team_runs.id', '=', 'free_team_payments.run_id')->orderByDesc('free_team_runs.paid_on')->select('free_team_payments.*')->limit($rows)->get(),
        ]);
    }
}
