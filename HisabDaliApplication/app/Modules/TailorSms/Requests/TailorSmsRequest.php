<?php

namespace App\Modules\TailorSms\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\TailorSms\Support\ReadySettings;
use App\Modules\TailorSms\Support\ReadyWords;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M62.03 The SMS switch, its limits and the words. Added by hand (batch 37). */
class TailorSmsRequest extends FormRequest
{
    public const WORDS = ['ready_bn', 'ready_en'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['sms_day', 'sms_month'];
    }

    protected function textFields(): array
    {
        return self::WORDS;
    }

    public function rules(): array
    {
        return [
            'sms' => ['nullable', 'boolean'], 'sms_day' => ['required', ...FieldRules::count(1, (int) ReadySettings::get('sms_day_max'))], 'sms_month' => ['required', ...FieldRules::count(1, (int) ReadySettings::get('sms_month_max'))],
        ] + array_fill_keys(self::WORDS, ['nullable', ...FieldRules::shortText(400)]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $max = (int) ReadySettings::get('sms_segments');

            foreach (self::WORDS as $field) {
                $text = $this->input($field);

                if (! is_string($text) || blank($text) || $v->errors()->has($field)) {
                    continue;
                }
                if (($wrong = ReadyWords::unknown($text)) !== []) {
                    $v->errors()->add($field, __('tailor_sms.errors.unknown_word', ['words' => implode(', ', array_map(fn ($w) => '{'.$w.'}', $wrong))]));
                } elseif (($parts = ReadyWords::mostParts(CurrentBusiness::get(), $text, substr($field, -2))) > $max) {
                    $v->errors()->add($field, __('tailor_sms.errors.too_long', ['parts' => Display::number($parts), 'max' => Display::number($max)]));
                }
            }
        });
    }

    public function attributes(): array
    {
        return (array) __('tailor_sms.fields');
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();

        return ['sms' => (int) $this->boolean('sms'), 'sms_day' => (int) $v['sms_day'], 'sms_month' => (int) $v['sms_month']]
            // The words as the software has them are not kept as own ones.
            + array_combine(self::WORDS, array_map(fn (string $f) => filled($v[$f] ?? null) && trim((string) $v[$f]) !== ReadyWords::start(substr($f, -2)) ? $v[$f] : null, self::WORDS));
    }
}
