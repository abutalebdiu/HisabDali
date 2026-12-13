<?php

namespace App\Modules\Ai\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ai\Support\AiSettings;
use App\Support\FieldRules;

/**
 * The AI platform settings form (/admin/ai/settings; M36.01 BR-M36.01-11 and
 * M36.07 BR-M36.07-07). Added by hand. Ranges come from ai.ranges; prices,
 * budget and dollar rate may be left empty (not set); a reason is required
 * (audited admin.setting.updated with old and new values).
 */
class AiSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['default_monthly_requests', 'max_requests_per_user_day', 'max_requests_per_user_minute', 'warn_percent',
            'platform_monthly_budget_usd', 'budget_warn_percent', 'price_input_per_million_usd', 'price_output_per_million_usd', 'usd_to_bdt'];
    }

    protected function mobileFields(): array
    {
        return [];
    }

    protected function textFields(): array
    {
        return ['change_reason'];
    }

    public function rules(): array
    {
        $r = fn (string $key) => AiSettings::range('ranges.'.$key);
        [$reasonMin, $reasonMax] = AiSettings::range('settings_reason');
        $rules = [
            'enabled' => ['nullable', 'boolean'],
            'features' => ['nullable', 'array'],
            'features.*' => ['nullable', 'boolean'],
            'change_reason' => ['required', 'min:'.$reasonMin, ...FieldRules::shortText($reasonMax)],
        ];

        foreach (['default_monthly_requests', 'max_requests_per_user_day', 'max_requests_per_user_minute', 'warn_percent', 'budget_warn_percent'] as $key) {
            [$min, $max] = $r($key);
            $rules[$key] = ['required', ...FieldRules::count($min, $max)];
        }

        [$min, $max] = $r('platform_monthly_budget_usd');
        $rules['platform_monthly_budget_usd'] = ['nullable', 'numeric', 'decimal:0,2', 'min:'.$min, 'max:'.$max];
        [$min, $max] = $r('price_per_million_usd');
        $rules['price_input_per_million_usd'] = ['nullable', 'numeric', 'decimal:0,6', 'min:'.$min, 'max:'.$max];
        $rules['price_output_per_million_usd'] = ['nullable', 'numeric', 'decimal:0,6', 'min:'.$min, 'max:'.$max];
        [$min, $max] = $r('usd_to_bdt');
        $rules['usd_to_bdt'] = ['nullable', 'numeric', 'decimal:0,4', 'min:'.$min, 'max:'.$max];

        return $rules;
    }

    /** The values to store, each in its own type; empty optional numbers become null (not set). */
    public function values(): array
    {
        $v = $this->validated();
        $num = fn ($x) => $x === null || $x === '' ? null : (float) $x;
        $features = [];
        foreach (array_keys((array) AiSettings::DEFAULTS['features']) as $feature) {
            $features[$feature] = (bool) ($v['features'][$feature] ?? false);
        }

        return [
            'enabled' => $this->boolean('enabled'),
            'features' => $features,
            'default_monthly_requests' => (int) $v['default_monthly_requests'],
            'max_requests_per_user_day' => (int) $v['max_requests_per_user_day'],
            'max_requests_per_user_minute' => (int) $v['max_requests_per_user_minute'],
            'warn_percent' => (int) $v['warn_percent'],
            'budget_warn_percent' => (int) $v['budget_warn_percent'],
            'platform_monthly_budget_usd' => $num($v['platform_monthly_budget_usd'] ?? null),
            'price_input_per_million_usd' => $num($v['price_input_per_million_usd'] ?? null),
            'price_output_per_million_usd' => $num($v['price_output_per_million_usd'] ?? null),
            'usd_to_bdt' => $num($v['usd_to_bdt'] ?? null),
        ];
    }

    public function attributes(): array
    {
        $out = ['change_reason' => __('ai_settings.fields.change_reason')];
        foreach (AiSettings::EDITABLE as $key) {
            $out[$key] = __('ai_settings.fields.'.$key);
        }

        return $out;
    }
}
