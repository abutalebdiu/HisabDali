<?php

namespace App\Modules\GarageReminders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\GarageReminders\Support\SmsRules;
use App\Modules\GarageReminders\Support\SmsWords;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M84.05 The SMS switches of a garage, the limits (typed by the owner before anything can be switched on) and the words. Added by hand (batch 47). */
class GarageSmsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return SmsRules::NUMBERS;
    }

    protected function textFields(): array
    {
        return SmsRules::WORDS;
    }

    public function rules(): array
    {
        $on = $this->boolean('ready') || $this->boolean('service');

        return ['ready' => ['nullable', 'boolean'], 'service' => ['nullable', 'boolean'], 'before' => [$this->boolean('service') ? 'required' : 'nullable', ...FieldRules::count(1, (int) SmsRules::get('before_max'))],
            'sms_day' => [$on ? 'required' : 'nullable', ...FieldRules::count(1, (int) SmsRules::get('sms_day_max'))], 'sms_month' => [$on ? 'required' : 'nullable', ...FieldRules::count(1, (int) SmsRules::get('sms_month_max'))],
        ] + array_fill_keys(SmsRules::WORDS, ['nullable', ...FieldRules::shortText(400)]);
    }

    public function messages(): array
    {
        return array_fill_keys(array_map(fn (string $f) => $f.'.required', SmsRules::NUMBERS), __('garage_sms.errors.limit'));
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $max = (int) SmsRules::get('sms_segments');

            foreach (SmsRules::WORDS as $field) {
                $text = $this->input($field);

                if (! is_string($text) || blank($text) || $v->errors()->has($field)) {
                    continue;
                }

                [$kind, $locale] = explode('_', $field);

                if (($wrong = SmsWords::unknown($text, $kind)) !== []) {
                    $v->errors()->add($field, __('garage_sms.errors.unknown_word', ['words' => implode(', ', array_map(fn ($w) => '{'.$w.'}', $wrong))]));
                } elseif (($parts = SmsWords::mostParts(CurrentBusiness::get(), $text, $locale)) > $max) {
                    $v->errors()->add($field, __('garage_sms.errors.too_long', ['parts' => Display::number($parts), 'max' => Display::number($max)]));
                }
            }
        });
    }

    public function attributes(): array
    {
        return (array) __('garage_sms.fields');
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();
        $out = ['ready' => (int) $this->boolean('ready'), 'service' => (int) $this->boolean('service')];

        foreach (SmsRules::NUMBERS as $field) {
            $out[$field] = filled($v[$field] ?? null) ? (int) $v[$field] : null;
        }
        foreach (SmsRules::WORDS as $field) {
            // The words as the software has them are not kept as own ones.
            $out[$field] = filled($v[$field] ?? null) && trim((string) $v[$field]) !== SmsWords::start(...explode('_', $field)) ? $v[$field] : null;
        }

        return $out;
    }
}
