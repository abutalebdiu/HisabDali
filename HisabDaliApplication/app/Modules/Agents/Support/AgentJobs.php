<?php

namespace App\Modules\Agents\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Modules\Agents\Models\AgentJob;
use App\Modules\Agents\Models\AgentOffer;
use App\Modules\Agents\Models\AgentZone;
use App\Modules\Agents\Models\DeliveryAgent;
use App\Modules\Delivery\Support\DeliveryClasses;
use App\Modules\Delivery\Support\DeliveryTries;
use App\Modules\Delivery\Support\DoorCodes;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\Site\Upazilas;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * M19.06 An order carried by a delivery agent: the only place that writes
 * agent_jobs and agent_offers (AgentMoney moves only fee_state).
 *
 *  - The seller offers a packed order to one agent or to all who fit; the
 *    first who takes it has it. The fee is fixed at that moment.
 *  - Giving the goods is two-sided: the seller's order page shows a code, the
 *    agent types it, and only that moves the order (SellerOrders::handOver).
 *  - At the door the buyer's code (DoorCodes), or a picture and a reason.
 *    The sale is written by SellerOrders::delivered(), as when the seller
 *    presses the button; the money is then with the agent (CodRecords).
 *  - Not given: another day (DeliveryTries), after the last time or when the
 *    buyer does not want it the goods go back, and the seller writes on the
 *    order's page that they are there.
 *
 * SellerOrders calls follow() in each of its steps, under the order's lock,
 * so a job never says something else than its order, whoever pressed. Locks:
 * the order, then its job, then the agent. Added by hand (batch 17).
 */
final class AgentJobs
{
    /** The job of this order that is not over, or null. */
    public static function current(SellerOrder $order): ?AgentJob
    {
        return AgentJob::query()->withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->whereIn('state', AgentJob::OPEN)->with(['agent.user', 'agent.zones', 'offers.agent'])->first();
    }

    /** Every job of this order, the newest first. @return Collection<int, AgentJob> */
    public static function of(SellerOrder $order): Collection
    {
        return AgentJob::query()->withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->with(['agent.user', 'offers.agent'])->orderByDesc('offered_at')->orderByDesc('id')->get();
    }

    // -------------------------------------------------------- the seller

    /**
     * Agents who could carry this order now, those who bring most to an end first.
     *
     * @return array{route: ?array<string, mixed>, agents: Collection<int, object{agent: DeliveryAgent, delivered: int, returned: int, open: int, unions: list<string>}>}
     */
    public static function choices(Business $business, SellerOrder $order): array
    {
        $none = ['route' => null, 'agents' => collect()];

        if (! AgentSettings::on() || $order->state !== SellerOrder::PACKED || $order->isPickup() || ! DeliveryClasses::allowsAgent($order) || ($route = AgentZones::route($business, $order)) === null) {
            return $none;
        }

        $collect = $order->isOnline() ? 0 : (int) $order->total_paisa;
        $zone = fn (string $upazila) => AgentZone::query()->where('district', $route['district'])->whereIn('upazila', Upazilas::spellings($route['district'], $upazila))->select('delivery_agent_id');
        $agents = DeliveryAgent::query()->where('state', DeliveryAgent::ACTIVE)->where('resting', false)
            ->whereIn('id', $zone($route['from_upazila']))->whereIn('id', $zone($route['to_upazila']))
            // Nobody carries their own shop's order or the one they bought.
            ->whereNotIn('user_id', Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Membership::ACTIVE)->whereNotNull('user_id')->select('user_id'))
            ->when($order->buyer_user_id !== null, fn (Builder $q) => $q->where('user_id', '!=', $order->buyer_user_id))
            ->with(['zones', 'user'])->get()
            ->filter(fn (DeliveryAgent $a) => AgentZones::serves($a, $route) && AgentMoney::whyNotMore($a, $collect, $route['milli_kg']) === null);
        $figures = AgentFigures::of($agents->modelKeys());

        return ['route' => $route, 'agents' => $agents->map(fn (DeliveryAgent $a) => (object) ([
            'agent' => $a, 'unions' => AgentZones::onlyUnions($a, $route),
        ] + $figures[(string) $a->getKey()]))->sortByDesc(fn ($r) => [$r->delivered - 2 * $r->returned, -$r->open])->values()];
    }

    /** @param string|null $agentId null = all who fit @throws AgentException */
    public static function offer(Business $business, SellerOrder $order, ?string $agentId, ?string $userId): AgentJob
    {
        return DB::transaction(function () use ($business, $order, $agentId, $userId) {
            $row = self::lockOrder($order->getKey(), $business);

            if (self::current($row) !== null) {
                throw new AgentException('open_job');
            }

            ['route' => $route, 'agents' => $agents] = self::choices($business, $row);
            $chosen = $agentId === null ? $agents : $agents->filter(fn ($r) => (string) $r->agent->getKey() === $agentId);

            if ($chosen->isEmpty()) {
                throw new AgentException($agentId === null ? 'nobody' : 'not_free', [], 'agent_id');
            }

            $job = new AgentJob;
            $job->forceFill([
                'business_id' => $business->getKey(), 'seller_order_id' => $row->getKey(), 'district' => $route['district'], 'from_upazila' => $route['from_upazila'], 'to_upazila' => $route['to_upazila'],
                'to_union' => $route['to_union'], 'tier' => $route['tier'], 'milli_kg' => $route['milli_kg'], 'collect_paisa' => $row->isOnline() ? 0 : (int) $row->total_paisa,
                'fee_paisa' => $route['fee_paisa'], 'back_percent' => (int) AgentSettings::get('back_percent'),
                'offered_at' => now(), 'offer_until' => now()->addHours((int) AgentSettings::get('offer_hours')), 'created_by' => $userId,
            ])->save();

            foreach ($chosen as $r) {
                (new AgentOffer)->forceFill(['agent_job_id' => $job->getKey(), 'delivery_agent_id' => $r->agent->getKey()])->save();
            }

            self::audit($job, 'offered', ['fee_paisa' => $job->fee_paisa, 'agents' => $chosen->map(fn ($r) => $r->agent->number)->implode(', ')]);
            DB::afterCommit(fn () => $chosen->each(fn ($r) => AgentNotices::job($job, $r->agent, 'offered')));

            return $job->refresh();
        });
    }

    /** The seller changed their mind before the goods left. */
    public static function withdraw(Business $business, SellerOrder $order, ?string $userId): void
    {
        DB::transaction(function () use ($business, $order) {
            $job = self::lockJob(self::lockOrder($order->getKey(), $business));

            if ($job === null || ! in_array($job->state, [AgentJob::OFFERED, AgentJob::TAKEN], true)) {
                throw new AgentException('job_state');
            }

            self::end($job, AgentJob::WITHDRAWN);
            self::audit($job, 'withdrawn');
        });
    }

    /** Another code for giving the goods: the old one was typed wrong too often. */
    public static function newCode(Business $business, SellerOrder $order): void
    {
        DB::transaction(function () use ($business, $order) {
            $job = self::lockJob(self::lockOrder($order->getKey(), $business));

            if ($job?->state !== AgentJob::TAKEN) {
                throw new AgentException('job_state');
            }

            $job->forceFill(['fetch_code' => self::code(), 'wrong_tries' => 0])->save();
        });
    }

    // --------------------------------------------------------- the agent

    /** Offers this agent can still answer. @return Collection<int, AgentJob> */
    public static function offersFor(DeliveryAgent $agent): Collection
    {
        return ! $agent->isActive() ? collect() : AgentJob::query()->withoutGlobalScope('business')->where('state', AgentJob::OFFERED)->where('offer_until', '>', now())
            ->whereHas('offers', fn (Builder $q) => $q->where('delivery_agent_id', $agent->getKey())->where('state', AgentOffer::ASKED))->with(['order', 'business'])->orderBy('offer_until')->get();
    }

    /** A job this agent has, had, or is asked for; else null. */
    public static function find(DeliveryAgent $agent, string $jobId): ?AgentJob
    {
        return AgentJob::query()->withoutGlobalScope('business')->whereKey($jobId)
            ->where(fn (Builder $q) => $q->where('delivery_agent_id', $agent->getKey())->orWhere(fn (Builder $w) => $w->where('state', AgentJob::OFFERED)
                ->whereHas('offers', fn (Builder $o) => $o->where('delivery_agent_id', $agent->getKey())->where('state', AgentOffer::ASKED))))
            ->with(['order.lines', 'business'])->first();
    }

    /** First come, first served. */
    public static function take(DeliveryAgent $agent, AgentJob $job): AgentJob
    {
        return self::under($agent, $job, [AgentJob::OFFERED], function (AgentJob $row) use ($agent) {
            // One agent answering two offers at once is counted once after the other.
            $me = DeliveryAgent::query()->whereKey($agent->getKey())->lockForUpdate()->firstOrFail();
            $offer = $row->offers()->where('delivery_agent_id', $agent->getKey())->where('state', AgentOffer::ASKED)->first();

            if ($offer === null || $row->offer_until->isPast() || ! AgentSettings::on()) {
                throw new AgentException('offer_over');
            }

            if (($why = AgentMoney::whyNotMore($me, $row->collect_paisa, $row->milli_kg)) !== null) {
                throw new AgentException('more_'.$why);
            }

            $offer->forceFill(['state' => AgentOffer::TAKEN, 'answered_at' => now()])->save();
            $others = $row->offers()->where('state', AgentOffer::ASKED)->with('agent')->get();
            $row->offers()->where('state', AgentOffer::ASKED)->update(['state' => AgentOffer::MISSED]);
            $row->forceFill([
                'state' => AgentJob::TAKEN, 'delivery_agent_id' => $me->getKey(), 'taken_at' => now(), 'fetch_by' => now()->addHours((int) AgentSettings::get('fetch_hours')), 'fetch_code' => self::code(),
            ])->save();
            self::audit($row, 'taken');
            DB::afterCommit(function () use ($row, $others) {
                AgentNotices::seller($row, 'taken');
                $others->each(fn (AgentOffer $o) => AgentNotices::job($row, $o->agent, 'missed'));
            });
        });
    }

    public static function refuse(DeliveryAgent $agent, AgentJob $job, ?string $reason): void
    {
        self::under($agent, $job, [AgentJob::OFFERED], function (AgentJob $row) use ($agent, $reason) {
            $done = $row->offers()->where('delivery_agent_id', $agent->getKey())->where('state', AgentOffer::ASKED)
                ->update(['state' => AgentOffer::NO, 'reason' => filled($reason) ? mb_substr((string) $reason, 0, 200) : null, 'answered_at' => now()]);

            if ($done < 1) {
                throw new AgentException('offer_over');
            }

            if (! $row->offers()->where('state', AgentOffer::ASKED)->exists()) {
                self::end($row, AgentJob::REFUSED);
                self::audit($row, 'refused');
                DB::afterCommit(fn () => AgentNotices::seller($row, 'refused'));
            }
        });
    }

    /** The agent cannot fetch it after all. */
    public static function giveUp(DeliveryAgent $agent, AgentJob $job, string $reason): void
    {
        self::under($agent, $job, [AgentJob::TAKEN], function (AgentJob $row) use ($reason) {
            self::end($row, AgentJob::GIVEN_UP, $reason);
            self::audit($row, 'given_up', ['reason' => $reason]);
            DB::afterCommit(fn () => AgentNotices::seller($row, 'given_up', ['why' => $reason]));
        });
    }

    /**
     * The seller gave the goods and said the code: the order is on its way.
     *
     * @throws AgentException|SellerOrderException
     */
    public static function fetched(DeliveryAgent $agent, AgentJob $job, string $code, ?string $userId): AgentJob
    {
        $code = (string) preg_replace('/\D/', '', (string) BanglaInput::digits($code));
        // A wrong code counts for good although the step does not happen.
        $right = self::under($agent, $job, [AgentJob::TAKEN], function (AgentJob $row) use ($code) {
            if ($row->wrong_tries < (int) AgentSettings::get('code_tries') && ! hash_equals((string) $row->fetch_code, $code)) {
                $row->forceFill(['wrong_tries' => $row->wrong_tries + 1])->save();
            }
        });

        if ($right->wrong_tries >= (int) AgentSettings::get('code_tries')) {
            throw new AgentException('fetch_locked', [], 'code');
        }

        if (! hash_equals((string) $right->fetch_code, $code)) {
            throw new AgentException('fetch_wrong', [], 'code');
        }

        return self::under($agent, $job, [AgentJob::TAKEN], function (AgentJob $row, SellerOrder $order) use ($agent, $userId) {
            // follow() moves the job.
            SellerOrders::handOver($order->business, $order, ['carrier_kind' => 'agent', 'carrier_name' => $agent->carrierName(), 'carrier_mobile' => $agent->user?->mobile], $userId);
        });
    }

    /**
     * The buyer has the goods; what they paid is with the agent.
     *
     * @param  array{code: ?string, why: ?string}  $proof  the buyer's code, or why without it
     * @param  UploadedFile|null  $photo  the goods at the door; needed without a code
     *
     * @throws AgentException|SellerOrderException
     */
    public static function deliver(DeliveryAgent $agent, AgentJob $job, array $proof, ?UploadedFile $photo, ?string $userId): AgentJob
    {
        $order = SellerOrder::query()->withoutGlobalScope('business')->findOrFail($job->seller_order_id);
        $byCode = DoorCodes::needed($order) && filled($proof['code'] ?? null);

        // Outside the transaction, so that a wrong code is counted for good.
        DoorCodes::check($order, $proof, $userId);

        if (! $byCode && $photo === null) {
            throw new AgentException('photo_needed', [], 'photo');
        }

        $path = $byCode || $photo === null ? null : AgentPapers::store($photo, 'platform/agent_jobs/'.now()->format('Y/m'));

        try {
            return self::under($agent, $job, [AgentJob::WITH_AGENT, AgentJob::RETURNING], function (AgentJob $row, SellerOrder $order) use ($proof, $path, $userId) {
                $row->forceFill(['proof_path' => $path])->save();
                SellerOrders::delivered($order->business, $order, null, $userId, ['proof' => $proof, 'holder' => 'carrier']);
                DB::afterCommit(fn () => AgentNotices::seller($row, 'delivered'));
            });
        } catch (Throwable $e) {
            AgentPapers::remove($path);
            throw $e;
        }
    }

    /** Nobody took the goods today; after the last time they go back. @throws SellerOrderException */
    public static function notGiven(DeliveryAgent $agent, AgentJob $job, string $reason, ?string $note, ?string $nextOn, ?string $userId): AgentJob
    {
        return self::under($agent, $job, [AgentJob::WITH_AGENT], function (AgentJob $row, SellerOrder $order) use ($reason, $note, $nextOn, $userId) {
            $last = DeliveryTries::left($order) === 1;
            DeliveryTries::record($order->business, $order, $reason, $note, $nextOn, $userId);

            if ($last) {
                self::turn($row, 'away', $note);
            }
        });
    }

    /** The buyer does not want it, or it cannot be given at all. @param string $kind buyer or away */
    public static function bringBack(DeliveryAgent $agent, AgentJob $job, string $kind, string $reason): AgentJob
    {
        return self::under($agent, $job, [AgentJob::WITH_AGENT], fn (AgentJob $row) => self::turn($row, $kind, $reason));
    }

    // ------------------------------------------------ called by SellerOrders

    /**
     * The order made a step: its job goes with it. Inside the step's own
     * transaction, with the order's row locked and already in its new state.
     */
    public static function follow(SellerOrder $order): void
    {
        $job = self::lockJob($order);

        if ($job === null) {
            return;
        }

        if ($order->state === SellerOrder::HANDED_OVER) {
            // Another way was chosen while the agent was asked or had not come yet.
            if ($order->carrier_kind !== 'agent' || $job->state !== AgentJob::TAKEN) {
                self::end($job, AgentJob::WITHDRAWN);

                return;
            }

            $job->forceFill(['state' => AgentJob::WITH_AGENT, 'left_at' => now(), 'fetch_code' => null])->save();
            self::audit($job, 'fetched');

            return;
        }

        if ($order->state === SellerOrder::DELIVERED || $order->state === SellerOrder::CAME_BACK) {
            $delivered = $order->state === SellerOrder::DELIVERED;
            // The buyer may have taken less than was sent; a fee in whole taka.
            $earned = $delivered ? $job->fee_paisa : intdiv($job->fee_paisa * $job->back_percent, 10000) * 100;
            $job->forceFill([
                'collect_paisa' => $order->isOnline() || ! $delivered ? 0 : (int) $order->total_paisa, 'earned_paisa' => $earned, 'fee_state' => $earned > 0 ? AgentJob::FEE_DUE : AgentJob::FEE_NONE,
            ]);
            self::end($job, $delivered ? AgentJob::DELIVERED : AgentJob::RETURNED, $delivered ? null : $order->close_reason, tell: ! $delivered);
            self::audit($job, $delivered ? 'delivered' : 'returned', ['earned_paisa' => $earned]);

            return;
        }

        if ($order->isLost()) {
            self::end($job, AgentJob::WITHDRAWN, $order->close_reason);

            return;
        }

        // Another weight or price was agreed after packing (M17.08): what the agent takes from the buyer follows, the fee stays.
        if (! $order->isOnline() && $job->collect_paisa !== (int) $order->total_paisa) {
            $job->forceFill(['collect_paisa' => (int) $order->total_paisa])->save();
        }
    }

    // --------------------------------------------------------- the time limits

    /**
     * Every ten minutes (routes/console.php): offers nobody answered and jobs not fetched in time are taken back.
     *
     * @return array{offers: int, fetches: int}
     */
    public static function run(): array
    {
        if (! Schema::hasTable('agent_jobs')) {
            return ['offers' => 0, 'fetches' => 0];
        }

        return [
            'offers' => self::each(fn (Builder $q) => $q->where('state', AgentJob::OFFERED)->where('offer_until', '<=', now()), 'no_answer'),
            'fetches' => self::each(fn (Builder $q) => $q->where('state', AgentJob::TAKEN)->where('fetch_by', '<=', now()), 'not_fetched'),
        ];
    }

    // -------------------------------------------------------------- inside

    /** @param Closure(Builder): Builder $which */
    private static function each(Closure $which, string $key): int
    {
        $done = 0;

        foreach ($which(AgentJob::query()->withoutGlobalScope('business'))->orderBy('offered_at')->limit((int) AgentSettings::get('batch'))->get(['id', 'seller_order_id']) as $found) {
            try {
                $done += DB::transaction(function () use ($which, $found, $key) {
                    self::lockOrder((string) $found->seller_order_id);
                    $job = $which(AgentJob::query()->withoutGlobalScope('business'))->whereKey($found->getKey())->lockForUpdate()->first();

                    if ($job === null) {
                        return 0;
                    }

                    self::end($job, AgentJob::LATE, tell: $key === 'not_fetched');
                    self::audit($job, $key);
                    DB::afterCommit(fn () => AgentNotices::seller($job, $key));

                    return 1;
                });
            } catch (Throwable $e) {
                Log::warning('agent_jobs.late failed', ['job' => (string) $found->getKey(), 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    /** On the way back to the seller. */
    private static function turn(AgentJob $job, string $kind, ?string $why): void
    {
        $why = filled($why) ? mb_substr((string) $why, 0, 300) : null;
        $job->forceFill(['state' => AgentJob::RETURNING, 'turned_at' => now(), 'back_kind' => $kind, 'over_why' => $why])->save();
        self::audit($job, 'turned', ['kind' => $kind, 'reason' => $why]);
        DB::afterCommit(fn () => AgentNotices::seller($job, 'turned', ['why' => $why ?? (string) __('seller_order.came_back_kinds.'.$kind)]));
    }

    /** @param bool $tell the agents who had or were asked for it hear that it is over */
    private static function end(AgentJob $job, string $state, ?string $why = null, bool $tell = true): void
    {
        $agents = $job->delivery_agent_id !== null ? collect([$job->agent()->first()]) : ($state === AgentJob::WITHDRAWN ? $job->offers()->where('state', AgentOffer::ASKED)->with('agent')->get()->pluck('agent') : collect());
        $job->forceFill(['state' => $state, 'over_at' => now(), 'over_why' => filled($why) ? mb_substr((string) $why, 0, 300) : $job->over_why, 'fetch_code' => null])->save();
        $job->offers()->where('state', AgentOffer::ASKED)->update(['state' => AgentOffer::MISSED]);

        if ($tell && in_array($state, [AgentJob::WITHDRAWN, AgentJob::LATE, AgentJob::RETURNED], true)) {
            DB::afterCommit(fn () => $agents->filter()->each(fn (DeliveryAgent $a) => AgentNotices::job($job, $a, $state)));
        }
    }

    /**
     * One step of the agent: the order's row locked first, then the job, and only when it is this agent's (or offered to them).
     *
     * @param  list<string>  $from
     * @param  Closure(AgentJob, SellerOrder): mixed  $do
     */
    private static function under(DeliveryAgent $agent, AgentJob $job, array $from, Closure $do): AgentJob
    {
        return DB::transaction(function () use ($agent, $job, $from, $do) {
            $order = self::lockOrder((string) $job->seller_order_id);
            $row = AgentJob::query()->withoutGlobalScope('business')->whereKey($job->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($row->state, $from, true) || ($row->state !== AgentJob::OFFERED && (string) $row->delivery_agent_id !== (string) $agent->getKey())) {
                throw new AgentException($job->state === AgentJob::OFFERED ? 'offer_over' : 'job_state');
            }

            $do($row, $order->loadMissing('business'));

            return $row->refresh();
        });
    }

    private static function lockOrder(string $id, ?Business $business = null): SellerOrder
    {
        return SellerOrder::query()->withoutGlobalScope('business')->when($business, fn (Builder $q) => $q->where('business_id', $business->getKey()))->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    private static function lockJob(SellerOrder $order): ?AgentJob
    {
        return AgentJob::query()->withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->whereIn('state', AgentJob::OPEN)->lockForUpdate()->first();
    }

    private static function code(): string
    {
        $length = (int) AgentSettings::get('code_length');

        return str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
    }

    /** @param array<string, mixed> $meta */
    private static function audit(AgentJob $job, string $action, array $meta = []): void
    {
        $agent = $job->delivery_agent_id === null ? null : DeliveryAgent::query()->whereKey($job->delivery_agent_id)->value('number');
        Audit::record('commerce.seller.agent_job.'.$action, $job, summary: __('agent_jobs.audit.'.$action, ['number' => $job->order?->number], 'bn'),
            meta: array_filter(['agent' => $agent] + $meta, fn ($v) => $v !== null && $v !== ''), business: (string) $job->business_id);
    }

    /** "১২.৫ কেজি", or nothing when the weight is not known. */
    public static function kgText(int $milliKg): string
    {
        return $milliKg < 1 ? '' : (string) __('agent_jobs.kg', ['kg' => Display::quantity(number_format($milliKg / 1000, 3, '.', ''))]);
    }
}
