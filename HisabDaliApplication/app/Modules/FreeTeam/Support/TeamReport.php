<?php

namespace App\Modules\FreeTeam\Support;

use App\Models\Business;
use App\Modules\FreeTeam\Models\FreeTeamEarning;
use App\Modules\FreeTeam\Models\FreeTeamPayment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** M47.04 Earned, paid and owed by person, project or month; what was taken back is not in it. Added by hand (batch 29). */
final class TeamReport
{
    public const BY = ['person', 'project', 'month'];

    /**
     * paid: money given in this time (not by project, a payment is not for one project); owed: as it is now.
     *
     * @param  list<string>  $projectIds  projects that may be seen
     * @return list<array{key: string, label: string, minutes: int, hours: int, piece: int, percent: int, total: int, paid: int, owed: int}>
     */
    public static function rows(Business $business, array $projectIds, string $from, string $to, string $by): array
    {
        $id = (string) $business->getKey();
        $key = ['person' => 'person_id::text', 'project' => 'project_id::text', 'month' => "to_char(on_day, 'YYYY-MM')"][$by];
        $rows = FreeTeamEarning::query()->withoutGlobalScope('business')->where('business_id', $id)->standing()->whereIn('project_id', $projectIds)->whereBetween('on_day', [$from, $to])->toBase()->groupByRaw($key)
            ->selectRaw("{$key} as key, coalesce(sum(minutes), 0) as minutes, sum(case when basis = 'hours' then amount_paisa else 0 end) as hours, sum(case when basis = 'piece' then amount_paisa else 0 end) as piece, sum(case when basis = 'percent' then amount_paisa else 0 end) as percent, sum(amount_paisa) as total")->get()->keyBy('key');
        $paid = collect();

        if ($by !== 'project') {
            $month = $by === 'month' ? "to_char(r.paid_on, 'YYYY-MM')" : 'free_team_payments.person_id::text';
            $paid = FreeTeamPayment::query()->withoutGlobalScope('business')->where('free_team_payments.business_id', $id)->standing()->join('free_team_runs as r', 'r.id', '=', 'free_team_payments.run_id')->whereBetween('r.paid_on', [$from, $to])->toBase()
                ->groupByRaw($month)->selectRaw("{$month} as key, sum(free_team_payments.amount_paisa) as n")->pluck('n', 'key');
        }

        $keys = $rows->keys()->merge($paid->keys())->unique()->values()->all();
        $owed = match ($by) {
            'person' => array_map(fn (array $b) => $b['owed'], Team::balances($id)),
            'project' => array_map(fn (array $f) => $f['owed'], Team::all($id, $keys)),
            default => [],
        };
        $names = match ($by) {
            'person' => DB::table('free_team_people as p')->join('parties as x', 'x.id', '=', 'p.party_id')->where('p.business_id', $id)->pluck('x.name', 'p.id'),
            'project' => DB::table('free_projects')->where('business_id', $id)->whereIn('id', $keys)->pluck('name', 'id'),
            default => collect(),
        };

        return collect($keys)->map(function (string $k) use ($rows, $paid, $owed, $names, $by) {
            $r = $rows[$k] ?? null;

            return ['key' => $k, 'label' => $by === 'month' ? Carbon::parse($k.'-01')->locale(app()->getLocale())->translatedFormat('F Y') : (string) ($names[$k] ?? ''), 'minutes' => (int) ($r->minutes ?? 0), 'hours' => (int) ($r->hours ?? 0), 'piece' => (int) ($r->piece ?? 0),
                'percent' => (int) ($r->percent ?? 0), 'total' => (int) ($r->total ?? 0), 'paid' => (int) ($paid[$k] ?? 0), 'owed' => $owed[$k] ?? 0];
        })->sortBy(fn (array $r) => $by === 'month' ? $r['key'] : $r['label'])->values()->all();
    }
}
