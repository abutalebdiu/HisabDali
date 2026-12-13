<?php

namespace App\Modules\Labour\Requests\Concerns;

use App\Modules\Labour\Support\FarmLinks;
use Illuminate\Validation\Validator;

/**
 * Checks of the optional crop cycle, plot and activity on the attendance
 * and machinery forms. The ids must belong to the open business (they are
 * looked up through FarmLinks, which names the business). Online, a crop
 * cycle in a final status is refused (FR-M07.02-10, MSG-M41.01-05),
 * unless the record already had that cycle ($keepOperation).
 */
trait FarmLinkRules
{
    /** @return array<string, list<mixed>> */
    protected function farmLinkRules(): array
    {
        return [
            'operation_id' => ['nullable', 'uuid'],
            'asset_id' => ['nullable', 'uuid'],
            'activity_id' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @param  list<string>  $assetTypes  asset types allowed in asset_id
     */
    protected function checkFarmLinks(Validator $validator, array $assetTypes = ['land'], ?string $keepOperation = null, string $assetField = 'asset_id'): void
    {
        if ($this->filled('operation_id') && ! $validator->errors()->has('operation_id')) {
            $op = FarmLinks::operation($this->input('operation_id'));

            if ($op === null) {
                $validator->errors()->add('operation_id', __('attendance.cycle_missing'));
            } elseif (FarmLinks::isClosed($op) && $op->getKey() !== $keepOperation) {
                $validator->errors()->add('operation_id', __('attendance.cycle_closed', ['cycle' => FarmLinks::operationLabel($op)]));
            }
        }

        if ($this->filled($assetField) && ! $validator->errors()->has($assetField) && FarmLinks::asset($this->input($assetField), $assetTypes) === null) {
            $validator->errors()->add($assetField, __('attendance.asset_missing'));
        }

        if ($this->filled('activity_id') && ! $validator->errors()->has('activity_id') && FarmLinks::activity($this->input('activity_id')) === null) {
            $validator->errors()->add('activity_id', __('attendance.activity_missing'));
        }
    }
}
