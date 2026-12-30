<?php

namespace App\Modules\Breaches\Requests;

/**
 * M26.08 The small forms: a note, "contained", the report submission,
 * reopen and release of holds, notice approval. Added by hand. Each form
 * sends only the fields it has; the controller reads what it needs.
 */
class BreachStepRequest extends BreachFormRequest
{
    protected function textFields(): array
    {
        return ['note', 'reason', 'authority_ref'];
    }

    public function rules(): array
    {
        return [
            'version' => ['nullable', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'min:10', 'max:2000'],
            'reason' => ['nullable', 'string', 'min:10', 'max:2000'],
            'reported_to_authority_at' => ['nullable', 'date', 'before_or_equal:'.$this->nowDhaka()],
            'authority_ref' => ['nullable', 'string', 'max:100'],
            'step_up_code' => ['nullable', 'string', 'max:10'],
            'seen' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function attributes(): array
    {
        return collect(['note', 'reason', 'reported_to_authority_at', 'authority_ref', 'step_up_code'])
            ->mapWithKeys(fn ($f) => [$f => __('breaches.fields.'.$f)])->all();
    }
}
