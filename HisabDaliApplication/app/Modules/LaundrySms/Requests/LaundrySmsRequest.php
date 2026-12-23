<?php

namespace App\Modules\LaundrySms\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\LaundrySms\Support\ReadySettings;
use App\Modules\LaundrySms\Support\ReadyWords;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M43.06 The SMS switch, its limits, the days of the reminders and the words. Added by hand (batch 27). */
class LaundrySmsRequest extends FormRequest
{
    public const WORDS = ['ready_bn', 'ready_en', 'again_bn', 'again_en'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['sms_day', 'sms_month', 'first_days', 'second_days'];
    }

    protected function textFields(): array
    {
        return self::WORDS;
    }

    public function rules(): array
    {
        $most = (int) ReadySettings::get('days_max');

        return [
            'sms' => ['nullable', 'boolean'], 'sms_day' => ['required', ...FieldRules::count(1, (int) ReadySettings::get('sms_day_max'))], 'sms_month' => ['required', ...FieldRules::count(1, (int) ReadySettings::get('sms_month_max'))],
            'first_days' => ['nullable', ...FieldRules::count(0, $most)], 'second_days' => ['nullable', ...FieldRules::count(0, $most)],
        ] + array_fill_keys(self::WORDS, ['nullable', ...FieldRules::shortText(400)]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $max = (int) ReadySettings::get('sms_segments');
            [$first, $second] = [(int) $this->input('first_days'), (int) $this->input('second_days')];

            if ($second > 0 && $second <= $first) {
                $v->errors()->add('second_days', __('laundry_sms.errors.second_later'));
            }

            foreach (self::WORDS as $field) {
                $text = $this->input($field);

                if (! is_string($text) || blank($text) || $v->errors()->has($field)) {
                    continue;
                }
                if (($wrong = ReadyWords::unknown($text)) !== []) {
                    $v->errors()->add($field, __('laundry_sms.errors.unknown_word', ['words' => implode(', ', array_map(fn ($w) => '{'.$w.'}', $wrong))]));
                } elseif (($parts = ReadyWords::mostParts(CurrentBusiness::get(), $text, substr($field, -2))) > $max) {
                    $v->errors()->add($field, __('laundry_sms.errors.too_long', ['parts' => Display::number($parts), 'max' => Display::number($max)]));
                }
            }
        });
    }

    public function attributes(): array
    {
        return (array) __('laundry_sms.fields');
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();

        return ['sms' => (int) $this->boolean('sms'), 'sms_day' => (int) $v['sms_day'], 'sms_month' => (int) $v['sms_month'], 'first_days' => (int) ($v['first_days'] ?? 0), 'second_days' => (int) ($v['second_days'] ?? 0)]
            // The words as the software has them are not kept as own ones.
            + array_combine(self::WORDS, array_map(fn (string $f) => filled($v[$f] ?? null) && trim((string) $v[$f]) !== ReadyWords::start(substr($f, 0, -3), substr($f, -2)) ? $v[$f] : null, self::WORDS));
    }
}
