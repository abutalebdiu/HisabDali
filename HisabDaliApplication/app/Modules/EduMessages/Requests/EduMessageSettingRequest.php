<?php

namespace App\Modules\EduMessages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\EduMessages\Support\MessageSettings;
use App\Support\FieldRules;
use Closure;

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
        return ['day'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        return [
            'dues' => ['nullable', 'boolean'], 'monthly' => ['nullable', 'boolean'], 'receipt' => ['nullable', 'boolean'],
            'day' => ['nullable', 'required_if_accepted:monthly', 'integer', 'min:1', 'max:28'],
            'words' => ['nullable', ...FieldRules::shortText((int) MessageSettings::get('words_max')), function (string $field, mixed $value, Closure $fail) {
                is_string($value) && preg_match(self::NOT_HERE, $value) === 1 && $fail(__('edu_messages.errors.words'));
            }],
        ];
    }

    public function attributes(): array
    {
        return (array) __('edu_messages.fields');
    }

    /** By itself only together with the first box. @return array<string, mixed> */
    public function settings(): array
    {
        return ['dues' => $this->boolean('dues'), 'monthly' => $this->boolean('dues') && $this->boolean('monthly'), 'receipt' => $this->boolean('receipt'), 'words' => $this->validated('words') ?: null] + ($this->validated('day') === null ? [] : ['day' => (int) $this->validated('day')]);
    }
}
