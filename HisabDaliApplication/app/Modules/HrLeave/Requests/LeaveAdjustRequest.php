<?php

namespace App\Modules\HrLeave\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HrLeave\Support\LeaveSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M79.03 Days of leave given or taken by hand, in whole or half days. Added by hand (batch 19). */
class LeaveAdjustRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['days'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) LeaveSettings::get('note');

        return [
            'kind_id' => ['required', 'uuid'],
            'way' => ['required', ...FieldRules::oneOf(['plus', 'minus'])],
            'days' => ['required', 'numeric', 'decimal:0,1', 'min:0.5', 'max:366'],
            'reason' => ['required', 'string', 'min:'.$min, 'max:'.$max],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->has('days') && preg_match('/^\d+(\.[05])?$/', (string) $this->input('days')) !== 1) {
                $validator->errors()->add('days', __('hr_leave.errors.half_steps'));
            }
        }];
    }

    /** Half days, with the sign. */
    public function halves(): int
    {
        [$whole, $part] = array_pad(explode('.', (string) $this->validated('days')), 2, '0');

        return ($this->validated('way') === 'minus' ? -1 : 1) * (2 * (int) $whole + ($part === '5' ? 1 : 0));
    }

    public function attributes(): array
    {
        return ['kind_id' => __('hr_leave.fields.kind_id'), 'way' => __('hr_leave.balance.way'), 'days' => __('hr_leave.balance.days'), 'reason' => __('hr.fields.reason')];
    }
}
