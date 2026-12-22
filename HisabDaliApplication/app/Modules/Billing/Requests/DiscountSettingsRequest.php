<?php

namespace App\Modules\Billing\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Billing\Support\BillingSettings as S;
use App\Modules\Billing\Support\FeeSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M32.13 The multi-business discount and M32.11 months paid at once, at
 * /admin/billing/discounts. Added by hand (a settings form, not a generated
 * CRUD). Empty rows are dropped, so a row is taken away by clearing it.
 *
 *  - steps: from which business of the owner (2 or later, each once), percent;
 *  - terms: months (2 to 36, each once), and either percent off or months
 *    free (fewer than the months paid for), not both;
 *  - reason, kept in the audit log; a save that changes nothing is refused.
 */
class DiscountSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['steps.*.from', 'steps.*.percent', 'terms.*.months', 'terms.*.percent', 'terms.*.free_months'];
    }

    protected function textFields(): array
    {
        return ['change_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $rows = fn (string $key) => array_values(array_filter((array) $this->input($key, []),
            fn ($row) => is_array($row) && array_filter($row, fn ($v) => $v !== null && $v !== '') !== []));

        $this->merge(['multi_discount_enabled' => $this->boolean('multi_discount_enabled'), 'steps' => $rows('steps'), 'terms' => $rows('terms')]);
    }

    public function rules(): array
    {
        [$dMin, $dMax] = S::range('discount_range');
        [$mMin, $mMax] = S::range('term_months_range');
        [$rMin, $rMax] = S::range('reason');

        return [
            'multi_discount_enabled' => ['required', 'boolean'],
            'steps' => ['array', 'max:'.(int) S::get('discount_steps_max')],
            'steps.*.from' => ['required', ...FieldRules::count(2, 99), 'distinct'],
            'steps.*.percent' => ['required', ...FieldRules::count($dMin, $dMax)],
            'terms' => ['array', 'max:'.(int) S::get('terms_max')],
            'terms.*.months' => ['required', ...FieldRules::count($mMin, $mMax), 'distinct'],
            'terms.*.percent' => ['nullable', ...FieldRules::percent()],
            'terms.*.free_months' => ['nullable', ...FieldRules::count(0, $mMax)],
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

                if ($this->boolean('multi_discount_enabled') && $this->input('steps') === []) {
                    $validator->errors()->add('steps', __('billing_discounts.errors.no_steps'));
                }

                foreach ((array) $this->input('terms') as $i => $term) {
                    $percent = (float) ($term['percent'] ?? 0);
                    $free = (int) ($term['free_months'] ?? 0);

                    if ($percent > 0 && $free > 0) {
                        $validator->errors()->add("terms.$i.percent", __('billing_discounts.errors.one_of'));
                    } elseif ($free >= (int) $term['months']) {
                        $validator->errors()->add("terms.$i.free_months", __('billing_discounts.errors.free_too_many'));
                    }
                }

                if ($validator->errors()->isEmpty() && FeeSettings::changes(FeeSettings::all(), $this->valuesToSave()) === []) {
                    $validator->errors()->add('change_reason', __('billing_settings.errors.no_change'));
                }
            },
        ];
    }

    /** All fee settings with the new discounts, in the shape FeeSettings keeps them. */
    public function valuesToSave(): array
    {
        return array_replace(FeeSettings::all(), [
            'multi_discount_enabled' => $this->boolean('multi_discount_enabled'),
            'discount_steps' => collect((array) $this->input('steps'))
                ->map(fn ($s) => ['from' => (int) $s['from'], 'percent' => (int) $s['percent']])->sortBy('from')->values()->all(),
            'terms' => collect((array) $this->input('terms'))
                ->map(fn ($t) => ['months' => (int) $t['months'], 'percent' => (float) ($t['percent'] ?? 0), 'free_months' => (int) ($t['free_months'] ?? 0)])
                ->sortBy('months')->values()->all(),
        ]);
    }

    public function attributes(): array
    {
        return [
            'multi_discount_enabled' => __('billing_discounts.on'),
            'steps' => __('billing_discounts.steps_title'),
            'steps.*.from' => __('billing_discounts.fields.from'),
            'steps.*.percent' => __('billing_discounts.fields.percent'),
            'terms' => __('billing_discounts.terms_title'),
            'terms.*.months' => __('billing_discounts.fields.months'),
            'terms.*.percent' => __('billing_discounts.fields.percent'),
            'terms.*.free_months' => __('billing_discounts.fields.free_months'),
            'change_reason' => __('billing_settings.fields.change_reason'),
        ];
    }
}
