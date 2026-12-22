<?php

namespace App\Modules\Hr\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Hr\Models\HrAttendance;
use App\Modules\Hr\Support\HrSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M79.02 One employee's day: the mark, or "auto" from the times. Added by hand (batch 18). */
class AttendanceDayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['note', 'reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        // "৯:০৫" is 09:05.
        $this->merge(collect($this->only(['in', 'out']))->map(fn ($v) => is_string($v) ? preg_replace('/^(\d):/', '0$1:', trim((string) BanglaInput::digits($v))) : $v)->all());
    }

    public function rules(): array
    {
        [$min, $max] = (array) HrSettings::get('reason');

        return [
            'mark' => ['required', ...FieldRules::oneOf(['auto', ...HrAttendance::MARKS])],
            'in' => ['nullable', 'required_if:mark,auto', 'required_with:out', 'date_format:H:i'],
            'out' => ['nullable', 'date_format:H:i', 'different:in'],
            'note' => ['nullable', ...FieldRules::shortText(200)],
            'reason' => ['nullable', 'string', 'min:'.$min, 'max:'.$max],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (in_array($this->input('mark'), ['absent', 'leave', 'off'], true) && filled($this->input('in'))) {
                $validator->errors()->add('mark', __('hr.errors.times_away'));
            }
        }];
    }

    /** @return array{mark: string, in: ?string, out: ?string, note: ?string} */
    public function details(): array
    {
        return ['mark' => (string) $this->validated('mark'), 'in' => $this->validated('in') ?: null, 'out' => $this->validated('out') ?: null, 'note' => $this->validated('note') ?: null];
    }

    public function messages(): array
    {
        return ['in.required_if' => __('hr.errors.auto_needs_time')];
    }

    public function attributes(): array
    {
        return ['mark' => __('hr_attendance.mark'), 'in' => __('hr_attendance.in'), 'out' => __('hr_attendance.out'), 'note' => __('hr.fields.note'), 'reason' => __('hr.fields.reason')];
    }
}
