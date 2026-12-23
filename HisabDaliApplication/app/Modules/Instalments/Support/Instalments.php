<?php

namespace App\Modules\Instalments\Support;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Operation;
use App\Models\Schedule;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Instalments\Models\InstalmentChange;
use App\Modules\Instalments\Models\InstalmentPlan;
use App\Modules\Instalments\Models\InstalmentRow;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Operations\Support\OperationCodes;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyRole;
use App\Modules\Parties\Support\PartyRoles;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M13.10 Things bought in instalments: the only writer of instalment_plans,
 * instalment_rows and instalment_changes. Money moves only as vouchers:
 *
 *     $plan = Instalments::create($business, [... terms ...], $userId);         // AP: Dr the asset / Cr money paid down, Cr 2120
 *     Instalments::pay($plan, ['voucher_date' => …, 'account_id' => …, 'amount_paisa' => …], $userId);   // AI: Dr 2120, Dr 5210 / Cr money
 *     Instalments::settle($plan, …);     // all of it early, with a rebate on interest that is not due yet
 *     Instalments::change($plan, …);     // new days or sums for what is left; what is owed without interest stays
 *     Instalments::cancel($plan, …);     // only while nothing but the purchase is written
 *
 * Every step locks the plan row first, so two people who press at once see
 * each other's money. As a VoucherKeeper it is asked before one of its
 * vouchers is reversed anywhere and told afterwards, so the plan follows also
 * when somebody reverses from the page of the voucher. Added by hand (batch 21).
 */
final class Instalments implements VoucherKeeper
{
    // ------------------------------------------------------------------ new

    /**
     * What a plan comes to, before anything is written: the instalments, the
     * interest and how much more it is than the cash price.
     *
     * @param  array<string, mixed>  $data  price_paisa, down_paisa, charge_paisa or instalment_paisa, freq, every, count, first_due_on
     * @return array{financed: int, charge: int, total: int, over: int, whole: int, percent: float, rows: list<array{no: int, due_on: string, principal: int, interest: int, amount: int}>}
     */
    public static function quote(array $data): array
    {
        $financed = (int) $data['price_paisa'] - (int) ($data['down_paisa'] ?? 0);
        $count = (int) $data['count'];

        if ($financed <= 0) {
            throw InstalmentSettings::refuse('down_too_high', [], 'down');
        }

        if (($data['instalment_paisa'] ?? null) !== null) {
            $charge = (int) $data['instalment_paisa'] * $count - $financed;

            if ($charge < 0) {
                throw InstalmentSettings::refuse('instalments_too_small', ['all' => Money::show((int) $data['instalment_paisa'] * $count), 'left' => Money::show($financed)], 'instalment');
            }
            if (($data['charge_paisa'] ?? null) !== null && (int) $data['charge_paisa'] !== $charge) {
                throw InstalmentSettings::refuse('charge_or_instalment', ['charge' => Money::show($charge)], 'charge');
            }
        } else {
            $charge = (int) ($data['charge_paisa'] ?? 0);
        }

        if ($financed + $charge < $count) {
            throw InstalmentSettings::refuse('too_many', [], 'count');
        }

        $rows = self::plan(InstalmentMath::equal($financed + $charge, $count), $charge, (string) $data['first_due_on'], (string) $data['freq'], (int) ($data['every'] ?? 1));
        $price = (int) $data['price_paisa'];

        return [
            'financed' => $financed, 'charge' => $charge, 'total' => $financed + $charge,
            'over' => $charge, 'whole' => $price + $charge, 'percent' => round($charge * 100 / $price, 1), 'rows' => $rows,
        ];
    }

    /**
     * Write a new plan with its thing, its purchase and its days, in one go.
     *
     * @param  array<string, mixed>  $data  party_id; asset_id, or new_asset [type, name]; account_id (fixed asset account),
     *                                      bought_on, price_paisa, down_paisa, pay_account_id, charge_paisa or instalment_paisa,
     *                                      freq, every, count, first_due_on, remind_before_days, is_opening, opening_on, notes, client_uuid
     */
    public static function create(Business $business, array $data, ?string $userId = null): InstalmentPlan
    {
        $opening = ! empty($data['is_opening']);

        if ($opening) {
            $data['down_paisa'] = 0;
        }

        $quote = self::quote($data);

        return DB::transaction(function () use ($business, $data, $quote, $opening, $userId) {
            // One new plan at a time per business: the same form sent twice finds the first one here.
            DB::table('businesses')->where('id', $business->getKey())->lockForUpdate()->first();

            if (! empty($data['client_uuid']) && ($found = InstalmentPlan::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_uuid', $data['client_uuid'])->first())) {
                return $found;
            }

            $party = Party::withoutGlobalScope('business')->where('business_id', $business->getKey())->findOrFail($data['party_id']);
            $debt = SystemAccounts::ensure($business, (string) InstalmentSettings::get('debt_account'));
            [$asset, $filled] = self::asset($business, $data, $opening);
            $boughtOn = (string) $data['bought_on'];
            $type = (string) InstalmentSettings::get('operation_type');
            $code = OperationCodes::next($business, $type, $boughtOn);
            $last = end($quote['rows']);

            $operation = new Operation;
            $operation->forceFill([
                'business_id' => $business->getKey(), 'operation_type' => $type, 'code' => $code, 'title' => mb_substr($asset->name, 0, 120),
                'status' => InstalmentPlan::ACTIVE, 'starts_on' => $boughtOn, 'planned_start_on' => $boughtOn, 'planned_end_on' => max($last['due_on'], $boughtOn),
                'party_id' => $party->getKey(), 'status_changed_at' => now(), 'created_by' => $userId,
            ])->save();

            $plan = new InstalmentPlan;
            $plan->forceFill([
                'business_id' => $business->getKey(), 'operation_id' => $operation->getKey(), 'code' => $code,
                'party_id' => $party->getKey(), 'asset_id' => $asset->getKey(),
                'account_id' => $opening ? null : self::assetAccount($business, $data['account_id'] ?? null, $asset)->getKey(),
                'bought_on' => $boughtOn, 'is_opening' => $opening, 'opening_on' => $opening ? (string) $data['opening_on'] : null,
                'price_paisa' => (int) $data['price_paisa'], 'down_paisa' => (int) ($data['down_paisa'] ?? 0), 'charge_paisa' => $quote['charge'],
                'freq' => (string) $data['freq'], 'every' => (int) ($data['every'] ?? 1), 'count' => count($quote['rows']),
                'first_due_on' => (string) $data['first_due_on'],
                'remind_before_days' => (int) ($data['remind_before_days'] ?? InstalmentSettings::get('default_remind_before_days')),
                'filled_asset' => $filled, 'notes' => self::blank($data['notes'] ?? null), 'client_uuid' => $data['client_uuid'] ?? null, 'created_by' => $userId,
            ]);
            // The number of the voucher comes later; the plan has to stand first, for the voucher type to find it.
            $plan->save();
            $plan->setRelation('asset', $asset)->setRelation('party', $party);

            self::saveRows($plan, $quote['rows']);
            self::role($party);

            $header = ['party_id' => $party->getKey(), 'operation_id' => $operation->getKey(), 'asset_id' => $asset->getKey(), 'notes' => $plan->notes, 'meta' => ['plan_id' => (string) $plan->getKey()]];

            $voucher = $opening
                ? Vouchers::create($business, 'opening_balance', ['voucher_date' => $plan->opening_on->toDateString()] + $header, [[
                    'line_kind' => VoucherLine::ACCOUNT, 'account_id' => $debt->getKey(), 'side' => 'credit', 'amount_paisa' => $plan->financed(),
                    'party_id' => $party->getKey(), 'operation_id' => $operation->getKey(), 'description' => mb_substr($code.' '.$asset->name, 0, 200),
                ]], $userId)
                : Vouchers::create($business, 'asset_purchase', ['voucher_date' => $boughtOn] + $header, array_values(array_filter([
                    ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $plan->account_id, 'amount_paisa' => $plan->price_paisa, 'description' => mb_substr($asset->label(), 0, 200)],
                    $plan->down_paisa > 0 ? ['line_kind' => VoucherLine::PAYMENT, 'account_id' => (string) $data['pay_account_id'], 'amount_paisa' => $plan->down_paisa] : null,
                ])), $userId);

            $plan->first_voucher_id = $voucher->getKey();
            $plan->save();

            InstalmentSchedule::make($plan, (string) $data['first_due_on'], $plan->count, $quote['rows'][0]['amount'], $userId);
            InstalmentSchedule::sync($plan);

            Audit::record('core.ledger.instalment.created', $plan, $plan->auditLabel().': '.Money::show($quote['whole']), [], [
                'party_id' => $party->getKey(), 'asset_id' => $asset->getKey(), 'price_paisa' => $plan->price_paisa, 'down_paisa' => $plan->down_paisa,
                'charge_paisa' => $plan->charge_paisa, 'count' => $plan->count, 'opening' => $opening, 'voucher' => $voucher->number,
            ], $business);

            return $plan->refresh();
        });
    }

    // ------------------------------------------------------------------ money

    /**
     * Money paid to the seller: one instalment, more (it goes on to the next)
     * or a part of one. Interest and principal are split as the plan says.
     *
     * @param  array<string, mixed>  $data  voucher_date, account_id, amount_paisa, notes, client_uuid
     */
    public static function pay(InstalmentPlan $plan, array $data, ?string $userId = null): Voucher
    {
        return DB::transaction(function () use ($plan, $data, $userId) {
            $plan = self::lock($plan);

            if ($found = self::sent($plan, $data)) {
                return $found;
            }

            self::payable($plan, (string) $data['voucher_date']);
            $money = InstalmentMoney::of($plan);
            $amount = (int) $data['amount_paisa'];

            if ($amount <= 0) {
                throw InstalmentSettings::refuse('amount_needed');
            }
            if ($amount > $money['left']) {
                throw InstalmentSettings::refuse('more_than_left', ['left' => Money::show($money['left'])]);
            }

            // Interest that should be paid when the money stands there, less what is paid: exact over the whole plan.
            $interest = max(0, min(InstalmentMath::interestIn($plan->rows, $money['paid'] + $amount) - $money['interest'], $amount));
            $interest = max($interest, $amount - $money['owed']);

            return self::write($plan, $data, $amount - $interest, $interest, $userId);
        });
    }

    /**
     * Everything paid early. $data amount_paisa is what the seller takes in
     * all; interest he lets go is written on the plan as a rebate and never
     * posted. It cannot be less than what is owed without interest.
     *
     * @param  array<string, mixed>  $data  voucher_date, account_id, amount_paisa, notes, client_uuid
     */
    public static function settle(InstalmentPlan $plan, array $data, ?string $userId = null): Voucher
    {
        return DB::transaction(function () use ($plan, $data, $userId) {
            $plan = self::lock($plan);

            if ($found = self::sent($plan, $data)) {
                return $found;
            }

            self::payable($plan, (string) $data['voucher_date']);
            $money = InstalmentMoney::of($plan);
            $early = InstalmentMoney::early($plan, $money, (string) $data['voucher_date']);
            $amount = (int) $data['amount_paisa'];

            if ($amount < $early['least'] || $amount > $early['most']) {
                throw InstalmentSettings::refuse('settle_range', ['least' => Money::show($early['least']), 'most' => Money::show($early['most'])], 'settle_amount');
            }

            $rebate = $money['left'] - $amount;
            $plan->forceFill(['rebate_paisa' => $rebate])->save();
            $voucher = self::write($plan, $data, $money['owed'], $amount - $money['owed'], $userId, ['settles' => true, 'rebate_paisa' => $rebate]);
            $plan->forceFill(['settle_voucher_id' => $voucher->getKey()])->save();

            Audit::record('core.ledger.instalment.paid_early', $plan, $plan->auditLabel().': '.Money::show($amount), [], ['voucher' => $voucher->number, 'rebate_paisa' => $rebate], $plan->business_id);

            return $voucher;
        });
    }

    // ------------------------------------------------------------------ terms

    /**
     * New terms for what is left. What is already paid stays as it is; an
     * instalment paid in part ends at what was paid. What is owed without
     * interest never changes here, the interest that is left may.
     *
     * @param  array<string, mixed>  $data  first_due_on, freq, every, count or instalment_paisa, charge_left_paisa (null: as it is), remind_before_days, reason, version
     */
    public static function change(InstalmentPlan $plan, array $data, ?string $userId = null): InstalmentPlan
    {
        return DB::transaction(function () use ($plan, $data, $userId) {
            $plan = self::lock($plan);

            if (! $plan->isActive()) {
                throw InstalmentSettings::refuse('not_running', [], 'first_due_on');
            }
            if (isset($data['version']) && (int) $data['version'] !== $plan->version) {
                throw InstalmentSettings::refuse('changed_elsewhere', [], 'first_due_on');
            }

            $money = InstalmentMoney::of($plan);
            $before = self::terms($plan, $money);
            $first = (string) $data['first_due_on'];
            $kept = [];
            $paid = $money['paid'];

            foreach ($plan->rows as $row) {
                if ($paid <= 0) {
                    break;
                }

                $part = min($paid, $row->amount());
                $interest = InstalmentMath::interestIn([$row], $part);
                $kept[] = ['no' => $row->no, 'due_on' => $row->due_on->toDateString(), 'principal' => $part - $interest, 'interest' => $interest, 'amount' => $part];
                $paid -= $part;
            }

            // Interest of the kept ones as it was really posted: after a reversal in between it can differ from the plan.
            $gap = $money['interest'] - array_sum(array_column($kept, 'interest'));

            for ($i = count($kept) - 1; $i >= 0 && $gap !== 0; $i--) {
                $real = max(0, min($kept[$i]['interest'] + $gap, $kept[$i]['amount']));
                $gap -= $real - $kept[$i]['interest'];
                $kept[$i]['interest'] = $real;
                $kept[$i]['principal'] = $kept[$i]['amount'] - $real;
            }

            $keptInterest = array_sum(array_column($kept, 'interest'));
            $owed = $plan->financed() - array_sum(array_column($kept, 'principal'));
            $charge = isset($data['charge_left_paisa']) ? (int) $data['charge_left_paisa'] : $plan->charge_paisa - $keptInterest;
            $total = $owed + $charge;

            if (($data['instalment_paisa'] ?? null) !== null) {
                $each = (int) $data['instalment_paisa'];
                if ($each <= 0 || intdiv($total + $each - 1, $each) > (int) InstalmentSettings::get('max_count')) {
                    throw InstalmentSettings::refuse('instalment_too_small', ['max' => Display::number((int) InstalmentSettings::get('max_count'))], 'instalment');
                }
                $amounts = InstalmentMath::byAmount($total, $each);
            } else {
                if ($total < (int) $data['count']) {
                    throw InstalmentSettings::refuse('too_many', [], 'count');
                }
                $amounts = InstalmentMath::equal($total, (int) $data['count']);
            }

            if ($first < $plan->booksFrom()) {
                throw InstalmentSettings::refuse('first_before_buying', [], 'first_due_on');
            }

            $rest = self::plan($amounts, $charge, $first, (string) $data['freq'], (int) $data['every'], count($kept));
            $plan->rows()->delete();
            $plan->forceFill([
                'freq' => (string) $data['freq'], 'every' => (int) $data['every'], 'count' => count($kept) + count($rest),
                'charge_paisa' => $keptInterest + $charge, 'remind_before_days' => (int) ($data['remind_before_days'] ?? $plan->remind_before_days),
                'first_due_on' => $kept[0]['due_on'] ?? $first, 'version' => $plan->version + 1,
            ])->save();
            self::saveRows($plan, [...$kept, ...$rest]);

            InstalmentSchedule::make($plan, $first, count($rest), $rest[0]['amount'], $userId);
            InstalmentSchedule::sync($plan);
            Operation::withoutGlobalScope('business')->whereKey($plan->operation_id)->update(['planned_end_on' => max(end($rest)['due_on'], $plan->bought_on->toDateString())]);

            $after = self::terms($plan, InstalmentMoney::of($plan));
            (new InstalmentChange)->forceFill(['business_id' => $plan->business_id, 'plan_id' => $plan->getKey(), 'reason' => trim((string) $data['reason']), 'before' => $before, 'after' => $after, 'created_by' => $userId])->save();
            Audit::record('core.ledger.instalment.changed', $plan, $plan->auditLabel(), ['terms' => [$before, $after]], ['reason' => trim((string) $data['reason'])], $plan->business_id);

            return $plan;
        });
    }

    // ------------------------------------------------------------------ taking back

    /** Reverse one entry of the plan; the purchase itself only when nothing else is written (the plan is then cancelled). */
    public static function reverse(InstalmentPlan $plan, Voucher $voucher, string $reason, ?string $userId = null): Voucher
    {
        if ((((array) $voucher->meta)['plan_id'] ?? null) !== (string) $plan->getKey()) {
            throw InstalmentSettings::refuse('not_of_plan', [], 'reason');
        }

        return Vouchers::reverse($voucher, $reason, $userId);
    }

    public static function cancel(InstalmentPlan $plan, string $reason, ?string $userId = null): Voucher
    {
        return self::reverse($plan, $plan->firstVoucher()->firstOrFail(), $reason, $userId);
    }

    /** May this voucher be reversed now? Locks its plan for the reversal. */
    public static function beforeReverse(Voucher $voucher): void
    {
        $plan = self::planOf($voucher, true);

        if (! $plan) {
            return;
        }

        if ($voucher->getKey() === $plan->first_voucher_id) {
            if (self::instalmentVouchers($plan)->exists()) {
                throw InstalmentSettings::refuse('instalments_first', [], 'reason');
            }
        } elseif ($plan->settle_voucher_id !== null && $voucher->getKey() !== $plan->settle_voucher_id) {
            throw InstalmentSettings::refuse('settlement_first', [], 'reason');
        } elseif ($plan->isSettled() && InstalmentPlan::withoutGlobalScope('business')->running()->where('asset_id', $plan->asset_id)->exists()) {
            throw InstalmentSettings::refuse('asset_has_plan', ['name' => $plan->asset->name], 'reason');
        }
    }

    /** A voucher of a plan was reversed: the plan follows. */
    public static function afterReverse(Voucher $voucher): void
    {
        $plan = self::planOf($voucher, true);

        if (! $plan) {
            return;
        }

        if ($voucher->getKey() === $plan->first_voucher_id) {
            self::markCancelled($plan, (string) $voucher->reversal_reason);

            return;
        }

        if ($voucher->getKey() === $plan->settle_voucher_id) {
            $plan->forceFill(['rebate_paisa' => 0, 'settle_voucher_id' => null])->save();
        }

        self::follow($plan);
    }

    // ------------------------------------------------------------------ steps

    /** Settled when nothing is left to pay, running again when something is; the days follow. */
    private static function follow(InstalmentPlan $plan, ?string $on = null): void
    {
        $left = InstalmentMoney::of($plan)['left'];
        $was = $plan->state;

        if ($left <= 0 && $plan->isActive()) {
            $plan->forceFill(['state' => InstalmentPlan::SETTLED, 'ended_on' => $on ?? InstalmentSettings::today()])->save();
            InstalmentSchedule::complete($plan);
        } elseif ($left > 0 && $plan->isSettled()) {
            $plan->forceFill(['state' => InstalmentPlan::ACTIVE, 'ended_on' => null])->save();
            InstalmentSchedule::sync($plan);
        } else {
            InstalmentSchedule::sync($plan);
        }

        if ($plan->state !== $was) {
            self::operationFollows($plan);
            Audit::record('core.ledger.instalment.'.($plan->isSettled() ? 'settled' : 'reopened'), $plan, $plan->auditLabel(), ['state' => [$was, $plan->state]], [], $plan->business_id);
        }
    }

    private static function markCancelled(InstalmentPlan $plan, string $reason): void
    {
        $was = $plan->state;
        $plan->forceFill(['state' => InstalmentPlan::CANCELLED, 'ended_on' => max(InstalmentSettings::today(), $plan->bought_on->toDateString())])->save();
        InstalmentSchedule::stop($plan, Schedule::CANCELLED);
        self::operationFollows($plan);

        // The buying day and price the plan wrote on the asset go again, unless somebody changed them since.
        $asset = $plan->asset;

        if ($plan->filled_asset && $asset) {
            $fields = [];
            if ($asset->purchase_cost_paisa === $plan->price_paisa && ! $plan->is_opening) {
                $fields['purchase_cost_paisa'] = null;
            }
            if ($asset->purchase_date?->toDateString() === $plan->bought_on->toDateString()) {
                $fields['purchase_date'] = null;
            }
            if ($fields !== []) {
                AssetRegister::update($asset, $fields, $asset->typeAttributes(), Business::query()->find($plan->business_id));
            }
        }

        Audit::record('core.ledger.instalment.cancelled', $plan, $plan->auditLabel(), ['state' => [$was, $plan->state]], ['reason' => $reason], $plan->business_id);
    }

    private static function operationFollows(InstalmentPlan $plan): void
    {
        Operation::withoutGlobalScope('business')->whereKey($plan->operation_id)->update([
            'status' => $plan->state, 'ends_on' => $plan->ended_on === null ? null : max($plan->ended_on->toDateString(), $plan->bought_on->toDateString()), 'status_changed_at' => now(),
        ]);
    }

    /** The voucher of money paid (AI), and what follows from it. @param array<string, mixed> $data @param array<string, mixed> $meta */
    private static function write(InstalmentPlan $plan, array $data, int $principal, int $interest, ?string $userId, array $meta = []): Voucher
    {
        $business = Business::query()->findOrFail($plan->business_id);
        $account = (string) $data['account_id'];
        $lines = [];

        if ($principal > 0) {
            $lines[] = ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => self::accountId($plan->business_id, 'debt_account'), 'amount_paisa' => $principal, 'side' => 'debit', 'party_id' => $plan->party_id, 'operation_id' => $plan->operation_id];
            $lines[] = ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $account, 'amount_paisa' => $principal];
        }
        if ($interest > 0) {
            $lines[] = ['line_kind' => VoucherLine::CHARGE, 'account_id' => self::accountId($plan->business_id, 'interest_account'), 'paid_from_account_id' => $account, 'amount_paisa' => $interest,
                'operation_id' => $plan->operation_id, 'asset_id' => $plan->asset_id, 'description' => __('instalments.interest_line', [], 'bn')];
        }

        $voucher = Vouchers::create($business, 'asset_instalment', [
            'voucher_date' => (string) $data['voucher_date'], 'party_id' => $plan->party_id, 'operation_id' => $plan->operation_id, 'asset_id' => $plan->asset_id,
            'notes' => self::blank($data['notes'] ?? null), 'meta' => ['plan_id' => (string) $plan->getKey()] + $meta, 'client_uuid' => $data['client_uuid'] ?? null,
        ], $lines, $userId);

        self::follow($plan, (string) $data['voucher_date']);

        return $voucher;
    }

    /** The same form sent twice: the voucher it made the first time. @param array<string, mixed> $data */
    private static function sent(InstalmentPlan $plan, array $data): ?Voucher
    {
        return empty($data['client_uuid']) ? null : Voucher::withoutGlobalScope('business')->where('business_id', $plan->business_id)->where('client_uuid', $data['client_uuid'])->first();
    }

    private static function payable(InstalmentPlan $plan, string $day): void
    {
        if (! $plan->isActive()) {
            throw InstalmentSettings::refuse('not_running');
        }
        if ($day < $plan->booksFrom()) {
            throw InstalmentSettings::refuse('paid_before_buying', [], 'voucher_date');
        }
    }

    /**
     * Rows from amounts: days, numbers, and each amount split.
     *
     * @param  list<int>  $amounts
     * @return list<array{no: int, due_on: string, principal: int, interest: int, amount: int}>
     */
    private static function plan(array $amounts, int $charge, string $first, string $freq, int $every, int $after = 0): array
    {
        $dates = InstalmentMath::dates($first, $freq, $every, count($amounts));

        if (end($dates) > CarbonImmutable::parse($first)->addYears((int) InstalmentSettings::get('max_years'))->toDateString()) {
            throw InstalmentSettings::refuse('too_long', ['years' => Display::number((int) InstalmentSettings::get('max_years'))], 'count');
        }

        $rows = [];

        foreach (InstalmentMath::split($amounts, $charge) as $i => $part) {
            $rows[] = ['no' => $after + $i + 1, 'due_on' => $dates[$i], 'principal' => $part['principal'], 'interest' => $part['interest'], 'amount' => $amounts[$i]];
        }

        return $rows;
    }

    /** @param list<array{no: int, due_on: string, principal: int, interest: int, amount: int}> $rows */
    private static function saveRows(InstalmentPlan $plan, array $rows): void
    {
        foreach (array_values($rows) as $i => $row) {
            (new InstalmentRow)->forceFill(['business_id' => $plan->business_id, 'plan_id' => $plan->getKey(), 'no' => $i + 1, 'due_on' => $row['due_on'], 'principal_paisa' => $row['principal'], 'interest_paisa' => $row['interest']])->save();
        }

        $plan->unsetRelation('rows');
    }

    /** What is left of a plan, for the history of its changes. @param array{owed: int, left: int, paid: int} $money @return array<string, mixed> */
    private static function terms(InstalmentPlan $plan, array $money): array
    {
        $open = array_values(array_filter(InstalmentMoney::rows($plan, $money), fn (array $r) => $r['state'] !== 'paid'));

        return ['freq' => $plan->freq, 'every' => $plan->every, 'open' => count($open), 'next_on' => $open[0]['due_on'] ?? null, 'last_on' => $open === [] ? null : end($open)['due_on'],
            'each_paisa' => $open[0]['amount'] ?? 0, 'left_paisa' => $money['left'], 'interest_left_paisa' => $money['left'] - $money['owed'], 'remind_before_days' => $plan->remind_before_days];
    }

    /**
     * The thing that is bought: one from the register, or a new one. Its
     * buying day and price are written on it when it has none.
     *
     * @return array{0: Asset, 1: bool}
     */
    private static function asset(Business $business, array $data, bool $opening): array
    {
        $facts = ['purchase_date' => (string) $data['bought_on']] + ($opening ? [] : ['purchase_cost_paisa' => (int) $data['price_paisa']]);

        if (! empty($data['new_asset'])) {
            $name = trim((string) $data['new_asset']['name']);
            $type = (string) $data['new_asset']['type'];

            if (AssetRegister::nameTaken($type, $name)) {
                throw InstalmentSettings::refuse('name_taken', ['name' => $name], 'asset_name');
            }

            return [AssetRegister::create($type, ['name' => $name, 'ownership' => 'own'] + $facts, [], $business), true];
        }

        $asset = Asset::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($data['asset_id'])->lockForUpdate()->firstOrFail();

        if (! $asset->isActive() || ! $asset->isOwn()) {
            throw InstalmentSettings::refuse('asset_not_own', ['name' => $asset->name], 'asset_id');
        }
        if (InstalmentPlan::withoutGlobalScope('business')->running()->where('asset_id', $asset->getKey())->exists()) {
            throw InstalmentSettings::refuse('asset_has_plan', ['name' => $asset->name], 'asset_id');
        }

        $missing = array_filter($facts, fn ($value, string $key) => $asset->{$key} === null, ARRAY_FILTER_USE_BOTH);

        if ($missing !== []) {
            AssetRegister::update($asset, $missing, $asset->typeAttributes(), $business);
        }

        return [$asset, $missing !== []];
    }

    /** The account the price stands on: the chosen one, else land on its own account and everything else on 1400. */
    private static function assetAccount(Business $business, ?string $accountId, Asset $asset): Account
    {
        $accounts = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('subtype', 'fixed_asset')->where('code', '!=', '1490')->where('status', 'active')->orderBy('code')->get();
        $wanted = $accountId
            ? $accounts->firstWhere('id', $accountId)
            : ($asset->isLand() ? $accounts->firstWhere('code', InstalmentSettings::get('land_account')) : null) ?? $accounts->firstWhere('code', InstalmentSettings::get('asset_account')) ?? $accounts->first();

        return $wanted ?? throw InstalmentSettings::refuse('no_account', [], 'account_id');
    }

    private static function accountId(string $businessId, string $setting): string
    {
        $code = (string) InstalmentSettings::get($setting);

        return (string) (Account::withoutGlobalScope('business')->where('business_id', $businessId)->where('code', $code)->value('id')
            ?? throw InstalmentSettings::refuse('account_missing', ['code' => $code], 'account_id'));
    }

    /** The seller gets the role supplier, unless he is a lender already (a bank). */
    private static function role(Party $party): void
    {
        if (! PartyRole::query()->where('party_id', $party->getKey())->whereNull('archived_at')->whereIn('role_key', ['supplier', 'lender'])->exists()) {
            PartyRoles::open($party, 'supplier');
        }
    }

    private static function lock(InstalmentPlan $plan): InstalmentPlan
    {
        return InstalmentPlan::withoutGlobalScope('business')->whereKey($plan->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function planOf(Voucher $voucher, bool $lock = false): ?InstalmentPlan
    {
        $id = ((array) $voucher->meta)['plan_id'] ?? null;

        if (! is_string($id) || ! Str::isUuid($id)) {
            return null;
        }

        return InstalmentPlan::withoutGlobalScope('business')->where('business_id', $voucher->business_id)->whereKey($id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    /** Posted vouchers of money paid on the plan. */
    private static function instalmentVouchers(InstalmentPlan $plan): Builder
    {
        return Voucher::withoutGlobalScope('business')->where('business_id', $plan->business_id)->where('operation_id', $plan->operation_id)->where('voucher_type', 'asset_instalment')->where('status', Voucher::POSTED);
    }

    private static function blank(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : $value;

        return $value === null || $value === '' ? null : (string) $value;
    }
}
