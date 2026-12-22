<?php

namespace App\Modules\Billing\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Billing\Support\BillingSettings as S;
use App\Modules\Billing\Support\FeeSettings;
use App\Support\BanglaInput;
use App\Support\Display;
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
 *  - batch 11: the days on which the owner is reminded, written as
 *    "7, 3, 1" (Bangla digits too), and whether by SMS (M32.12, M32.06); the
 *    multi-business discount has its own page (M32.13, DiscountSettingsRequest);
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
        return ['trial_days', 'grace_days', 'vat_percent', 'issuer_bin'];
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
            'remind_sms' => $this->boolean('remind_sms'),
            'free_module_keys' => array_values((array) $this->input('free_module_keys', [])),
            'trial_remind_days' => BanglaInput::digits($this->input('trial_remind_days')),
            'grace_remind_days' => BanglaInput::digits($this->input('grace_remind_days')),
        ]);
    }

    public function rules(): array
    {
        [$tMin, $tMax] = S::range('trial_days_range');
        [$gMin, $gMax] = S::range('grace_days_range');
        [$rMin, $rMax] = S::range('reason');

        return [
            'enabled' => ['required', 'boolean'],
            'confirm_text' => ['nullable', ...FieldRules::shortText(30)],
            'trial_days' => ['required', ...FieldRules::count($tMin, $tMax)],
            'grace_days' => ['required', ...FieldRules::count($gMin, $gMax)],
            'invoice_mode' => ['required', ...FieldRules::oneOf((array) S::get('invoice_modes'))],
            'free_module_keys' => ['array'],
            'free_module_keys.*' => ['string', Rule::in(array_keys(FeeSettings::freeModuleOptions()))],
            // Batch 11: empty = no reminder of that kind.
            'trial_remind_days' => ['nullable', 'string', 'max:30', 'regex:/^\s*\d{1,2}(\s*[,;\s]\s*\d{1,2})*\s*$/'],
            'grace_remind_days' => ['nullable', 'string', 'max:30', 'regex:/^\s*\d{1,2}(\s*[,;\s]\s*\d{1,2})*\s*$/'],
            'remind_sms' => ['required', 'boolean'],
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

                [, $longest] = S::range('remind_days_range');

                foreach (['trial_remind_days', 'grace_remind_days'] as $field) {
                    $days = self::days($this->input($field));

                    if (count($days) > (int) S::get('remind_days_max') || ($days !== [] && max($days) > $longest)) {
                        $validator->errors()->add($field, __('billing_settings.errors.remind_days', [
                            'count' => Display::number((string) S::get('remind_days_max')), 'days' => Display::number((string) $longest),
                        ]));
                    }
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
            // M32.13 and the months at once are changed on their own page.
            ...array_intersect_key(FeeSettings::all(), array_flip(['multi_discount_enabled', 'discount_steps', 'terms'])),
            'trial_remind_days' => self::days($this->input('trial_remind_days')),
            'grace_remind_days' => self::days($this->input('grace_remind_days')),
            'remind_sms' => $this->boolean('remind_sms'),
            'vat_percent' => round((float) $this->input('vat_percent'), 2),
            'issuer_name' => (string) $this->input('issuer_name'),
            'issuer_address' => (string) $this->input('issuer_address'),
            'issuer_bin' => (string) $this->input('issuer_bin'),
        ];
    }

    /** "7, 3, 1" as FeeSettings keeps it: the longest first, each once. @return list<int> */
    private static function days(mixed $text): array
    {
        preg_match_all('/\d+/', (string) $text, $found);
        $days = array_values(array_unique(array_map('intval', $found[0])));
        rsort($days);

        return $days;
    }

    public function attributes(): array
    {
        $attributes = [];
        foreach (['enabled', 'confirm_text', 'trial_days', 'grace_days', 'invoice_mode', 'free_module_keys', 'trial_remind_days', 'grace_remind_days', 'remind_sms', 'vat_percent', 'issuer_name', 'issuer_address', 'issuer_bin', 'change_reason'] as $field) {
            $attributes[$field] = __('billing_settings.fields.'.$field);
        }
        $attributes['free_module_keys.*'] = $attributes['free_module_keys'];

        return $attributes;
    }
}
