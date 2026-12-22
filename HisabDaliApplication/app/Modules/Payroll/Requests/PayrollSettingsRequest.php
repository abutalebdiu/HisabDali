<?php

namespace App\Modules\Payroll\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Payroll\Support\PayrollSettings;
use App\Support\FieldRules;

/** M79 The business's own rules for pay. Added by hand (batch 19). */
class PayrollSettingsRequest extends FormRequest
{
    private const NUMBERS = ['late_days', 'day_hours', 'month_hours', 'fine_max_percent', 'minimum_taka', 'bonus_min_months', 'festival_max_percent', 'pay_within_days'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return [...self::NUMBERS, 'over_times'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['cut_half' => $this->boolean('cut_half'), 'two_people' => $this->boolean('two_people')]);
    }

    public function rules(): array
    {
        return [
            'absence_by' => ['required', ...FieldRules::oneOf(PayrollSettings::ABSENCE_BY)],
            'cut_from' => ['required', ...FieldRules::oneOf(['gross', 'basic'])],
            'not_marked' => ['required', ...FieldRules::oneOf(['paid', 'absent'])],
            'cut_half' => ['boolean'],
            'two_people' => ['boolean'],
            'over_times' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:5'],
        ] + collect(self::NUMBERS)->mapWithKeys(fn ($k) => [$k => ['required', ...FieldRules::count(...PayrollSettings::RANGES[$k])]])->all();
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $data = $this->validated();

        return ['absence_by' => $data['absence_by'], 'cut_from' => $data['cut_from'], 'not_marked' => $data['not_marked'], 'cut_half' => (int) $data['cut_half'], 'two_people' => (int) $data['two_people'], 'over_times' => Money::toPaisa((string) $data['over_times'])]
            + array_map(intval(...), array_intersect_key($data, array_flip(self::NUMBERS)));
    }

    public function attributes(): array
    {
        return (array) __('payroll.settings.fields');
    }
}
