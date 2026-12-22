<?php

namespace App\Modules\Sync\Support\Writers;

use App\Models\Business;
use App\Models\Operation;
use App\Models\User;
use App\Modules\CropCycles\Requests\CropCycleRequest;
use App\Modules\CropCycles\Support\CropCycleService;
use App\Modules\Operations\Support\OperationException;
use App\Modules\Operations\Support\Operations;
use App\Modules\Operations\Support\OwnEdit;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\Sync\Support\FormRunner;
use App\Modules\Sync\Support\SyncErrors;
use App\Modules\Sync\Support\SyncWriteException;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Model;

/**
 * Operation (M41.01; crop cycles of M06.01): create, update, transition,
 * delete.
 *  - create/update: crop cycles only, the crop cycle form (CropCycleRequest
 *    ::cycleData) through CropCycleService::save, as the web does. Area and
 *    overlap checks only warn on the web, so they never refuse an op
 *    (Part 3b "Non-blocking checks"). Other operation types are made online
 *    (UNSUPPORTED_ACTION) until their modules have a form.
 *  - transition: payload to, on, reason; Operations::transition, with the
 *    step's own key (StatusFlow::permissionFor); a step that is not allowed
 *    answers INVALID_TRANSITION (FR-M25.05-11, AC-M25.05-06).
 *  - delete: Operations::delete; refused with INVALID_TRANSITION while
 *    anything refers to it (FR-M25.05-11). The record is soft-deleted, so
 *    the next pull sends a delete.
 * Added by hand.
 */
class OperationWriter extends BaseWriter
{
    private const FORM = ['asset_id', 'crop_id', 'crop_variety_id', 'season_key', 'planned_start_on', 'planned_end_on', 'title',
        'area_value', 'area_unit', 'planned_qty', 'planned_qty_unit', 'planned_amount', 'party_id', 'share_pct', 'share_applies_to', 'attributes'];

    protected function entity(): string
    {
        return 'operation';
    }

    protected function model(): string
    {
        return Operation::class;
    }

    protected function typeFields(): array
    {
        return ['operation_type'];
    }

    protected function createRecord(Business $b, User $u, array $data, string $clientUuid): Model
    {
        $this->cropCycleOnly((string) ($data['operation_type'] ?? Operation::CROP_CYCLE));
        $request = FormRunner::run(CropCycleRequest::class, $data, 'POST', [], $u);

        $cycle = CropCycleService::save($b, $request->cycleData(), null, (string) $u->getKey(),
            $request->validated('template_id'), array_key_exists('lines', $data) ? (array) $request->validated('lines', []) : null);

        return $this->keepClientId($cycle, $clientUuid);
    }

    protected function updateRecord(Business $b, User $u, Model $record, array $data): Model
    {
        /** @var Operation $record */
        $this->cropCycleOnly((string) $record->operation_type);

        if (Operations::isClosed($record)) {
            throw SyncWriteException::invalid(['status' => __('crop_cycles.msg.edit_closed')]);
        }

        if (! OwnEdit::allows('agri.crop_cycle.cycle', $record)) {
            throw new SyncWriteException(SyncErrors::FORBIDDEN, __('activities.msg.own_edit_expired'));
        }

        $values = array_intersect_key($this->formValues($record), array_flip(self::FORM));
        // The landlord's share is kept in the attributes: an update that does not send it must not clear it.
        $values += ['share_pct' => $record->field('share_pct'), 'share_applies_to' => $record->field('share_applies_to')];
        $request = FormRunner::run(CropCycleRequest::class, array_replace($values, $data), 'PUT', ['cycle' => $record], $u);

        return CropCycleService::save($b, $request->cycleData(), $record, (string) $u->getKey());
    }

    protected function transitionRecord(Business $b, User $u, Model $record, string $to, ?string $reason, array $data): Model
    {
        /** @var Operation $record */
        $flow = StatusFlow::for('operation', (string) $record->operation_type);

        if (! $flow->allows((string) $record->status, $to)) {
            throw new SyncWriteException(SyncErrors::INVALID_TRANSITION, OperationException::transition((string) $record->status, $to)->text());
        }

        if (! Access::allows($flow->permissionFor(Operations::permissionPrefix((string) $record->operation_type), (string) $record->status, $to))) {
            throw new SyncWriteException(SyncErrors::FORBIDDEN);
        }

        $on = isset($data['on']) ? (string) BanglaInput::digits((string) $data['on']) : null;

        if ($on !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $on) !== 1) {
            throw SyncWriteException::invalid(['on' => __('validation.date', ['attribute' => __('crop_cycles.fields.on')])]);
        }

        return Operations::transition($record, $to, $on, $reason);
    }

    protected function deleteRecord(Business $b, User $u, Model $record, array $data): void
    {
        /** @var Operation $record */
        try {
            Operations::delete($record);
        } catch (OperationException $e) {
            // FR-M25.05-11: a record still referred to answers INVALID_TRANSITION.
            throw new SyncWriteException(SyncErrors::INVALID_TRANSITION, $e->text(), [$e->field => $e->text()], $e);
        }
    }

    private function cropCycleOnly(string $type): void
    {
        if ($type !== Operation::CROP_CYCLE) {
            throw new SyncWriteException(SyncErrors::UNSUPPORTED_ACTION);
        }
    }
}
