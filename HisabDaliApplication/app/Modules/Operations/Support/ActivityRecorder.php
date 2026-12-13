<?php

namespace App\Modules\Operations\Support;

use App\Models\Account;
use App\Models\Activity;
use App\Models\Asset;
use App\Models\Business;
use App\Models\JournalEntry;
use App\Models\Operation;
use App\Models\ScheduleOccurrence;
use App\Modules\Ledger\Support\ChartTemplates;
use App\Modules\Ledger\Support\Posting;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M41.02 Save, edit and cancel activities (SRS R1 Part 3a M41.02, Part 3b
 * M06.02). Added by hand. One transaction keeps together:
 *
 *  - the activity row (type fields in attributes, already cast by CustomFields);
 *  - the plot rule of crop cycles (BR-M06.02-02: the cycle's plot; a seedbed
 *    may be on another active land plot);
 *  - the optional cash expense (stand-in, written down in the batch report):
 *    when the person says the cost was paid now, Posting posts
 *    Dr the expense heading of the activity type (OperationSettings
 *    expense_heads; farm chart: 5160 tilling, 5100 seed, 5130 irrigation,
 *    5110 fertilizer, 5120 pesticide, 5140 wages, 5150 machine hire,
 *    5290 other) / Cr the payment account (cash 1010 by default), with the
 *    operation and the cycle's plot as dimensions, source the activity,
 *    event "expense_v{version}". Without it the cost is information only;
 *  - the planned task it fulfils (occurrence → done, FR-M41.02-04);
 *  - starting a planned operation (FR-M06.01-12, MSG-M06.02-05);
 *  - the type hook (crop calendar dates follow sowing and transplanting).
 */
final class ActivityRecorder
{
    /** Result flags for the controller's messages. */
    public static bool $autoStarted = false;

    /**
     * @param  array<string, mixed>  $data  activity_type, done_on, asset_id, party_id, qty, unit, cost_paisa, notes, attributes
     * @param  array{pay?: bool, payment_account_id?: ?string, expense_account_id?: ?string}  $payment
     */
    public static function record(Operation $operation, array $data, ?string $occurrenceId = null, array $payment = [], ?string $userId = null, ?string $clientUuid = null): Activity
    {
        self::$autoStarted = false;
        Operations::assertOpen($operation);

        return DB::transaction(function () use ($operation, $data, $occurrenceId, $payment, $userId, $clientUuid) {
            $activity = new Activity;
            $activity->forceFill(['business_id' => $operation->business_id]);
            $activity->fill($data);
            $activity->operation_id = $operation->getKey();
            $activity->asset_id = self::checkedAsset($operation, (string) $activity->activity_type, $data['asset_id'] ?? null);
            $activity->status = Activity::DONE;
            $activity->created_by = $userId;

            if ($clientUuid) {
                $activity->client_uuid = $clientUuid;
            }

            $activity->save();

            self::post($activity, $operation, $payment);

            if ($occurrenceId) {
                self::linkOccurrence($activity, $operation, $occurrenceId);
            }

            if ($operation->status !== 'active' && Operations::autoStart($operation, $activity->done_on->toDateString())) {
                self::$autoStarted = true;
                $operation->refresh();
            }

            Operations::hook($operation, 'onActivity', $activity, 'created');

            return $activity;
        });
    }

    /**
     * Edit an activity. A posted cost whose amount, date, heading or
     * payment account changed is reversed and posted again (MSG-M41.02-04).
     * The activity type is fixed after saving.
     *
     * @param  array<string, mixed>  $data
     * @param  array{pay?: bool, payment_account_id?: ?string, expense_account_id?: ?string}  $payment
     */
    public static function update(Activity $activity, array $data, ?string $occurrenceId = null, array $payment = []): Activity
    {
        if ($activity->isCancelled()) {
            throw new OperationException('operations.msg.activity_cancelled', [], 'activity');
        }

        $operation = Operation::withoutGlobalScope('business')->findOrFail($activity->operation_id);
        Operations::assertOpen($operation);

        return DB::transaction(function () use ($activity, $operation, $data, $occurrenceId, $payment) {
            unset($data['activity_type']);
            $before = $activity->only(['done_on', 'asset_id', 'party_id', 'qty', 'unit', 'cost_paisa', 'notes']);
            $oldDone = $activity->done_on?->toDateString();

            $activity->fill($data);
            $activity->asset_id = self::checkedAsset($operation, (string) $activity->activity_type, $data['asset_id'] ?? $activity->asset_id);

            $wantPay = (bool) ($payment['pay'] ?? false);
            $postedChanged = $activity->entry_id !== null && (
                ! $wantPay
                || $activity->isDirty(['cost_paisa', 'done_on', 'asset_id'])
                || ($payment['payment_account_id'] ?? $activity->payment_account_id) !== $activity->payment_account_id
                || ($payment['expense_account_id'] ?? $activity->expense_account_id) !== $activity->expense_account_id
            );

            if ($postedChanged) {
                $entry = JournalEntry::withoutGlobalScopes()->find($activity->entry_id);

                if ($entry) {
                    Posting::reverse($entry, (string) __('operations.msg.edit_reverse_reason'));
                }

                $activity->entry_id = null;
                $activity->expense_account_id = null;
                $activity->payment_account_id = null;
            }

            $activity->version = (int) $activity->version + 1;
            $activity->save();

            if ($wantPay && $activity->entry_id === null) {
                self::post($activity, $operation, $payment);
            }

            $current = $activity->occurrence()->withoutGlobalScope('business')->first();

            if ($occurrenceId !== ($current?->getKey())) {
                if ($current) {
                    self::unlinkOccurrence($current);
                }

                $activity->schedule_occurrence_id = null;
                $activity->save();

                if ($occurrenceId) {
                    self::linkOccurrence($activity, $operation, $occurrenceId);
                }
            } elseif ($current && $current->done_on?->toDateString() !== $activity->done_on->toDateString()) {
                $current->done_on = $activity->done_on;
                $current->save();
            }

            $after = $activity->only(array_keys($before));
            $changes = [];

            foreach ($before as $k => $v) {
                if ((string) json_encode($v) !== (string) json_encode($after[$k])) {
                    $changes[$k] = [$v, $after[$k]];
                }
            }

            if ($postedChanged || isset($changes['cost_paisa'])) {
                Audit::record(self::auditPrefix($operation).'.updated', $activity, self::label($activity, $operation), $changes, [], $operation->business_id);
            }

            Operations::hook($operation, 'onActivity', $activity, 'updated', $oldDone);

            return $activity;
        });
    }

    /**
     * Cancel an activity with a reason: its posted cost is reversed, its
     * task goes back to pending (or missed), and it stops counting
     * (FR-M41.02-06, MSG-M41.02-02/-03). Cancelled rows are never deleted.
     */
    public static function cancel(Activity $activity, string $reason, ?string $userId = null): Activity
    {
        $reason = trim($reason);
        [$min, $max] = OperationSettings::range('reason');

        if (mb_strlen($reason) < $min || mb_strlen($reason) > $max) {
            throw new OperationException('operations.msg.reason_needed', ['min' => $min, 'max' => $max], 'reason');
        }

        if ($activity->isCancelled()) {
            throw new OperationException('operations.msg.activity_cancelled', [], 'activity');
        }

        $operation = Operation::withoutGlobalScope('business')->withTrashed()->findOrFail($activity->operation_id);

        return DB::transaction(function () use ($activity, $operation, $reason, $userId) {
            $amount = $activity->cost_paisa;

            if ($activity->entry_id) {
                $entry = JournalEntry::withoutGlobalScopes()->find($activity->entry_id);

                if ($entry) {
                    Posting::reverse($entry, $reason, Posting::ONLINE, $userId);
                }
            }

            $occurrence = $activity->occurrence()->withoutGlobalScope('business')->first();

            if ($occurrence) {
                self::unlinkOccurrence($occurrence);
            }

            $activity->status = Activity::CANCELLED;
            $activity->cancel_reason = $reason;
            $activity->cancelled_at = now();
            $activity->cancelled_by = $userId;
            $activity->version = (int) $activity->version + 1;
            $activity->save();

            Audit::record(
                self::auditPrefix($operation).'.cancelled',
                $activity,
                self::label($activity, $operation),
                ['status' => [Activity::DONE, Activity::CANCELLED]],
                ['reason' => $reason, 'amount_paisa' => $amount, 'reversed' => $activity->entry_id !== null],
                $operation->business_id,
            );

            Operations::hook($operation, 'onActivity', $activity, 'cancelled');

            return $activity;
        });
    }

    /** The expense heading an activity type posts to (by chart template), as an account of the business. */
    public static function expenseAccountFor(Business $business, string $activityType): ?Account
    {
        $template = ChartTemplates::templateFor($business->type);
        $code = OperationSettings::get('expense_heads.'.$template.'.'.$activityType) ?: OperationSettings::get('expense_head_default');

        return Account::withoutGlobalScopes()->where('business_id', $business->getKey())->where('code', (string) $code)->where('status', Account::ACTIVE)->first()
            ?? Account::withoutGlobalScopes()->where('business_id', $business->getKey())->where('code', (string) OperationSettings::get('expense_head_default'))->first();
    }

    /** Payment accounts of the business (cash, bank, wallets): id => "1010 নগদ". @return array<string, string> */
    public static function paymentAccounts(Business $business): array
    {
        return Account::withoutGlobalScopes()->where('business_id', $business->getKey())
            ->where('status', Account::ACTIVE)->where('is_hidden', false)->where('is_payment_account', true)
            ->orderBy('code')->get()
            ->mapWithKeys(fn (Account $a) => [(string) $a->getKey() => $a->optionLabel()])->all();
    }

    /** Expense headings of the business: id => "5130 সেচ খরচ". @return array<string, string> */
    public static function expenseAccounts(Business $business): array
    {
        return Account::withoutGlobalScopes()->where('business_id', $business->getKey())
            ->where('status', Account::ACTIVE)->where('is_hidden', false)
            ->where('account_type', 'expense')->where('is_category', true)
            ->orderBy('code')->get()
            ->mapWithKeys(fn (Account $a) => [(string) $a->getKey() => $a->optionLabel()])->all();
    }

    public static function defaultPaymentAccount(Business $business): ?Account
    {
        return Account::withoutGlobalScopes()->where('business_id', $business->getKey())
            ->where('code', (string) OperationSettings::get('payment_account_default'))->first();
    }

    /** Post the paid cost (see the class comment). */
    private static function post(Activity $activity, Operation $operation, array $payment): void
    {
        if (! ($payment['pay'] ?? false) || (int) $activity->cost_paisa <= 0) {
            return;
        }

        $business = Business::query()->findOrFail($operation->business_id);
        $expense = ! empty($payment['expense_account_id'])
            ? Account::withoutGlobalScopes()->where('business_id', $business->getKey())->whereKey($payment['expense_account_id'])->where('account_type', 'expense')->first()
            : self::expenseAccountFor($business, (string) $activity->activity_type);
        $paidFrom = ! empty($payment['payment_account_id'])
            ? Account::withoutGlobalScopes()->where('business_id', $business->getKey())->whereKey($payment['payment_account_id'])->where('is_payment_account', true)->first()
            : self::defaultPaymentAccount($business);

        if (! $expense || ! $paidFrom) {
            throw new OperationException('operations.msg.no_accounts', [], 'payment_account_id');
        }

        $entry = Posting::post(
            business: $business,
            date: $activity->done_on->toDateString(),
            lines: [
                ['account' => $expense->getKey(), 'debit' => (int) $activity->cost_paisa],
                ['account' => $paidFrom->getKey(), 'credit' => (int) $activity->cost_paisa],
            ],
            source: $activity,
            dimensions: ['operation_id' => $operation->getKey(), 'asset_id' => $operation->asset_id ?? $activity->asset_id],
            memo: mb_substr(self::label($activity, $operation), 0, 250),
            event: 'expense_v'.(int) $activity->version,
            rule: 'activity_expense.v1',
        );

        $activity->entry_id = $entry?->getKey();
        $activity->expense_account_id = $expense->getKey();
        $activity->payment_account_id = $paidFrom->getKey();
        $activity->save();

        Audit::record(
            self::auditPrefix($operation).'.expense_posted',
            $activity,
            self::label($activity, $operation),
            ['cost_paisa' => [null, (int) $activity->cost_paisa]],
            ['entry_id' => $entry?->getKey(), 'expense' => $expense->code, 'paid_from' => $paidFrom->code],
            $operation->business_id,
        );
    }

    /**
     * The activity's plot: the operation's own (BR-M06.02-02); a crop seedbed
     * may name another active land plot of the business (MSG-M06.02-02).
     */
    private static function checkedAsset(Operation $operation, string $type, ?string $assetId): ?string
    {
        if (! $operation->isCropCycle()) {
            return $assetId ?: $operation->asset_id;
        }

        if (! $assetId || $assetId === $operation->asset_id) {
            return $operation->asset_id;
        }

        $ok = $type === 'seedbed' && Asset::withoutGlobalScopes()
            ->where('business_id', $operation->business_id)->whereKey($assetId)
            ->where('asset_type', 'land')->where('status', Asset::ACTIVE)->exists();

        if (! $ok) {
            throw new OperationException('operations.msg.plot_must_match', [], 'asset_id');
        }

        return $assetId;
    }

    /** Mark the planned task done by this activity (FR-M41.02-04; a missed one may still be done). */
    private static function linkOccurrence(Activity $activity, Operation $operation, string $occurrenceId): void
    {
        $occurrence = ScheduleOccurrence::withoutGlobalScope('business')->lockForUpdate()->find($occurrenceId);
        $schedule = $occurrence?->schedule()->withoutGlobalScope('business')->first();

        if (! $occurrence || ! $schedule || $schedule->operation_id !== $operation->getKey() || $occurrence->business_id !== $operation->business_id) {
            throw new OperationException('operations.msg.occurrence_not_open', [], 'schedule_occurrence_id');
        }

        if (! $occurrence->isOpen() && $occurrence->done_activity_id !== $activity->getKey()) {
            throw new OperationException('operations.msg.occurrence_not_open', [], 'schedule_occurrence_id');
        }

        $occurrence->status = ScheduleOccurrence::DONE;
        $occurrence->done_activity_id = $activity->getKey();
        $occurrence->done_on = $activity->done_on;
        $occurrence->save();

        $activity->schedule_occurrence_id = $occurrence->getKey();
        $activity->save();

        ScheduleEngine::refreshNextDue($schedule);
    }

    /** Put a task back to pending, or missed when its date plus 3 days has passed. */
    private static function unlinkOccurrence(ScheduleOccurrence $occurrence): void
    {
        $occurrence->status = ScheduleEngine::reopenStatus($occurrence->due_on->toDateString());
        $occurrence->done_activity_id = null;
        $occurrence->done_on = null;
        $occurrence->save();

        $schedule = $occurrence->schedule()->withoutGlobalScope('business')->first();

        if ($schedule) {
            ScheduleEngine::refreshNextDue($schedule);
        }
    }

    private static function auditPrefix(Operation $operation): string
    {
        return (string) (OperationSettings::get('activity_permission_prefix.'.$operation->operation_type) ?: 'core.operation.activity');
    }

    /** "সেচ · ২০-১১-২০২৬ · CC-26-SRV0-0007" for memos and the audit log. */
    public static function label(Activity $activity, Operation $operation): string
    {
        $type = __('activities.types.'.$activity->activity_type);
        $type = str_starts_with((string) $type, 'activities.') ? (string) $activity->activity_type : (string) $type;

        return $type.' · '.CarbonImmutable::parse($activity->done_on)->format('d-m-Y').' · '.$operation->code;
    }
}
