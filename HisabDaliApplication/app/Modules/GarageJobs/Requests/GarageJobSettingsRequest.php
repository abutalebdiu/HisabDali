<?php

namespace App\Modules\GarageJobs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\GarageJobs\Support\Settings;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M84.02 The rules of a garage for its job cards. Added by hand (batch 47). */
class GarageJobSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['more_value'];
    }

    protected function textFields(): array
    {
        return ['look_words'];
    }

    public function rules(): array
    {
        return ['ask_yes' => ['nullable', 'boolean'], 'more_kind' => ['required', ...FieldRules::oneOf(Settings::MORE)], 'more_value' => ['nullable', ...FieldRules::moneyOrZero(), 'max:'.Settings::get('price_max_taka')], 'look_words' => ['nullable', ...FieldRules::shortText(80)], 'slip_words' => ['nullable', ...FieldRules::longText(500)]];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $kind = $this->input('more_kind');

            if ($v->errors()->isEmpty() && $kind !== 'any' && (($n = Num::parse((string) $this->input('more_value'), 2)) <= 0 || ($kind === 'percent' && $n > 10000))) {
                $v->errors()->add('more_value', (string) __('garage_jobs.errors.more_value'));
            }
        });
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();

        return ['ask_yes' => empty($v['ask_yes']) ? 0 : 1, 'more_kind' => $v['more_kind'], 'more_value' => $v['more_kind'] === 'any' ? '0' : (string) $v['more_value'], 'look_words' => trim((string) ($v['look_words'] ?? '')), 'slip_words' => trim((string) ($v['slip_words'] ?? ''))];
    }

    public function attributes(): array
    {
        return ['more_kind' => __('garage_jobs.settings.more_title'), 'more_value' => __('garage_jobs.settings.more_value'), 'look_words' => __('garage_jobs.settings.look_words'), 'slip_words' => __('garage_jobs.settings.slip_words')];
    }
}
