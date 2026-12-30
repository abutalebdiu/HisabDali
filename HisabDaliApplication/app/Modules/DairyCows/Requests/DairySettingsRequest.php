<?php

namespace App\Modules\DairyCows\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DairyCows\Support\DairySettings;
use App\Support\FieldRules;

/** M58 Settings of a dairy farm. Added by hand (batch 35). */
class DairySettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['heifer_months', 'drop_pct'];
    }

    public function rules(): array
    {
        return [
            'heifer_months' => ['required', ...FieldRules::count(...DairySettings::RANGE['heifer_months'])],
            'drop_pct' => ['required', ...FieldRules::count(...DairySettings::RANGE['drop_pct'])],
            'notice' => ['nullable', 'boolean'],
            'round_notice' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, int> */
    public function details(): array
    {
        $v = $this->validated();

        return ['heifer_months' => (int) $v['heifer_months'], 'drop_pct' => (int) $v['drop_pct'], 'notice' => (int) (bool) ($v['notice'] ?? false)] + (isset($v['round_notice']) ? ['round_notice' => (int) (bool) $v['round_notice']] : []);
    }

    public function attributes(): array
    {
        return (array) __('dairy_cows.fields');
    }
}
