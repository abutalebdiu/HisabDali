<?php

namespace App\Modules\AiCredits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AiCredits\Support\AiCreditSettings as S;
use App\Support\FieldRules;

/**
 * M32.07 AI credit settings of the platform. Added by hand: selling on or
 * off, credits per draft, another number for single features (blank = the
 * usual one), and the low-balance notice; a reason, kept in the audit log.
 */
class AiCreditSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['default_cost', 'low_balance_alert', 'costs.*'];
    }

    protected function textFields(): array
    {
        return ['change_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // An unticked box sends nothing; read it as false.
        $this->merge(['selling' => $this->boolean('selling')]);
    }

    public function rules(): array
    {
        [$cMin, $cMax] = S::range('cost_range');
        [$lMin, $lMax] = S::range('low_balance_range');
        [$rMin, $rMax] = S::range('reason');

        return [
            'selling' => ['required', 'boolean'],
            'default_cost' => ['required', ...FieldRules::count($cMin, $cMax)],
            'costs' => ['nullable', 'array:'.implode(',', S::features())],
            'costs.*' => ['nullable', ...FieldRules::count($cMin, $cMax)],
            'low_balance_alert' => ['required', ...FieldRules::count($lMin, $lMax)],
            'change_reason' => ['required', ...FieldRules::shortText($rMax), 'min:'.$rMin],
        ];
    }

    /** @return array<string, mixed> the values in the shape AiCreditSettings keeps them */
    public function values(): array
    {
        $data = $this->validated();
        // A feature that is off the list now keeps its number, so nothing changes by itself.
        $costs = array_diff_key((array) S::get('costs'), array_flip(S::features()));

        foreach ((array) ($data['costs'] ?? []) as $feature => $n) {
            if ($n !== null && $n !== '') {
                $costs[(string) $feature] = (int) $n;
            }
        }

        ksort($costs);

        return [
            'selling' => (bool) $data['selling'],
            'default_cost' => (int) $data['default_cost'],
            'costs' => $costs,
            'low_balance_alert' => (int) $data['low_balance_alert'],
        ];
    }

    public function attributes(): array
    {
        return [
            'selling' => __('ai_credit_settings.fields.selling'),
            'default_cost' => __('ai_credit_settings.fields.default_cost'),
            'costs.*' => __('ai_credit_settings.fields.costs'),
            'low_balance_alert' => __('ai_credit_settings.fields.low_balance_alert'),
            'change_reason' => __('ai_credit_settings.fields.change_reason'),
        ];
    }
}
