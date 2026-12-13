<?php

namespace App\Modules\Breaches\Requests;

/**
 * M26.08 Close (workflow step 10, FR-M26.08-15). Added by hand. Missing
 * parts are refused by the service with MSG-M26.08-05 (AC-M26.08-06), so
 * only the lengths are checked here.
 */
class BreachCloseRequest extends BreachFormRequest
{
    protected function textFields(): array
    {
        return ['root_cause', 'actions_taken', 'lessons', 'reason'];
    }

    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'root_cause' => ['nullable', 'string', 'max:2000'],
            'actions_taken' => ['nullable', 'string', 'max:4000'],
            'lessons' => ['nullable', 'string', 'max:4000'],
            'outcome' => ['nullable', 'string', 'max:20'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return collect(['root_cause', 'actions_taken', 'lessons', 'outcome', 'reason'])
            ->mapWithKeys(fn ($f) => [$f => __('breaches.fields.'.$f)])->all();
    }
}
