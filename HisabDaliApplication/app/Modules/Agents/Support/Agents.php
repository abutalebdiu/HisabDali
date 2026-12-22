<?php

namespace App\Modules\Agents\Support;

use App\Models\User;
use App\Modules\Agents\Models\AgentJob;
use App\Modules\Agents\Models\AgentPaper;
use App\Modules\Agents\Models\AgentStep;
use App\Modules\Agents\Models\AgentZone;
use App\Modules\Agents\Models\DeliveryAgent;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M19.05 Who may carry goods for sellers: the only place that writes
 * delivery_agents, their zones and their history.
 *
 *  - A person with a HisabDali login applies; while waiting or refused they
 *    may send everything again, afterwards only days, hours, transport and
 *    the relative's number are theirs to change.
 *  - The admin compares name, number and birth date with the pictures of the
 *    NID, then says where the agent works and how much cash and how many jobs
 *    they may have at once. One NID, one working agent.
 *  - Paused or stopped agents get no new work; what they already carry and
 *    the money in their hand they still bring to an end.
 *
 * Added by hand (batch 17).
 */
final class Agents
{
    public static function of(?User $user): ?DeliveryAgent
    {
        return $user === null ? null : DeliveryAgent::query()->where('user_id', $user->getKey())->with(['zones', 'user'])->first();
    }

    /**
     * @param  array{name: string, nid: ?string, birth_date: string, relative_name: string, relative_mobile: string, transport: string, days: list<string>, from_time: string, to_time: string, note: ?string}  $data
     * @param  list<array{district: string, upazila: string, unions: list<string>}>  $zones
     * @param  array<string, UploadedFile>  $papers  by kind; needed the first time
     *
     * @throws AgentException
     */
    public static function apply(User $user, array $data, array $zones, array $papers): DeliveryAgent
    {
        if (! AgentSettings::on()) {
            throw new AgentException('off');
        }

        self::mustBeOldEnough($data['birth_date']);

        return DB::transaction(function () use ($user, $data, $zones, $papers) {
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            $agent = DeliveryAgent::query()->where('user_id', $user->getKey())->lockForUpdate()->first();

            if ($agent !== null && ! in_array($agent->state, [DeliveryAgent::WAITING, DeliveryAgent::REFUSED], true)) {
                throw new AgentException('already', ['state' => $agent->stateLabel()]);
            }

            $have = $agent === null ? [] : $agent->papers()->pluck('kind')->all();

            foreach (AgentPaper::KINDS as $kind) {
                if (! isset($papers[$kind]) && ! in_array($kind, $have, true)) {
                    throw new AgentException('paper_missing', ['paper' => (string) __('agents.papers.'.$kind)], 'papers.'.$kind);
                }
            }

            if (blank($data['nid'] ?? null)) {
                unset($data['nid']);
            }

            $agent ??= (new DeliveryAgent)->forceFill(['user_id' => $user->getKey(), 'number' => self::nextNumber()]);
            $agent->forceFill($data + ['state' => DeliveryAgent::WAITING, 'rules_version' => AgentSettings::rulesVersion(), 'agreed_at' => now(), 'applied_at' => now(), 'reason' => null]);
            $agent->save();
            self::setZones($agent, $zones);

            foreach (array_intersect_key($papers, array_flip(AgentPaper::KINDS)) as $kind => $file) {
                AgentPapers::put($agent, $kind, $file);
            }

            self::step($agent, 'applied', 'agent', $user->getKey());
            DB::afterCommit(fn () => AgentNotices::support($agent, 'applied', $agent->applied_at->format('U')));

            return $agent->refresh();
        });
    }

    /** What an agent changes alone at any time. @param array<string, mixed> $data relative_name, relative_mobile, transport, days, from_time, to_time */
    public static function change(DeliveryAgent $agent, array $data, ?string $userId): DeliveryAgent
    {
        return self::under($agent, function (DeliveryAgent $row) use ($data, $userId) {
            $row->forceFill(array_intersect_key($data, array_flip(['relative_name', 'relative_mobile', 'transport', 'days', 'from_time', 'to_time'])))->save();
            self::step($row, 'changed', 'agent', $userId);
        });
    }

    /** "No new work today", and back. */
    public static function rest(DeliveryAgent $agent, bool $resting): DeliveryAgent
    {
        return self::under($agent, fn (DeliveryAgent $row) => $row->forceFill(['resting' => $resting])->save());
    }

    // ------------------------------------------------------ the admin's side

    /**
     * Approve somebody who waits, or change the zones and limits of one who works.
     *
     * @param  list<array{district: string, upazila: string, unions: list<string>}>  $zones
     *
     * @throws AgentException state, nid_used, too_young, no_zone
     */
    public static function approve(DeliveryAgent $agent, array $zones, int $cashLimitPaisa, int $jobsLimit, string $adminId): DeliveryAgent
    {
        return self::under($agent, function (DeliveryAgent $row) use ($zones, $cashLimitPaisa, $jobsLimit, $adminId) {
            $new = $row->state === DeliveryAgent::WAITING;

            if (! $new && ! in_array($row->state, [DeliveryAgent::ACTIVE, DeliveryAgent::PAUSED], true)) {
                throw new AgentException('state', ['state' => $row->stateLabel()]);
            }

            if ($zones === []) {
                throw new AgentException('no_zone', [], 'zones');
            }

            if ($new) {
                self::mustBeOldEnough((string) $row->birth_date);

                if (self::sameNid($row)->contains(fn (DeliveryAgent $a) => in_array($a->state, [DeliveryAgent::ACTIVE, DeliveryAgent::PAUSED], true))) {
                    throw new AgentException('nid_used');
                }

                $row->forceFill(['state' => DeliveryAgent::ACTIVE, 'decided_at' => now(), 'decided_by' => $adminId, 'reason' => null]);
            }

            $was = [$row->cash_limit_paisa, $row->jobs_limit];
            $row->forceFill(['cash_limit_paisa' => $cashLimitPaisa, 'jobs_limit' => $jobsLimit])->save();
            self::setZones($row, $zones);
            self::step($row, $new ? 'approved' : 'limits', 'admin', $adminId, $row->load('zones')->areaText(),
                ['cash_limit_paisa' => [$was[0], $cashLimitPaisa], 'jobs_limit' => [$was[1], $jobsLimit]]);
            DB::afterCommit(fn () => AgentNotices::agent($row, $new ? 'approved' : 'limits', now()->format('U')));
        });
    }

    /** refuse, pause, resume or stop. Everything but resume needs words, which the agent reads. */
    public static function decide(DeliveryAgent $agent, string $decision, ?string $reason, string $adminId): DeliveryAgent
    {
        $steps = [
            'refuse' => [[DeliveryAgent::WAITING], DeliveryAgent::REFUSED], 'pause' => [[DeliveryAgent::ACTIVE], DeliveryAgent::PAUSED],
            'resume' => [[DeliveryAgent::PAUSED], DeliveryAgent::ACTIVE], 'stop' => [[DeliveryAgent::ACTIVE, DeliveryAgent::PAUSED], DeliveryAgent::STOPPED],
        ];

        return self::under($agent, function (DeliveryAgent $row) use ($steps, $decision, $reason, $adminId) {
            [$from, $to] = $steps[$decision];

            if (! in_array($row->state, $from, true)) {
                throw new AgentException('state', ['state' => $row->stateLabel()]);
            }

            $was = $row->state;
            $row->forceFill(['state' => $to, 'reason' => $decision === 'resume' ? null : $reason, 'decided_at' => now(), 'decided_by' => $adminId])->save();
            self::step($row, $decision, 'admin', $adminId, $reason, ['state' => [$was, $to]]);
            DB::afterCommit(fn () => AgentNotices::agent($row, $decision, now()->format('U'), ['why' => (string) $reason]));
        });
    }

    /** Which decisions the admin has now. @return list<string> */
    public static function decisions(DeliveryAgent $agent): array
    {
        return match ($agent->state) {
            DeliveryAgent::WAITING => ['refuse'],
            DeliveryAgent::ACTIVE => ['pause', 'stop'],
            DeliveryAgent::PAUSED => ['resume', 'stop'],
            default => [],
        };
    }

    /** Others with the same NID number. @return \Illuminate\Support\Collection<int, DeliveryAgent> */
    public static function sameNid(DeliveryAgent $agent): Collection
    {
        return $agent->nid_hash === null ? collect() : DeliveryAgent::query()->where('nid_hash', $agent->nid_hash)->whereKeyNot($agent->getKey())->get();
    }

    /** The account is deleted: the person goes, what sellers wrote in their books stays. Inside AccountDeletion's transaction. */
    public static function forget(string $userId, string $erased): void
    {
        $agent = DeliveryAgent::query()->where('user_id', $userId)->lockForUpdate()->first();

        if ($agent === null) {
            return;
        }

        AgentPapers::forget($agent);
        $agent->zones()->delete();
        $agent->forceFill(['name' => $erased, 'nid' => null, 'birth_date' => null, 'relative_name' => null, 'relative_mobile' => null, 'note' => null, 'state' => DeliveryAgent::STOPPED, 'resting' => true])->save();
        self::step($agent, 'deleted', 'system', null);
    }

    /**
     * What an agent must still hand over: the account cannot be deleted before (M01.05, batch 18). Money the agent says was
     * given counts until the seller confirmed it.
     *
     * @return array{goods: int, orders: int, cash_paisa: int}|null goods: parcels in hand; orders: whose money is; null when there is nothing
     */
    public static function mustHandOver(User|string $user): ?array
    {
        $agent = DeliveryAgent::query()->where('user_id', $user instanceof User ? $user->getKey() : $user)->first();

        if ($agent === null) {
            return null;
        }

        $goods = AgentJob::query()->withoutGlobalScope('business')->where('delivery_agent_id', $agent->getKey())->whereIn('state', [AgentJob::WITH_AGENT, AgentJob::RETURNING])->count();
        $held = AgentMoney::held($agent);

        return $goods === 0 && $held->isEmpty() ? null : ['goods' => $goods, 'orders' => $held->count(), 'cash_paisa' => (int) $held->sum('left')];
    }

    /** Has the person something to bring to an end, even when the service is off? */
    public static function hasWork(DeliveryAgent $agent): bool
    {
        return AgentJob::query()->withoutGlobalScope('business')->where('delivery_agent_id', $agent->getKey())->exists();
    }

    // -------------------------------------------------------------- inside

    private static function mustBeOldEnough(string $birthDate): void
    {
        $least = (int) AgentSettings::get('min_age');

        if ($birthDate === '' || Carbon::parse($birthDate, 'Asia/Dhaka')->addYears($least)->gt(Carbon::now('Asia/Dhaka'))) {
            throw new AgentException('too_young', ['age' => Display::number($least)], 'birth_date');
        }
    }

    /** @param list<array{district: string, upazila: string, unions: list<string>}> $zones */
    private static function setZones(DeliveryAgent $agent, array $zones): void
    {
        $agent->zones()->delete();

        foreach (collect($zones)->unique(fn ($z) => $z['district'].'|'.$z['upazila']) as $zone) {
            (new AgentZone)->forceFill(['delivery_agent_id' => $agent->getKey(), 'district' => $zone['district'], 'upazila' => $zone['upazila'], 'unions' => array_values($zone['unions'])])->save();
        }
    }

    /** @param Closure(DeliveryAgent): mixed $do */
    private static function under(DeliveryAgent $agent, Closure $do): DeliveryAgent
    {
        return DB::transaction(function () use ($agent, $do) {
            $row = DeliveryAgent::query()->whereKey($agent->getKey())->lockForUpdate()->firstOrFail();
            $do($row);

            return $row->refresh()->load(['zones', 'user']);
        });
    }

    /** @param array<string, array{0: mixed, 1: mixed}> $changes */
    private static function step(DeliveryAgent $agent, string $action, string $side, ?string $userId, ?string $note = null, array $changes = []): void
    {
        $note = filled($note) ? mb_substr((string) $note, 0, 500) : null;
        (new AgentStep)->forceFill(['delivery_agent_id' => $agent->getKey(), 'action' => $action, 'side' => $side, 'note' => $note, 'user_id' => $userId, 'created_at' => now()])->save();
        Audit::record(($side === 'admin' ? 'admin' : 'commerce').'.delivery_agent.'.$action, $agent, summary: __('agents.audit.'.$action, ['number' => $agent->number], 'bn'),
            changes: $changes, meta: array_filter(['reason' => $note]), business: false);
    }

    /** DA-00001. */
    private static function nextNumber(): string
    {
        $stem = AgentSettings::get('number_prefix').'-';
        DB::select("SELECT pg_advisory_xact_lock(hashtext('delivery_agents.number'))");
        $last = DB::table('delivery_agents')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), (int) AgentSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }
}
