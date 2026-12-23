<?php

namespace App\Modules\FreeTeam\Support;

use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeTeam\Models\FreeTeamEarning;
use App\Modules\FreeTeam\Models\FreeTeamPayment;
use App\Modules\FreeTeam\Models\FreeTeamPerson;
use Illuminate\Support\Facades\DB;

/**
 * M47.04 Reading what the team earned, got and is owed. The cost of a
 * project is read from the ledger (5976 with the project). What is owed
 * belongs to a person, not to a project (2020 and 2010 have no project), and
 * is never more than the ledger says the person is owed: what was paid from
 * another page counts too. Money given counts for the oldest work first, so
 * what is still owed is that of the last work, and by its project. Added by
 * hand (batch 29).
 */
final class Team
{
    public const COST = '5976';

    /** Members of the team, subcontractors. */
    public const OWED = ['2020', '2010'];

    /** Of a project, in paisa. @return array{earned: int, paid: int, owed: int} */
    public static function figures(FreeProject $project): array
    {
        return self::all((string) $project->business_id, [(string) $project->getKey()])[(string) $project->getKey()];
    }

    /** @param list<string> $projectIds @return array<string, array{earned: int, paid: int, owed: int}> by project */
    public static function all(string $businessId, array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }

        $earned = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->where('a.code', self::COST)->whereIn('l.operation_id', $projectIds)
            ->groupBy('l.operation_id')->selectRaw('l.operation_id, coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as n')->pluck('n', 'operation_id');
        $rows = FreeTeamEarning::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('project_id', $projectIds)->standing();
        $open = self::open($businessId, (clone $rows)->distinct()->pluck('person_id')->map(strval(...))->all());
        $owed = [];

        foreach ($open === [] ? [] : (clone $rows)->whereIn('id', array_keys($open))->pluck('project_id', 'id') as $id => $projectId) {
            $owed[(string) $projectId] = ($owed[(string) $projectId] ?? 0) + $open[(string) $id];
        }

        return collect($projectIds)->mapWithKeys(function (string $id) use ($earned, $owed) {
            $sum = (int) ($earned[$id] ?? 0);

            return [$id => ['earned' => $sum, 'paid' => $sum - ($owed[$id] ?? 0), 'owed' => $owed[$id] ?? 0]];
        })->all();
    }

    /**
     * What each of the team is owed for work written here, and all the books owe that person on the same account (a salary, a bill).
     *
     * @param  iterable<FreeTeamPerson>|null  $people  null: everybody of the business
     * @return array<string, array{owed: int, earned: int, paid: int, books: int}> by person
     */
    public static function balances(string $businessId, ?iterable $people = null): array
    {
        $people = $people === null ? FreeTeamPerson::query()->withoutGlobalScope('business')->where('business_id', $businessId)->get() : collect($people)->values();
        $ids = $people->map(fn (FreeTeamPerson $p) => (string) $p->getKey())->all();

        if ($ids === []) {
            return [];
        }

        $sums = fn (string $model) => $model::query()->withoutGlobalScope('business')->whereIn('person_id', $ids)->standing()->groupBy('person_id')->selectRaw('person_id, sum(amount_paisa) as n')->pluck('n', 'person_id');
        [$earned, $paid] = [$sums(FreeTeamEarning::class), $sums(FreeTeamPayment::class)];
        $books = [];

        foreach (DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->whereIn('a.code', self::OWED)->whereIn('l.party_id', $people->pluck('party_id')->map(strval(...))->all())
            ->groupBy('l.party_id', 'a.code')->selectRaw('l.party_id, a.code, coalesce(sum(l.credit), 0) - coalesce(sum(l.debit), 0) as n')->get() as $row) {
            $books[(string) $row->party_id][(string) $row->code] = (int) $row->n;
        }

        return $people->mapWithKeys(function (FreeTeamPerson $p) use ($earned, $paid, $books) {
            $id = (string) $p->getKey();
            [$in, $out, $all] = [(int) ($earned[$id] ?? 0), (int) ($paid[$id] ?? 0), $books[(string) $p->party_id][$p->account()] ?? 0];

            return [$id => ['owed' => max(0, min($in - $out, $all)), 'earned' => $in, 'paid' => $out, 'books' => $all]];
        })->all();
    }

    public static function owedTo(FreeTeamPerson $person): int
    {
        return self::balances((string) $person->business_id, [$person])[(string) $person->getKey()]['owed'];
    }

    /**
     * Rows of work with something still owed: id => paisa, the last work first, together what the person is owed.
     *
     * @param  list<string>  $personIds
     * @return array<string, int>
     */
    public static function open(string $businessId, array $personIds): array
    {
        $people = $personIds === [] ? [] : FreeTeamPerson::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('id', $personIds)->get();
        $left = array_filter(array_map(fn (array $b) => $b['owed'], self::balances($businessId, $people)), fn (int $v) => $v > 0);
        $out = [];

        foreach ($left === [] ? [] : FreeTeamEarning::query()->withoutGlobalScope('business')->whereIn('person_id', array_keys($left))->standing()->orderByDesc('on_day')->orderByDesc('created_at')->orderByDesc('id')->toBase()->select('id', 'person_id', 'amount_paisa')->cursor() as $row) {
            $take = min((int) $row->amount_paisa, $left[(string) $row->person_id]);

            if ($take > 0) {
                $out[(string) $row->id] = $take;
                $left[(string) $row->person_id] -= $take;
            }
        }

        return $out;
    }
}
