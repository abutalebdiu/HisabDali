<?php

namespace App\Modules\Agents\Support;

use App\Models\Business;
use App\Modules\AccountSecurity\Models\DeletionRequest;
use App\Modules\Agents\Models\AgentJob;
use App\Modules\Agents\Models\AgentSettlement;
use App\Modules\Agents\Models\AgentSettlementLine;
use App\Modules\Agents\Models\DeliveryAgent;
use App\Modules\CodRemits\Models\CodRemit;
use App\Modules\CodRemits\Models\CodRemitLine;
use App\Modules\CodRemits\Support\CarriedMoney;
use App\Modules\CodRemits\Support\CodRemitException;
use App\Modules\CodRemits\Support\CodRemits;
use App\Modules\CodRemits\Support\CodRemitSettings;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M19.07 The money between agents and sellers: the only place that writes
 * agent_settlements. HisabDali holds none of it.
 *
 *  - What an agent has in hand is what cod_records says is still carried for
 *    the jobs they delivered (CarriedMoney), never a sum of its own.
 *  - The agent says "I gave you this for these orders", less their own fees
 *    when the seller allows that; nothing is in the books until the seller
 *    writes how much came. Then CodRemits writes it, as for a courier: the
 *    fees are the charge. Less than said pays the oldest orders first, the
 *    rest stays with the agent with a reason and HisabDali sees it.
 *  - Fees not taken off are paid by the seller: an expense in their books at
 *    once, and paid for the agent when the agent says it came.
 *  - More cash than the limit, or money kept too long: no new work.
 *
 * Locks: the orders in the order of their ids, their jobs, the settlement.
 * Added by hand (batch 17).
 */
final class AgentMoney
{
    /** Where the seller's "agents may take their fee off" is kept in businesses.settings. */
    public const SET_OFF = 'agent_fee_set_off';

    // ------------------------------------------------------------ the figures

    /**
     * Buyers' money still with agents, the oldest first.
     *
     * @return Collection<int, object{job_id: string, order_id: string, business_id: string, agent_id: string, number: string, left: int, fee: int, since: CarbonImmutable, days: int, late: bool, waiting: bool}>
     */
    public static function held(?DeliveryAgent $agent = null, ?Business $business = null): Collection
    {
        $late = CodRemitSettings::lateDays('agent');
        $waiting = DB::table('agent_settlement_lines as l')->join('agent_settlements as s', 's.id', '=', 'l.agent_settlement_id')->where('s.state', AgentSettlement::WAITING)->where('l.cash_paisa', '>', 0)
            ->when($agent, fn ($q) => $q->where('s.delivery_agent_id', $agent->getKey()))->when($business, fn ($q) => $q->where('s.business_id', $business->getKey()))->pluck('l.agent_job_id')->flip();

        return DB::query()->fromSub(CarriedMoney::query($business), 'c')->join('agent_jobs as j', fn ($on) => $on->on('j.seller_order_id', '=', 'c.order_id')->where('j.state', AgentJob::DELIVERED))
            ->when($agent, fn ($q) => $q->where('j.delivery_agent_id', $agent->getKey()))
            ->select(['c.order_id', 'c.business_id', 'c.number', 'c.left', 'c.since', 'j.id as job_id', 'j.delivery_agent_id as agent_id', 'j.earned_paisa', 'j.fee_state'])->orderBy('c.since')->orderBy('c.number')->get()
            ->map(function (object $r) use ($late, $waiting) {
                $since = CarbonImmutable::parse($r->since);
                $days = (int) $since->diffInDays(now());
                $told = isset($waiting[$r->job_id]);

                // Given already and only not confirmed yet: not the agent's fault.
                return (object) [
                    'job_id' => (string) $r->job_id, 'order_id' => (string) $r->order_id, 'business_id' => (string) $r->business_id, 'agent_id' => (string) $r->agent_id, 'number' => (string) $r->number, 'left' => (int) $r->left,
                    'fee' => $r->fee_state === AgentJob::FEE_DUE ? (int) $r->earned_paisa : 0, 'since' => $since, 'days' => $days, 'late' => $days >= $late && ! $told, 'waiting' => $told,
                ];
            });
    }

    /**
     * Why this agent cannot take one more job now (lang agents.errors.more_<why>), or null.
     *
     * @param  int  $collect  paisa to take from the buyer
     */
    public static function whyNotMore(DeliveryAgent $agent, int $collect, int $milliKg = 0): ?string
    {
        $open = AgentJob::query()->withoutGlobalScope('business')->where('delivery_agent_id', $agent->getKey())->whereIn('state', AgentJob::MINE)->get(['collect_paisa']);
        $held = self::held($agent);
        $cash = (int) $held->sum('left');

        return match (true) {
            ! $agent->isActive() => 'not_active',
            // Batch 18 (M01.05): nobody takes goods or money along while the account is going to be deleted.
            DeletionRequest::query()->open()->where('user_id', $agent->user_id)->exists() => 'deleting',
            $milliKg > (int) (((array) AgentSettings::get('transports'))[$agent->transport] ?? 0) * 1000 => 'weight',
            $open->count() >= $agent->jobs_limit => 'jobs',
            $held->contains('late', true) => 'late',
            $cash > $agent->cash_limit_paisa || ($collect > 0 && $cash + (int) $open->sum('collect_paisa') + $collect > $agent->cash_limit_paisa) => 'cash',
            default => null,
        };
    }

    /** Fees this seller still owes this agent. @return Collection<int, AgentJob> */
    public static function dueFees(DeliveryAgent $agent, ?Business $business = null): Collection
    {
        return AgentJob::query()->withoutGlobalScope('business')->where('delivery_agent_id', $agent->getKey())->where('fee_state', AgentJob::FEE_DUE)
            ->when($business, fn (Builder $q) => $q->where('business_id', $business->getKey()))->with(['order', 'business'])->orderBy('over_at')->get();
    }

    public static function setOff(Business $business): bool
    {
        return (bool) (((array) $business->settings)[self::SET_OFF] ?? false);
    }

    public static function saveSetOff(Business $business, bool $on): void
    {
        DB::transaction(function () use ($business, $on) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $was = self::setOff($row);
            $row->forceFill(['settings' => array_replace((array) $row->settings, [self::SET_OFF => $on])])->save();
            Audit::record('commerce.seller.agent_money.set_off', $row, summary: __('agent_money.audit.set_off_'.($on ? 'on' : 'off'), [], 'bn'), changes: ['set_off' => [$was, $on]], business: $row);
        });
    }

    // ------------------------------------------------- the agent gives cash

    /**
     * "I gave the seller the money of these orders."
     *
     * @param  list<string>  $jobIds  whose cash it is
     * @param  list<string>  $feeJobIds  whose fees were taken off it
     * @param  array{way: string, reference: ?string, paid_on: string}  $data
     *
     * @throws AgentException
     */
    public static function handOver(DeliveryAgent $agent, Business $business, array $jobIds, array $feeJobIds, array $data, ?string $userId, string $side = 'agent'): AgentSettlement
    {
        return DB::transaction(function () use ($agent, $business, $jobIds, $feeJobIds, $data, $userId, $side) {
            $jobs = self::lockJobs($agent, $business, [...$jobIds, ...$feeJobIds]);
            $held = self::held($agent, $business)->where('waiting', false)->keyBy('job_id');
            $lines = [];

            foreach (array_unique($jobIds) as $id) {
                if (! isset($jobs[$id], $held[$id])) {
                    throw new AgentException('order_gone', [], 'jobs');
                }

                $lines[$id] = ['cash' => $held[$id]->left, 'fee' => 0];
            }

            if ($lines === []) {
                throw new AgentException('pick_orders', [], 'jobs');
            }

            if ($feeJobIds !== [] && $side === 'agent' && ! self::setOff($business)) {
                throw new AgentException('no_set_off', [], 'fees');
            }

            foreach (array_unique($feeJobIds) as $id) {
                if (($jobs[$id] ?? null)?->fee_state !== AgentJob::FEE_DUE) {
                    throw new AgentException('fee_gone', [], 'fees');
                }

                $lines[$id] = ['cash' => $lines[$id]['cash'] ?? 0, 'fee' => $jobs[$id]->earned_paisa];
            }

            $row = self::make($agent, $business, AgentSettlement::CASH, $lines, $data, $userId, $side);
            self::audit($row, 'handed');
            $side === 'seller' || DB::afterCommit(fn () => AgentNotices::money($row, 'seller', 'cash_said', ['amount' => Money::show($row->said_paisa)]));

            return $row;
        });
    }

    /** The one who wrote it takes it back before the other answered. Fees the seller wrote as paid leave their books again. */
    public static function withdraw(AgentSettlement $settlement, string $side, ?string $userId): AgentSettlement
    {
        return self::under($settlement, function (AgentSettlement $row) use ($side, $userId) {
            if ($row->made_side !== $side) {
                throw new AgentException('settlement_state', ['state' => $row->stateLabel()]);
            }

            self::undo($row, AgentSettlement::WITHDRAWN, (string) __('agent_money.books.withdrawn', ['number' => $row->number], 'bn'), $userId);
            self::audit($row, 'withdrawn');
        });
    }

    /**
     * The seller has the money: through CodRemits into the books.
     *
     * @param  int  $came  paisa that really came; not more than said
     * @param  string|null  $feeCategoryId  heading for the fees; needed when there are any
     *
     * @throws AgentException|CodRemitException
     */
    public static function confirm(Business $business, AgentSettlement $settlement, string $accountId, int $came, ?string $feeCategoryId, ?string $reason, ?string $userId): AgentSettlement
    {
        return self::under($settlement, function (AgentSettlement $row, Collection $jobs) use ($business, $accountId, $came, $feeCategoryId, $reason, $userId) {
            if ($row->kind !== AgentSettlement::CASH || (string) $row->business_id !== (string) $business->getKey()) {
                throw new AgentException('settlement_state', ['state' => $row->stateLabel()]);
            }

            if ($came > $row->said_paisa) {
                throw new AgentException('came_more', ['said' => Money::show($row->said_paisa)], 'came');
            }

            if ($came < $row->said_paisa && blank($reason)) {
                throw new AgentException('why_less', [], 'reason');
            }

            if ($row->fee_paisa > 0 && $feeCategoryId === null) {
                throw new AgentException('fee_heading', [], 'fee_category_id');
            }

            $agent = $row->agent()->firstOrFail();
            $held = self::held($agent, $business)->keyBy('job_id');
            $lines = $row->lines()->get();
            // The oldest money first; what is missing is of the newest orders.
            $cash = $lines->where('cash_paisa', '>', 0)->sortBy(fn (AgentSettlementLine $l) => ($held[(string) $l->agent_job_id] ?? null)?->since?->getTimestamp() ?? 0)->values();

            foreach ($cash as $line) {
                if (($held[(string) $line->agent_job_id] ?? null)?->left !== $line->cash_paisa) {
                    throw new AgentException('order_changed', ['number' => (string) $jobs[(string) $line->agent_job_id]->order?->number]);
                }
            }

            $orderIds = $cash->map(fn (AgentSettlementLine $l) => (string) $jobs[(string) $l->agent_job_id]->seller_order_id);
            // An order somebody else carried first keeps the name it was handed over with.
            $remit = CodRemits::create($business, [
                'carrier_kind' => 'agent', 'holder_name' => $jobs[(string) $cash[0]->agent_job_id]->order?->carrier_name, 'remitted_on' => $row->paid_on->toDateString(), 'account_id' => $accountId, 'reference' => $row->reference,
            ], $orderIds->all(), $userId);
            $byOrder = $remit->lines()->get()->keyBy(fn (CodRemitLine $l) => (string) $l->seller_order_id);
            $left = $came + $row->fee_paisa;
            $typed = [];

            foreach ($cash as $i => $line) {
                $given = min($left, $line->cash_paisa);
                $left -= $given;
                $typed[(string) $byOrder[$orderIds[$i]]->getKey()] = [
                    'handed_paisa' => $given, 'charge_paisa' => $line->fee_paisa, 'reason' => $given === $line->cash_paisa ? null : ($given === 0 ? 'not_given' : 'short'), 'note' => $given === $line->cash_paisa ? null : mb_substr((string) $reason, 0, 200),
                ];
            }

            $remit = CodRemits::update($business, $remit, [
                'came_paisa' => $came, 'charge_category_id' => $feeCategoryId, 'other_charge_paisa' => (int) $lines->where('cash_paisa', 0)->sum('fee_paisa'), 'note' => (string) __('agent_money.books.remit', ['number' => $row->number], 'bn'),
            ], $typed, [], [], $userId);
            CodRemits::confirm($business, $remit, $userId);

            self::setFees($jobs, $lines, AgentJob::FEE_PAID);
            $row->forceFill(['state' => AgentSettlement::CONFIRMED, 'came_paisa' => $came, 'cod_remit_id' => $remit->getKey(), 'answered_by' => $userId, 'answered_at' => now(), 'reason' => $came < $row->said_paisa ? $reason : null])->save();
            self::audit($row, 'confirmed', ['came_paisa' => $came, 'short_paisa' => $row->shortPaisa()]);
            $short = $row->shortPaisa() > 0;
            DB::afterCommit(function () use ($row, $agent, $short, $reason) {
                AgentNotices::money($row, 'agent', $short ? 'cash_short' : 'cash_got', ['amount' => Money::show((int) $row->came_paisa), 'short' => Money::show($row->shortPaisa()), 'why' => (string) $reason]);
                $short && AgentNotices::support($agent, 'short', $row->number, ['number' => (string) $row->number, 'short' => Money::show($row->shortPaisa())]);
            });
        });
    }

    /** The seller writes money the agent brought although the agent wrote nothing: both steps at once. */
    public static function receive(Business $business, DeliveryAgent $agent, array $jobIds, array $feeJobIds, array $data, string $accountId, int $came, ?string $feeCategoryId, ?string $reason, ?string $userId): AgentSettlement
    {
        return DB::transaction(fn () => self::confirm($business, self::handOver($agent, $business, $jobIds, $feeJobIds, $data, $userId, 'seller'), $accountId, $came, $feeCategoryId, $reason, $userId));
    }

    /** "No money came": nothing changes hands, the agent and HisabDali hear why. */
    public static function refuse(Business $business, AgentSettlement $settlement, string $reason, ?string $userId): AgentSettlement
    {
        return self::under($settlement, function (AgentSettlement $row) use ($business, $reason, $userId) {
            if ($row->kind !== AgentSettlement::CASH || (string) $row->business_id !== (string) $business->getKey()) {
                throw new AgentException('settlement_state', ['state' => $row->stateLabel()]);
            }

            self::undo($row, AgentSettlement::REFUSED, $reason, $userId);
            self::audit($row, 'refused', ['reason' => $reason]);
            DB::afterCommit(function () use ($row, $reason) {
                AgentNotices::money($row, 'agent', 'cash_refused', ['amount' => Money::show($row->said_paisa), 'why' => $reason]);
                AgentNotices::support($row->agent()->first(), 'refused_cash', $row->number, ['number' => (string) $row->number, 'why' => $reason]);
            });
        });
    }

    // ------------------------------------------------- the seller pays fees

    /**
     * The seller gave the agent these fees: an expense at once, and paid when the agent says it came.
     *
     * @param  list<string>  $jobIds
     * @param  array{way: string, reference: ?string, paid_on: string}  $data
     */
    public static function payFees(Business $business, DeliveryAgent $agent, array $jobIds, array $data, string $accountId, string $categoryId, ?string $userId): AgentSettlement
    {
        return DB::transaction(function () use ($business, $agent, $jobIds, $data, $accountId, $categoryId, $userId) {
            $jobs = self::lockJobs($agent, $business, $jobIds);
            $lines = [];

            foreach (array_unique($jobIds) as $id) {
                if (($jobs[$id] ?? null)?->fee_state !== AgentJob::FEE_DUE) {
                    throw new AgentException('fee_gone', [], 'fees');
                }

                $lines[$id] = ['cash' => 0, 'fee' => $jobs[$id]->earned_paisa];
            }

            if ($lines === []) {
                throw new AgentException('pick_fees', [], 'fees');
            }

            $row = self::make($agent, $business, AgentSettlement::FEE, $lines, $data, $userId, 'seller');
            $text = (string) __('agent_money.books.fee', ['number' => $row->number, 'agent' => $agent->carrierName()], 'bn');
            $row->forceFill(['voucher_id' => CategoryVouchers::record($business, 'expense', [
                'voucher_date' => $row->paid_on->toDateString(), 'receipt_no' => $row->reference, 'notes' => $text,
                'lines' => [['account_id' => $categoryId, 'amount_paisa' => $row->fee_paisa, 'description' => $text]], 'payments' => [['account_id' => $accountId, 'amount_paisa' => $row->fee_paisa]],
            ], $userId)->getKey()])->save();
            self::audit($row, 'fees_paid');
            DB::afterCommit(fn () => AgentNotices::money($row, 'agent', 'fees_said', ['amount' => Money::show($row->fee_paisa)]));

            return $row->refresh();
        });
    }

    /** The agent has the fees, or says they never came: then the expense is taken back and the fees are due again. */
    public static function answerFees(DeliveryAgent $agent, AgentSettlement $settlement, bool $got, ?string $reason, ?string $userId): AgentSettlement
    {
        return self::under($settlement, function (AgentSettlement $row, Collection $jobs) use ($agent, $got, $reason, $userId) {
            if ($row->kind !== AgentSettlement::FEE || (string) $row->delivery_agent_id !== (string) $agent->getKey()) {
                throw new AgentException('settlement_state', ['state' => $row->stateLabel()]);
            }

            if ($got) {
                self::setFees($jobs, $row->lines()->get(), AgentJob::FEE_PAID);
                $row->forceFill(['state' => AgentSettlement::CONFIRMED, 'came_paisa' => $row->said_paisa, 'answered_by' => $userId, 'answered_at' => now()])->save();
            } else {
                self::undo($row, AgentSettlement::REFUSED, (string) $reason, $userId);
            }

            self::audit($row, $got ? 'fees_got' : 'fees_not_got', array_filter(['reason' => $reason]));
            DB::afterCommit(fn () => AgentNotices::money($row, 'seller', $got ? 'fees_got' : 'fees_not_got', ['amount' => Money::show($row->fee_paisa), 'why' => (string) $reason]));
        });
    }

    // ------------------------------------------------- called by CodRemits

    /** The seller took a confirmed handing over out of the books: its fees are due again. Inside CodRemits::takeBack(), its orders and the remit locked. */
    public static function remitTakenBack(CodRemit $remit, string $why): void
    {
        $row = $remit->carrier_kind !== 'agent' ? null : AgentSettlement::query()->withoutGlobalScope('business')->where('cod_remit_id', $remit->getKey())->where('state', AgentSettlement::CONFIRMED)->first();

        if ($row === null) {
            return;
        }

        $lines = $row->lines()->get();
        $jobs = AgentJob::query()->withoutGlobalScope('business')->whereKey($lines->pluck('agent_job_id')->all())->orderBy('id')->lockForUpdate()->get()->keyBy(fn (AgentJob $j) => (string) $j->getKey());
        $row = AgentSettlement::query()->withoutGlobalScope('business')->whereKey($row->getKey())->lockForUpdate()->firstOrFail();
        self::setFees($jobs, $lines, AgentJob::FEE_DUE);
        $row->forceFill(['state' => AgentSettlement::TAKEN_BACK, 'reason' => mb_substr($why, 0, 300)])->save();
        self::audit($row, 'taken_back', ['reason' => $why]);
        DB::afterCommit(fn () => AgentNotices::money($row, 'agent', 'cash_taken_back', ['why' => $why]));
    }

    /** Every day: whoever has to confirm money is reminded once (routes/console.php). */
    public static function remind(): int
    {
        if (! Schema::hasTable('agent_settlements')) {
            return 0;
        }

        $rows = AgentSettlement::query()->withoutGlobalScope('business')->where('state', AgentSettlement::WAITING)->whereNull('reminded_at')
            ->where('created_at', '<=', now()->subDays((int) AgentSettings::get('confirm_days')))->orderBy('created_at')->limit((int) AgentSettings::get('batch'))->get();

        foreach ($rows as $row) {
            $row->forceFill(['reminded_at' => now()])->save();
            AgentNotices::money($row, $row->kind === AgentSettlement::CASH ? 'seller' : 'agent', 'remind_'.$row->kind, ['amount' => Money::show($row->said_paisa), 'days' => Display::number((int) AgentSettings::get('confirm_days'))]);
        }

        return $rows->count();
    }

    // -------------------------------------------------------------- inside

    /** @param array<string, array{cash: int, fee: int}> $lines job id => paisa */
    private static function make(DeliveryAgent $agent, Business $business, string $kind, array $lines, array $data, ?string $userId, string $side): AgentSettlement
    {
        $max = (int) AgentSettings::get('max_lines');

        if (count($lines) > $max) {
            throw new AgentException('too_many', ['max' => Display::number($max)], 'jobs');
        }

        $cash = array_sum(array_column($lines, 'cash'));
        $fee = array_sum(array_column($lines, 'fee'));

        if ($kind === AgentSettlement::CASH && $fee > $cash) {
            throw new AgentException('fee_over_cash', [], 'fees');
        }

        $row = new AgentSettlement;
        $row->forceFill([
            'business_id' => $business->getKey(), 'delivery_agent_id' => $agent->getKey(), 'number' => self::nextNumber(), 'kind' => $kind, 'cash_paisa' => $cash, 'fee_paisa' => $fee,
            'said_paisa' => $kind === AgentSettlement::CASH ? $cash - $fee : $fee, 'way' => $data['way'], 'reference' => ($data['reference'] ?? null) ?: null, 'paid_on' => $data['paid_on'], 'made_side' => $side, 'made_by' => $userId,
        ])->save();

        foreach ($lines as $id => $line) {
            (new AgentSettlementLine)->forceFill(['business_id' => $business->getKey(), 'agent_settlement_id' => $row->getKey(), 'agent_job_id' => $id, 'cash_paisa' => $line['cash'], 'fee_paisa' => $line['fee']])->save();
        }

        AgentJob::query()->withoutGlobalScope('business')->whereKey(array_keys(array_filter($lines, fn ($l) => $l['fee'] > 0)))->update(['fee_state' => AgentJob::FEE_WAITING, 'updated_at' => now()]);

        return $row->refresh();
    }

    /** Over without money: fees are due again, an expense already written is reversed. */
    private static function undo(AgentSettlement $row, string $state, string $reason, ?string $userId): void
    {
        $voucher = $row->voucher;
        $voucher === null || $voucher->isReversed() || Vouchers::reverse($voucher, (string) __('agent_money.books.back', ['number' => $row->number, 'why' => $reason], 'bn'), $userId);
        AgentJob::query()->withoutGlobalScope('business')->whereKey($row->lines()->where('fee_paisa', '>', 0)->pluck('agent_job_id')->all())->where('fee_state', AgentJob::FEE_WAITING)->update(['fee_state' => AgentJob::FEE_DUE, 'updated_at' => now()]);
        $row->forceFill(['state' => $state, 'reason' => mb_substr($reason, 0, 300), 'answered_by' => $userId, 'answered_at' => now()])->save();
    }

    /** @param Collection<string, AgentJob> $jobs @param Collection<int, AgentSettlementLine> $lines */
    private static function setFees(Collection $jobs, Collection $lines, string $state): void
    {
        foreach ($lines->where('fee_paisa', '>', 0) as $line) {
            $jobs[(string) $line->agent_job_id]->forceFill(['fee_state' => $state])->save();
        }
    }

    /** @param list<string> $ids @return Collection<string, AgentJob> */
    private static function lockJobs(DeliveryAgent $agent, Business $business, array $ids): Collection
    {
        $query = fn () => AgentJob::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('delivery_agent_id', $agent->getKey())->whereKey(array_values(array_unique($ids)))->orderBy('id');
        SellerOrder::query()->withoutGlobalScope('business')->whereKey($query()->pluck('seller_order_id')->all())->orderBy('id')->lockForUpdate()->get(['id']);

        return $query()->lockForUpdate()->get()->keyBy(fn (AgentJob $j) => (string) $j->getKey());
    }

    /**
     * One step of a settlement nobody answered yet: the orders locked first, then their jobs, then its own row.
     *
     * @param  Closure(AgentSettlement, Collection<string, AgentJob>): mixed  $do
     */
    private static function under(AgentSettlement $settlement, Closure $do): AgentSettlement
    {
        return DB::transaction(function () use ($settlement, $do) {
            $jobs = self::lockJobs($settlement->agent()->firstOrFail(), Business::query()->findOrFail($settlement->business_id), $settlement->lines()->pluck('agent_job_id')->map(strval(...))->all());
            $jobs->each(fn (AgentJob $j) => $j->load('order'));
            $row = AgentSettlement::query()->withoutGlobalScope('business')->whereKey($settlement->getKey())->lockForUpdate()->firstOrFail();

            if (! $row->isWaiting()) {
                throw new AgentException('settlement_state', ['state' => $row->stateLabel()]);
            }

            $do($row, $jobs);

            return $row->refresh();
        });
    }

    /** @param array<string, mixed> $meta */
    private static function audit(AgentSettlement $row, string $action, array $meta = []): void
    {
        Audit::record('commerce.seller.agent_money.'.$action, $row, summary: __('agent_money.audit.'.$action, ['number' => $row->number], 'bn'),
            meta: ['said_paisa' => $row->said_paisa, 'fee_paisa' => $row->fee_paisa] + $meta, business: (string) $row->business_id);
    }

    /** AM-26-000001. */
    private static function nextNumber(): string
    {
        $stem = AgentSettings::get('money_prefix').'-'.Carbon::now('Asia/Dhaka')->format('y').'-';
        DB::select("SELECT pg_advisory_xact_lock(hashtext('agent_settlements.number'))");
        $last = DB::table('agent_settlements')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), (int) AgentSettings::get('money_pad'), '0', STR_PAD_LEFT);
    }
}
