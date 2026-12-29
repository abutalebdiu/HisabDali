<?php

namespace App\Modules\EduDays\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\EduDays\Models\EduPresence;
use App\Modules\EduDays\Models\EduSession;
use App\Modules\EduStudents\Support\EduSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M74.03, M75.03 One lesson: held or not, and at a coaching centre who taught and who came. No free words anywhere. Added by hand (batch 44). */
class SessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['from', 'until'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['day' => is_string($v = $this->input('day')) ? trim((string) BanglaInput::digits($v)) : $v]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'group' => ['required', 'uuid'],
            'session' => ['nullable', 'uuid'],
            'day' => ['required', ...FieldRules::planDate(), 'before_or_equal:'.EduSettings::today()],
            'from' => ['nullable', 'date_format:H:i'],
            'until' => ['nullable', 'date_format:H:i'],
            'extra' => ['nullable', 'boolean'],
            'state' => ['required', 'string', Rule::in([EduSession::HELD, EduSession::MISSED])],
            'why' => ['nullable', 'string', 'required_if:state,'.EduSession::MISSED, Rule::in(EduSession::WHY)],
            'teacher' => ['nullable', 'uuid'],
            'presences' => ['nullable', 'array', 'max:'.EduSettings::get('seats_max')],
            'presences.*' => ['string', Rule::in(EduPresence::STATES)],
        ];
    }

    /** As Sessions::write() takes it. @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();
        $held = $v['state'] === EduSession::HELD;

        return ['group' => strtolower($v['group']), 'day' => $v['day'], 'from' => (string) ($v['from'] ?? ''), 'state' => $v['state'], 'why' => $held ? null : $v['why'], 'extra' => $this->boolean('extra'), 'form_key' => $v['form_key'], 'session' => blank($v['session'] ?? null) ? null : strtolower($v['session'])]
            + (blank($v['until'] ?? null) ? [] : ['until' => $v['until']]) + ($held && $this->has('teacher') ? ['teacher' => $v['teacher'] ?? null] : []) + ($held && $this->has('presences') ? ['presences' => array_change_key_case((array) $v['presences'])] : []);
    }

    public function messages(): array
    {
        return ['why.required_if' => __('edu_days.errors.why')];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('edu_days.fields'));
    }
}
