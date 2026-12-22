<?php

namespace App\Modules\Billing\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Billing\Support\BillingSettings as S;
use App\Modules\Billing\Support\FeeSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M32.09 Fee system settings at /admin/billing/settings (SRS R1 Part 7
 * §7.13). Added by hand (a settings form, not a generated CRUD):
 *
 *  - billing.enabled; switching it ON needs confirm_text "চালু করুন" or
 *    "turn on" (switching off needs nothing);
 *  - trial_days 0 to 365, grace_days 0 to 60, invoice_mode, free_module_keys
 *    from the module list (core modules are always free and not offered);
 *  - the 2nd and 3rd+ business discount in percent;
 *  - batch 10: VAT percent, and the name, address and BIN on the invoices
 *    (VAT above 0 needs the BIN). Plan names and prices moved to the plans
 *    page (M32.01, /admin/billing/plans);
 *  - change_reason 3 to 200 characters, kept in the audit log;
 *  - a save that changes nothing is refused.
 */
class FeeSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may send this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['trial_days', 'grace_days', 'second_business_discount', 'third_business_discount', 'vat_percent', 'issuer_bin'];
    }

    protected function textFields(): array
    {
        return ['change_reason', 'confirm_text', 'issuer_name', 'issuer_address'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // An unticked box sends nothing; read it as false.
        $this->merge([
            'enabled' => $this->boolean('enabled'),
            'multi_discount_enabled' => $this->boolean('multi_discount_enabled'),
            'free_module_keys' => array_values((array) $this->input('free_module_keys', [])),
        ]);
    }

    public function rules(): array
    {
        [$tMin, $tMax] = S::range('trial_days_range');
        [$gMin, $gMax] = S::range('grace_days_range');
        [$dMin, $dMax] = S::range('discount_range');
        [$rMin, $rMax] = S::range('reason');

        return [
            'enabled' => ['required', 'boolean'],
            'confirm_text' => ['nullable', ...FieldRules::shortText(30)],
            'trial_days' => ['required', ...FieldRules::count($tMin, $tMax)],
            'grace_days' => ['required', ...FieldRules::count($gMin, $gMax)],
            'invoice_mode' => ['required', ...FieldRules::oneOf((array) S::get('invoice_modes'))],
            'free_module_keys' => ['array'],
            'free_module_keys.*' => ['string', Rule::in(array_keys(FeeSettings::freeModuleOptions()))],
            'multi_discount_enabled' => ['required', 'boolean'],
            'second_business_discount' => ['required', ...FieldRules::count($dMin, $dMax)],
            'third_business_discount' => ['required', ...FieldRules::count($dMin, $dMax)],
            // Batch 10 (M32.03): VAT on the fee needs HisabDali's own BIN on the invoice.
            'vat_percent' => ['required', ...FieldRules::percent()],
            'issuer_name' => ['required', ...FieldRules::shortText((int) S::get('issuer_name_max'))],
            'issuer_address' => ['nullable', ...FieldRules::shortText((int) S::get('issuer_address_max'))],
            'issuer_bin' => ['nullable', 'string', 'regex:'.S::get('bin_pattern')],
            'change_reason' => ['required', ...FieldRules::shortText($rMax), 'min:'.$rMin],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                // Switching the fee system on needs the confirm words (M32.09 confirm_text).
                if (! FeeSettings::enabled() && $this->boolean('enabled') && ! $this->confirmed()) {
                    $validator->errors()->add('confirm_text', __('billing_settings.errors.confirm'));
                }

                if ((float) $this->input('vat_percent') > 0 && ! $this->filled('issuer_bin')) {
                    $validator->errors()->add('issuer_bin', __('billing_settings.errors.bin'));
                }

                if (FeeSettings::changes(FeeSettings::all(), $this->valuesToSave()) === []) {
                    $validator->errors()->add('change_reason', __('billing_settings.errors.no_change'));
                }
            },
        ];
    }

    /** confirm_text is one of the confirm words (English case does not matter). */
    public function confirmed(): bool
    {
        $typed = mb_strtolower(trim((string) $this->input('confirm_text')));

        foreach ((array) S::get('confirm_words') as $word) {
            if ($typed === mb_strtolower($word)) {
                return true;
            }
        }

        return false;
    }

    /** The values in the shape FeeSettings keeps them (prices in paisa). */
    public function valuesToSave(): array
    {
        $free = array_values(array_unique(array_map('strval', (array) $this->input('free_module_keys', []))));
        sort($free);

        return [
            'enabled' => $this->boolean('enabled'),
            'trial_days' => (int) $this->input('trial_days'),
            'grace_days' => (int) $this->input('grace_days'),
            'invoice_mode' => (string) $this->input('invoice_mode'),
            'free_module_keys' => $free,
            // Plan names and prices live in billing_plans (M32.01); the old list stays as it was.
            'plans' => FeeSettings::all()['plans'],
            'multi_discount_enabled' => $this->boolean('multi_discount_enabled'),
            'second_business_discount' => (int) $this->input('second_business_discount'),
            'third_business_discount' => (int) $this->input('third_business_discount'),
            'vat_percent' => round((float) $this->input('vat_percent'), 2),
            'issuer_name' => (string) $this->input('issuer_name'),
            'issuer_address' => (string) $this->input('issuer_address'),
            'issuer_bin' => (string) $this->input('issuer_bin'),
        ];
    }

    public function attributes(): array
    {
        $attributes = [];
        foreach (['enabled', 'confirm_text', 'trial_days', 'grace_days', 'invoice_mode', 'free_module_keys', 'multi_discount_enabled', 'second_business_discount', 'third_business_discount', 'vat_percent', 'issuer_name', 'issuer_address', 'issuer_bin', 'change_reason'] as $field) {
            $attributes[$field] = __('billing_settings.fields.'.$field);
        }
        $attributes['free_module_keys.*'] = __('billing_settings.fields.free_module_keys');

        return $attributes;
    }
}
