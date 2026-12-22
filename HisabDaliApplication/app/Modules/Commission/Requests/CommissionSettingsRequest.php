<?php

namespace App\Modules\Commission\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Billing\Support\FeeSettings;
use App\Modules\Commission\Support\CommissionSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M18.02, M18.09, M18.12 The commission settings, with a reason that stays in the audit log. Added by hand (batch 14). */
class CommissionSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['vat_percent', 'tax_percent', 'due_limit', 'warn_percent', 'limit_days', 'pay_days'];
    }

    protected function textFields(): array
    {
        return ['change_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['enabled' => $this->boolean('enabled')]);
    }

    public function rules(): array
    {
        [$min, $max] = (array) CommissionSettings::get('reason');

        return [
            'enabled' => ['required', 'boolean'],
            'vat_percent' => ['required', ...FieldRules::percent()],
            'tax_percent' => ['required', ...FieldRules::percent()],
            'due_limit' => ['required', ...FieldRules::count(0, 10000000)],
            'warn_percent' => ['required', ...FieldRules::count(1, 100)],
            'limit_days' => ['required', ...FieldRules::count(0, 60)],
            'pay_days' => ['required', ...FieldRules::count(1, 60)],
            'change_reason' => ['required', ...FieldRules::shortText($max), 'min:'.$min],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            // VAT can only be charged by somebody with a BIN (as for the monthly fee).
            if (! $validator->errors()->has('vat_percent') && (float) $this->input('vat_percent') > 0 && blank(FeeSettings::get('issuer_bin'))) {
                $validator->errors()->add('vat_percent', __('commission_settings.errors.bin'));
            }
        }];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $data = $this->validated();

        return [
            'enabled' => (bool) $data['enabled'], 'vat_percent' => (string) $data['vat_percent'], 'tax_percent' => (string) $data['tax_percent'],
            'due_limit' => (int) $data['due_limit'], 'warn_percent' => (int) $data['warn_percent'], 'limit_days' => (int) $data['limit_days'], 'pay_days' => (int) $data['pay_days'],
        ];
    }

    public function attributes(): array
    {
        return __('commission_settings.fields');
    }
}
