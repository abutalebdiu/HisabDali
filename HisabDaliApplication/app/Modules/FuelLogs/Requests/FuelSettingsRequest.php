<?php

namespace App\Modules\FuelLogs\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M40.02 When a business is warned about its fuel. Added by hand (batch 25). */
class FuelSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['warn_percent', 'notice_hour'];
    }

    public function rules(): array
    {
        return ['warn_percent' => ['required', ...FieldRules::count(5, 80)], 'notice' => ['required', ...FieldRules::oneOf(['0', '1'])], 'notice_hour' => ['required', ...FieldRules::count(7, 21)]];
    }

    public function attributes(): array
    {
        return (array) __('fuel_logs.settings.fields');
    }
}
