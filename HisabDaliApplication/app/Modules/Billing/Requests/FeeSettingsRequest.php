<?php

namespace App\Modules\Billing\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Billing\Support\BillingSettings as S;
use App\Modules\Billing\Support\FeeSettings;
use App\Modules\Ledger\Support\Money;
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
 *  - plan names (bn, en) and monthly price in taka, Bangla digits accepted;
 *    the 2nd and 3rd+ business discount in percent;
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
        return ['trial_days', 'grace_days', 'second_business_discount', 'third_business_discount', 'plans.*.price'];
    }

    protected function textFields(): array
    {
        return ['change_reason', 'confirm_text', 'plans.*.name_bn', 'plans.*.name_en'];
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
        $nameMax = (int) S::get('plan_name_max');

        $rules = [
            'enabled' => ['required', 'boolean'],
            'confirm_text' => ['nullable', ...FieldRules::shortText(30)],
            'trial_days' => ['required', ...FieldRules::count($tMin, $tMax)],
            'grace_days' => ['required', ...FieldRules::count($gMin, $gMax)],
            'invoice_mode' => ['required', ...FieldRules::oneOf((array) S::get('invoice_modes'))],
            'free_module_keys' => ['array'],
            'free_module_keys.*' => ['string', Rule::in(array_keys(FeeSettings::freeModuleOptions()))],
            'plans' => ['required', 'array'],
            'multi_discount_enabled' => ['required', 'boolean'],
            'second_business_discount' => ['required', ...FieldRules::count($dMin, $dMax)],
            'third_business_discount' => ['required', ...FieldRules::count($dMin, $dMax)],
            'change_reason' => ['required', ...FieldRules::shortText($rMax), 'min:'.$rMin],
        ];

        foreach (FeeSettings::plans() as $plan) {
            $k = $plan['key'];
            $rules["plans.$k.name_bn"] = ['required', ...FieldRules::shortText($nameMax)];
            $rules["plans.$k.name_en"] = ['required', ...FieldRules::shortText($nameMax)];
            $rules["plans.$k.price"] = ['required', ...FieldRules::moneyOrZero(), 'max:'.(int) S::get('plan_price_max')];
        }

        return $rules;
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
        $plans = [];
        foreach (FeeSettings::plans() as $plan) {
            $k = $plan['key'];
            $plans[] = [
                'key' => $k,
                'name_bn' => (string) $this->input("plans.$k.name_bn"),
                'name_en' => (string) $this->input("plans.$k.name_en"),
                'price_paisa' => Money::toPaisa((string) $this->input("plans.$k.price")),
            ];
        }

        $free = array_values(array_unique(array_map('strval', (array) $this->input('free_module_keys', []))));
        sort($free);

        return [
            'enabled' => $this->boolean('enabled'),
            'trial_days' => (int) $this->input('trial_days'),
            'grace_days' => (int) $this->input('grace_days'),
            'invoice_mode' => (string) $this->input('invoice_mode'),
            'free_module_keys' => $free,
            'plans' => $plans,
            'multi_discount_enabled' => $this->boolean('multi_discount_enabled'),
            'second_business_discount' => (int) $this->input('second_business_discount'),
            'third_business_discount' => (int) $this->input('third_business_discount'),
        ];
    }

    public function attributes(): array
    {
        $attributes = [];
        foreach (['enabled', 'confirm_text', 'trial_days', 'grace_days', 'invoice_mode', 'free_module_keys', 'multi_discount_enabled', 'second_business_discount', 'third_business_discount', 'change_reason'] as $field) {
            $attributes[$field] = __('billing_settings.fields.'.$field);
        }
        $attributes['free_module_keys.*'] = __('billing_settings.fields.free_module_keys');
        foreach (FeeSettings::plans() as $plan) {
            $name = FeeSettings::planName($plan['key']);
            foreach (['name_bn', 'name_en', 'price'] as $field) {
                $attributes['plans.'.$plan['key'].'.'.$field] = $name.': '.__('billing_settings.fields.plan_'.$field);
            }
        }

        return $attributes;
    }
}
