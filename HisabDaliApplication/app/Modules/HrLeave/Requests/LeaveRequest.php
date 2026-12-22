<?php

namespace App\Modules\HrLeave\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HrLeave\Models\HrLeave;
use App\Modules\HrLeave\Support\LeaveSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M79.03 A leave: by the employee for himself, or by the office (who, and approved at once). Added by hand (batch 19). */
class LeaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(collect($this->only(['from', 'to']))->map(fn ($v) => is_string($v) ? trim((string) BanglaInput::digits($v)) : $v)->all());
        // One day when no last day is given; half a day is one day.
        $this->merge(['to' => filled($this->input('half_part')) || blank($this->input('to')) ? $this->input('from') : $this->input('to'), 'approve_now' => $this->boolean('approve_now'), 'paper_seen' => $this->boolean('paper_seen')]);
    }

    public function rules(): array
    {
        [, $most] = (array) LeaveSettings::get('reason');
        [$min, $max] = (array) LeaveSettings::get('note');

        return [
            'employee_id' => ['sometimes', 'required', 'uuid'],
            'kind_id' => ['required', 'uuid'],
            'from' => ['required', ...FieldRules::planDate()],
            'to' => ['required', ...FieldRules::planDate(), 'after_or_equal:from'],
            'half_part' => ['nullable', ...FieldRules::oneOf(HrLeave::PARTS)],
            'reason' => ['nullable', ...FieldRules::longText($most)],
            'paper' => ['nullable', 'file', 'mimes:'.implode(',', (array) LeaveSettings::get('paper_mimes')), 'max:'.(int) LeaveSettings::get('paper_kb')],
            'approve_now' => ['boolean'],
            'paper_seen' => ['boolean'],
            'note' => ['nullable', 'string', 'min:'.$min, 'max:'.$max],
        ];
    }

    /** @return array{from: string, to: string, half_part: ?string, reason: ?string} */
    public function details(): array
    {
        return ['from' => (string) $this->validated('from'), 'to' => (string) $this->validated('to'), 'half_part' => $this->validated('half_part') ?: null, 'reason' => $this->validated('reason') ?: null];
    }

    public function attributes(): array
    {
        return (array) __('hr_leave.fields');
    }
}
