<?php

namespace App\Modules\StaffMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\StaffMoney\Requests\Concerns\TakaAndMonths;
use App\Modules\StaffMoney\Support\StaffMoneySettings;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M79.06 One step on a given advance: money back, that undone, a month put off, another instalment, cancelled; or a request refused. Added by hand (batch 19). */
class StaffAdvanceStepRequest extends FormRequest
{
    use TakaAndMonths;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['back_amount', 'new_instalment'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->digitsIn(['back_day', 'month']);
    }

    public function rules(): array
    {
        // The ledger wants more letters for undoing something.
        [$min, $max] = (array) StaffMoneySettings::get($this->routeIs('*.undo_back', '*.cancel', '*.undo') ? 'undo_reason' : 'reason');
        $reason = ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]];

        return match (true) {
            $this->routeIs('*.back') => ['back_amount' => ['required', ...FieldRules::money()], 'account_id' => ['required', 'uuid'], 'back_day' => ['required', ...FieldRules::businessDate()], 'key' => ['required', 'uuid']],
            $this->routeIs('*.undo_back') => ['entry_id' => ['required', 'uuid']] + $reason,
            $this->routeIs('*.put_off') => ['month' => ['required', 'date_format:Y-m']] + $reason,
            $this->routeIs('*.replan') => ['new_instalment' => ['required', ...FieldRules::money()]] + $reason,
            default => $reason,
        };
    }

    public function after(): array
    {
        return [fn (Validator $validator) => $this->routeIs('*.put_off') && $this->checkMonth($validator, 'month')];
    }

    public function taka(string $field): int
    {
        return $this->paisa($this->validated($field));
    }

    public function attributes(): array
    {
        return ['back_amount' => __('staff_advances.fields.amount'), 'back_day' => __('staff_advances.fields.day'), 'new_instalment' => __('staff_advances.fields.instalment')] + (array) __('staff_advances.fields');
    }
}
