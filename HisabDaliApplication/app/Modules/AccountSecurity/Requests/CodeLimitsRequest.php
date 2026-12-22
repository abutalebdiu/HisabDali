<?php

namespace App\Modules\AccountSecurity\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AccountSecurity\Support\CodeSettings;
use App\Support\FieldRules;

/** M01.01 The admin's limits of codes by SMS (/admin/code_sms). Added by hand (batch 19). */
class CodeLimitsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(CodeSettings::RANGES);
    }

    protected function textFields(): array
    {
        return ['change_reason'];
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], CodeSettings::RANGES) + ['change_reason' => ['required', ...FieldRules::shortText(200), 'min:3']];
    }

    public function attributes(): array
    {
        return (array) __('code_sms.fields');
    }
}
