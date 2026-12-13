<?php

namespace App\Modules\Sales\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/**
 * Validation for the owner's sales settings (M12.05 discount limits per
 * role, FR-M12.04 memo phone and footer). Written by hand (no generator
 * definition fits a settings page).
 */
class SalesSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['limits.*'];
    }

    protected function mobileFields(): array
    {
        return ['memo_phone'];
    }

    protected function textFields(): array
    {
        return ['memo_footer'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $this->merge(['memo_show_total_due' => $this->boolean('memo_show_total_due')]);
    }

    public function rules(): array
    {
        return [
            'limits' => ['array'],
            'limits.*' => ['required', ...FieldRules::percent()],
            'memo_phone' => ['nullable', ...FieldRules::mobile()],
            'memo_footer' => ['nullable', ...FieldRules::shortText((int) \App\Modules\Sales\Support\SalesSettings::get('memo.footer_max'))],
            'memo_show_total_due' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'limits.*' => __('sales.settings.limit'),
            'memo_phone' => __('sales.settings.memo_phone'),
            'memo_footer' => __('sales.settings.memo_footer'),
            'memo_show_total_due' => __('sales.settings.memo_show_total_due'),
        ];
    }
}
