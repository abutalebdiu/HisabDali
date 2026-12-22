<?php

namespace App\Modules\Agents\Support;

use App\Modules\Agents\Models\AgentJob;
use App\Modules\Agents\Models\DeliveryAgent;
use App\Modules\Delivery\Models\DeliveryTry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M19.07, M24.09 Figures about agents; reads only. Added by hand (batch 17). */
final class AgentFigures
{
    /** How each of these agents did. @param list<string> $ids @return array<string, array{delivered: int, returned: int, open: int}> */
    public static function of(array $ids): array
    {
        $rows = $ids === [] ? collect() : AgentJob::query()->withoutGlobalScope('business')->toBase()->whereIn('delivery_agent_id', $ids)->groupBy('delivery_agent_id')
            ->selectRaw("delivery_agent_id, count(*) filter (where state = 'delivered') as delivered, count(*) filter (where state = 'returned') as returned, count(*) filter (where state in ('taken', 'with_agent', 'returning')) as open")->get()->keyBy('delivery_agent_id');

        return collect($ids)->mapWithKeys(fn ($id) => [(string) $id => ['delivered' => (int) ($rows[$id]->delivered ?? 0), 'returned' => (int) ($rows[$id]->returned ?? 0), 'open' => (int) ($rows[$id]->open ?? 0)]])->all();
    }

    /**
     * For the admin's desk. $filters, all optional: q (name, number, mobile), state, district, upazila, late (only agents who are late).
     * The figures are of the agents that fit; jobs of the last 30 days for what is over.
     *
     * @param  array<string, mixed>  $filters
     * @return array{agents: array{waiting: int, active: int, paused: int, stopped: int}, jobs: array{offered: int, taken: int, with_agent: int, delivered: int, not_given: int, returned: int, late: int}, cash: array{held_paisa: int, over_limit: int, late: int}, rows: list<array{id: string, name: string, mobile: string, area: string, state: string, open_jobs: int, delivered: int, returned: int, held_paisa: int, limit_paisa: int, late: bool, url: string}>}
     */
    public static function overview(array $filters = []): array
    {
        $agents = DeliveryAgent::query()->search(is_string($filters['q'] ?? null) ? $filters['q'] : null)
            ->when(in_array($filters['state'] ?? null, DeliveryAgent::STATES, true), fn ($q) => $q->where('state', $filters['state']))
            ->when(filled($filters['district'] ?? null), fn ($q) => $q->whereHas('zones', fn ($z) => $z->where('district', $filters['district'])->when(filled($filters['upazila'] ?? null), fn ($u) => $u->where('upazila', $filters['upazila']))))
            ->with(['zones', 'user'])->orderBy('number')->get();
        $all = array_filter(array_intersect_key($filters, array_flip(['q', 'state', 'district', 'upazila']))) === [];
        $ids = array_map(strval(...), $agents->modelKeys());
        $held = AgentMoney::held()->whereIn('agent_id', $ids)->groupBy('agent_id');
        $each = self::of($ids);
        $jobs = self::jobs($all ? null : $ids);
        $late = $jobs['late_agents'];
        $rows = $agents->map(function (DeliveryAgent $a) use ($held, $each, $late) {
            $id = (string) $a->getKey();
            $mine = $held->get($id, collect());

            return [
                'id' => $id, 'name' => $a->carrierName(), 'mobile' => $a->maskedMobile(), 'area' => $a->areaText(), 'state' => $a->state, 'open_jobs' => $each[$id]['open'], 'delivered' => $each[$id]['delivered'], 'returned' => $each[$id]['returned'],
                'held_paisa' => (int) $mine->sum('left'), 'limit_paisa' => $a->cash_limit_paisa, 'late' => $mine->contains('late', true) || isset($late[$id]), 'url' => route('admin.delivery_agents.show', $a),
            ];
        });
        $cash = ['held_paisa' => (int) $rows->sum('held_paisa'), 'over_limit' => $rows->filter(fn ($r) => $r['held_paisa'] > $r['limit_paisa'])->count(), 'late' => $rows->filter(fn ($r) => $held->get($r['id'], collect())->contains('late', true))->count()];
        $count = $agents->countBy('state');
        unset($jobs['late_agents']);

        return [
            'agents' => collect(['waiting', 'active', 'paused', 'stopped'])->mapWithKeys(fn ($s) => [$s => (int) ($count[$s] ?? 0)])->all(),
            'jobs' => $jobs, 'cash' => $cash,
            'rows' => $rows->when((bool) ($filters['late'] ?? false), fn (Collection $c) => $c->where('late', true))->sortBy([['late', 'desc'], ['held_paisa', 'desc'], ['open_jobs', 'desc']])->values()->all(),
        ];
    }

    /** @param list<string>|null $ids null = every job, also those nobody took yet @return array<string, mixed> */
    private static function jobs(?array $ids): array
    {
        $since = Carbon::now()->subDays(30);
        $query = fn () => AgentJob::query()->withoutGlobalScope('business')->when($ids !== null, fn ($q) => $q->whereIn('delivery_agent_id', $ids));
        $open = $query()->whereIn('state', AgentJob::OPEN)->with('order:id,deliver_by')->get();
        $tried = DeliveryTry::query()->withoutGlobalScope('business')->whereIn('seller_order_id', $open->where('state', AgentJob::WITH_AGENT)->pluck('seller_order_id'))->distinct()->count('seller_order_id');
        $over = $query()->toBase()->where('over_at', '>=', $since)->whereIn('state', [AgentJob::DELIVERED, AgentJob::RETURNED])->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state');
        // Not with the buyer by the order's own day.
        $late = $open->filter(fn (AgentJob $j) => $j->isMine() && $j->order?->deliver_by?->isPast());

        return [
            'offered' => $open->where('state', AgentJob::OFFERED)->count(), 'taken' => $open->where('state', AgentJob::TAKEN)->count(), 'with_agent' => $open->where('state', AgentJob::WITH_AGENT)->count(),
            'delivered' => (int) ($over[AgentJob::DELIVERED] ?? 0), 'not_given' => $tried + $open->where('state', AgentJob::RETURNING)->count(), 'returned' => (int) ($over[AgentJob::RETURNED] ?? 0), 'late' => $late->count(),
            'late_agents' => $late->pluck('delivery_agent_id')->map(strval(...))->flip()->all(),
        ];
    }

    /** Jobs that ended in a month (Y-m, Dhaka), with what was earned. @return Collection<int, AgentJob> */
    public static function monthJobs(DeliveryAgent $agent, string $month): Collection
    {
        $from = Carbon::createFromFormat('Y-m-d H:i:s', $month.'-01 00:00:00', 'Asia/Dhaka');

        return AgentJob::query()->withoutGlobalScope('business')->where('delivery_agent_id', $agent->getKey())->whereIn('state', [AgentJob::DELIVERED, AgentJob::RETURNED])
            ->where('over_at', '>=', $from->copy()->utc())->where('over_at', '<', $from->copy()->addMonth()->utc())->with(['order', 'business'])->orderBy('over_at')->orderBy('id')->get();
    }

    /**
     * What an agent earned, by day and by month (Dhaka), the newest first.
     *
     * @param  string|null  $month  Y-m: the days of this month; null = the months
     * @return Collection<int, object{when: string, jobs: int, earned: int, paid: int}>
     */
    public static function income(DeliveryAgent $agent, ?string $month = null): Collection
    {
        $local = "(over_at at time zone 'UTC' at time zone 'Asia/Dhaka')";
        $by = "to_char({$local}, '".($month === null ? 'YYYY-MM' : 'YYYY-MM-DD')."')";

        return DB::table('agent_jobs')->where('delivery_agent_id', $agent->getKey())->whereIn('state', [AgentJob::DELIVERED, AgentJob::RETURNED])
            ->when($month !== null, fn ($q) => $q->whereRaw("to_char({$local}, 'YYYY-MM') = ?", [$month]))
            ->selectRaw("{$by} as \"when\", count(*) as jobs, sum(earned_paisa) as earned, coalesce(sum(earned_paisa) filter (where fee_state = 'paid'), 0) as paid")
            ->groupByRaw($by)->orderByRaw($by.' desc')->get()
            ->map(fn ($r) => (object) ['when' => $r->when, 'jobs' => (int) $r->jobs, 'earned' => (int) $r->earned, 'paid' => (int) $r->paid]);
    }
}
