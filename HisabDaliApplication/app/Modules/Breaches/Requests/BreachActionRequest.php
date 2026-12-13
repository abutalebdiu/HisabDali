<?php

namespace App\Modules\Breaches\Requests;

use App\Modules\Breaches\Support\Breaches;
use Illuminate\Validation\Rule;

/**
 * M26.08 An emergency action (BR-M26.08-04): the action, its parameters, a
 * note (10–2,000) and the step-up code. Added by hand.
 */
class BreachActionRequest extends BreachFormRequest
{
    protected function textFields(): array
    {
        return ['note', 'module'];
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(Breaches::ACTIONS)],
            'scope' => ['nullable', Rule::in(['all', 'listed'])],
            'business_id' => [$this->input('action') === 'suspend_business' ? 'required' : 'nullable', 'uuid'],
            'module' => [$this->input('action') === 'module_off' ? 'required' : 'nullable', 'string', 'max:40'],
            'what' => [$this->input('action') === 'manual' ? 'required' : 'nullable', Rule::in(Breaches::MANUAL)],
            'note' => ['required', 'string', 'min:10', 'max:2000'],
            'step_up_code' => ['required', 'string', 'max:10'],
        ];
    }

    public function params(): array
    {
        return array_filter($this->only(['scope', 'business_id', 'module', 'what']), fn ($v) => $v !== null && $v !== '');
    }

    public function attributes(): array
    {
        return collect(['action', 'business_id', 'module', 'what', 'note', 'step_up_code'])
            ->mapWithKeys(fn ($f) => [$f => __('breaches.fields.'.$f)])->all();
    }
}
