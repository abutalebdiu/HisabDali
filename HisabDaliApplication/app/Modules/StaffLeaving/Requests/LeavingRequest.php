<?php

namespace App\Modules\StaffLeaving\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\StaffLeaving\Models\StaffLeaving;
use App\Modules\StaffMoney\Requests\Concerns\TakaAndMonths;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M79.11 Who leaves, why, and the days: a new settlement, or its first part put right. Added by hand (batch 26). */
class LeavingRequest extends FormRequest
{
    use TakaAndMonths;

    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->digitsIn(['last_day', 'notice_on', 'service_from']);
    }

    public function rules(): array
    {
        $new = $this->routeIs('*.store');

        return [
            'employee_id' => $new ? ['required', 'uuid'] : ['prohibited'],
            'key' => $new ? ['required', 'uuid'] : ['prohibited'],
            'why' => ['required', ...FieldRules::oneOf(StaffLeaving::WHYS)],
            'job_kind' => ['required', ...FieldRules::oneOf(StaffLeaving::JOB_KINDS)],
            // Not asked for somebody who has left already: that day is written on the employee.
            'last_day' => [Rule::requiredIf(! $this->boolean('has_left')), 'nullable', 'date_format:Y-m-d', 'after:2000-01-01'],
            'notice_on' => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01'],
            'service_from' => $new ? ['prohibited'] : ['required', 'date_format:Y-m-d', 'after:1950-01-01'],
            'note' => ['nullable', ...FieldRules::shortText(500)],
        ];
    }

    /** @return array<string, ?string> */
    public function details(): array
    {
        return array_map(fn ($v) => filled($v) ? (string) $v : null, array_replace(array_fill_keys(['why', 'job_kind', 'last_day', 'notice_on', 'service_from', 'note', 'key'], null), $this->safe()->except('employee_id')));
    }

    public function attributes(): array
    {
        return (array) __('staff_leaving.fields');
    }
}
