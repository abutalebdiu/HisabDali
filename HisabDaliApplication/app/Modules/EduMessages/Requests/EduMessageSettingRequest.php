<?php

namespace App\Modules\EduMessages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\EduMessages\Support\FeeDaySms;
use App\Modules\EduMessages\Support\MessageSettings;
use App\Modules\EduStudents\Support\Houses;
use App\Support\FieldRules;
use Closure;
use Illuminate\Validation\Rule;

/** M73.03 The three switches, the day of the month and the few words of the institution. Added by hand (batch 43). */
class EduMessageSettingRequest extends FormRequest
{
    /** An SMS on dues that speaks of these presses a family through its child: the software does not send it. */
    private const NOT_HERE = '/পরীক্ষা|পরিক্ষা|বহিষ্কার|বের করে|নাম কাটা|নাম কেটে|ভর্তি বাতিল|exam|expel|dismiss/iu';

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['day', 'again'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        return [
            'dues' => ['nullable', 'boolean'], 'monthly' => ['nullable', 'boolean'], 'receipt' => ['nullable', 'boolean'], 'absent' => ['nullable', 'boolean'], 'absent_self' => ['nullable', 'boolean'], 'remind' => ['nullable', 'boolean'], 'again' => ['nullable', Rule::in(FeeDaySms::AGAIN)], 'places' => ['nullable', 'array', 'max:200'], 'places.*' => ['uuid'],
            'day' => ['nullable', 'required_if_accepted:monthly', 'integer', 'min:1', 'max:28'],
            'words' => ['nullable', ...FieldRules::shortText((int) MessageSettings::get('words_max')), function (string $field, mixed $value, Closure $fail) {
                is_string($value) && preg_match(self::NOT_HERE, $value) === 1 && $fail(__('edu_messages.errors.words'));
            }],
        ];
    }

    public function attributes(): array
    {
        return (array) Houses::say((string) ($this->route()?->defaults['house'] ?? Houses::SCHOOL), 'edu_messages.fields');
    }

    /** Only a tutor has a fee date for each place (M75.04). */
    private function tutor(): bool
    {
        return ($this->route()?->defaults['house'] ?? null) === Houses::TUTOR;
    }

    /** Only a coaching centre writes who came to a lesson (batch 44). */
    private function coaching(): bool
    {
        return ($this->route()?->defaults['house'] ?? null) === Houses::COACHING;
    }

    /** By itself only together with the first box. @return array<string, mixed> */
    public function settings(): array
    {
        return ['dues' => $this->boolean('dues'), 'monthly' => ! $this->tutor() && $this->boolean('dues') && $this->boolean('monthly'), 'remind' => $this->tutor() && $this->boolean('dues') && $this->boolean('remind'), 'again' => $this->tutor() ? (int) ($this->validated('again') ?? 0) : 0, 'receipt' => $this->boolean('receipt'), 'absent' => $this->coaching() && $this->boolean('absent'), 'absent_self' => $this->coaching() && $this->boolean('absent') && $this->boolean('absent_self'), 'words' => $this->validated('words') ?: null] + ($this->validated('day') === null ? [] : ['day' => (int) $this->validated('day')]);
    }
}
