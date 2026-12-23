<?php

namespace App\Modules\Sync\Support\Writers;

use App\Models\Activity;
use App\Models\Business;
use App\Models\Operation;
use App\Models\User;
use App\Modules\Operations\Requests\ActivityRequest;
use App\Modules\Operations\Support\ActivityRecorder;
use App\Modules\Operations\Support\OperationSettings;
use App\Modules\Operations\Support\Operations;
use App\Modules\Operations\Support\OwnEdit;
use App\Modules\Sync\Support\FormRunner;
use App\Modules\Sync\Support\SyncErrors;
use App\Modules\Sync\Support\SyncWriteException;
use App\Modules\Vouchers\Support\VoucherAccess;
use Illuminate\Database\Eloquent\Model;

/**
 * Activity of a crop cycle (M06.02 / M41.02): create, update, transition
 * (cancel only). The payload is the activity form (ActivityRequest:
 * operation_id, activity_type, done_on, qty, unit, cost, pay,
 * payment_account_id …); saving is ActivityRecorder::record / update /
 * cancel, which also posts or replaces the linked expense voucher. The
 * web's warnings never refuse an op. An update should send the payment
 * block (pay, payment_account_id, expense_account_id) as the form does;
 * when it does not, pay follows whether the activity is posted now.
 * Added by hand.
 */
class ActivityWriter extends BaseWriter
{
    private const PREFIX = 'agri.crop_cycle.activity';

    private const FORM = ['done_on', 'asset_id', 'party_id', 'qty', 'unit', 'cost', 'notes', 'schedule_occurrence_id', 'attributes', 'payment_account_id', 'expense_account_id'];

    protected function entity(): string
    {
        return 'activity';
    }

    protected function model(): string
    {
        return Activity::class;
    }

    protected function createRecord(Business $b, User $u, array $data, string $clientUuid): Model
    {
        $request = FormRunner::run(ActivityRequest::class, $data, 'POST', [], $u);
        $operation = Operation::query()->findOrFail($request->validated('operation_id'));

        return ActivityRecorder::record($operation, $request->activityData(), $request->validated('schedule_occurrence_id'),
            $request->payment(), (string) $u->getKey(), $clientUuid);
    }

    protected function updateRecord(Business $b, User $u, Model $record, array $data): Model
    {
        /** @var Activity $record */
        $this->editable($record);

        $values = array_intersect_key($this->formValues($record), array_flip(self::FORM)) + ['pay' => $record->isPosted()];
        $request = FormRunner::run(ActivityRequest::class, array_replace($values, $data), 'PUT', ['activity' => $record], $u);

        return ActivityRecorder::update($record, $request->activityData(), $request->validated('schedule_occurrence_id'), $request->payment());
    }

    protected function transitionRecord(Business $b, User $u, Model $record, string $to, ?string $reason, array $data): Model
    {
        /** @var Activity $record */
        if ($to !== Activity::CANCELLED || $record->isCancelled()) {
            throw new SyncWriteException(SyncErrors::INVALID_TRANSITION);
        }

        [$min, $max] = OperationSettings::range('reason');
        $reason = trim((string) $reason);

        if (mb_strlen($reason) < $min || mb_strlen($reason) > $max) {
            throw SyncWriteException::invalid(['reason' => __('operations.msg.reason_needed', ['min' => $min, 'max' => $max])]);
        }

        // Only the owner takes back an entry with money, where the business asks for it (batch 28).
        if ($record->entry_id !== null && VoucherAccess::ownerOnlyReverse($b) && ! VoucherAccess::isOwner()) {
            throw new SyncWriteException(SyncErrors::FORBIDDEN, __('vouchers.owner_must_reverse'));
        }

        return ActivityRecorder::cancel($record, $reason, (string) $u->getKey());
    }

    /** The web's edit rules (ActivityController::refuseEdit). */
    private function editable(Activity $activity): void
    {
        if ($activity->isCancelled()) {
            throw new SyncWriteException(SyncErrors::INVALID_TRANSITION, __('operations.msg.activity_cancelled'));
        }

        if ($activity->operation && Operations::isClosed($activity->operation)) {
            throw SyncWriteException::invalid(['operation_id' => __('operations.msg.closed', ['name' => $activity->operation->title])]);
        }

        if (! OwnEdit::allows(self::PREFIX, $activity)) {
            throw new SyncWriteException(SyncErrors::FORBIDDEN, __('activities.msg.own_edit_expired'));
        }
    }
}
