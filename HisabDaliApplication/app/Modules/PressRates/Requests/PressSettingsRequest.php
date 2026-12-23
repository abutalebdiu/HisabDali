<?php

namespace App\Modules\PressRates\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\PressRates\Support\PressSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M46.02 Profit, wages, rounding and the gap for the cutter. An empty box stays "not written". Added by hand (batch 28). */
class PressSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['profit', 'labour_job', 'labour_hour', 'gap'];
    }

    public function rules(): array
    {
        return [
            'profit' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:1000'],
            'labour_job' => ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999.99'],
            'labour_hour' => ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999.99'],
            'gap' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:'.PressSettings::get('gap_max')],
            'round_paisa' => ['required', 'integer', Rule::in((array) PressSettings::get('round_steps'))],
            'full_thousand' => ['nullable', 'boolean'],
            'day_notice' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();
        $paisa = fn (string $k) => filled($v[$k] ?? null) ? Money::toPaisa((string) $v[$k]) : null;

        return [
            'profit_bp' => filled($v['profit'] ?? null) ? (int) round(100 * (float) $v['profit']) : null, 'labour_job_paisa' => $paisa('labour_job'), 'labour_hour_paisa' => $paisa('labour_hour'),
            'gap' => (string) $v['gap'], 'round_paisa' => (int) $v['round_paisa'], 'full_thousand' => (bool) ($v['full_thousand'] ?? false), 'day_notice' => (bool) ($v['day_notice'] ?? false),
        ];
    }

    public function attributes(): array
    {
        return (array) __('press_rates.settings.fields');
    }
}
