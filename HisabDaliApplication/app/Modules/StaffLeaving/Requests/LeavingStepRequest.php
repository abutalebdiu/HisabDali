<?php

namespace App\Modules\StaffLeaving\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AssetCare\Models\AssetAssignment;
use App\Modules\StaffLeaving\Models\StaffLeavingLine;
use App\Modules\StaffLeaving\Support\LeavingSettings;
use App\Modules\StaffMoney\Requests\Concerns\TakaAndMonths;
use App\Support\FieldRules;

/** M79.11 The steps on a settlement: a sum changed or added, checked, approved, paid, reversed, a thing given back. Added by hand (batch 26). */
class LeavingStepRequest extends FormRequest
{
    use TakaAndMonths;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'new_amount', 'pay_amount', 'version'];
    }

    protected function textFields(): array
    {
        return ['reason', 'new_name', 'reference'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->digitsIn(['day', 'pay_day']);
        $this->merge(['included' => $this->boolean('included'), 'looked' => $this->boolean('looked')]);
    }

    public function rules(): array
    {
        [$min, $max] = (array) LeavingSettings::get($this->routeIs('*.reverse') ? 'reverse_reason' : 'reason');
        $most = 'max:'.(int) LeavingSettings::get('max_taka');

        return match (true) {
            $this->routeIs('*.change') => ['amount' => ['required', ...FieldRules::moneyOrZero(), $most], 'included' => ['boolean'], 'reason' => ['nullable', 'string', 'min:'.$min, 'max:'.$max]],
            $this->routeIs('*.add') => ['new_key' => ['required', ...FieldRules::oneOf(StaffLeavingLine::BY_HAND)], 'new_amount' => ['required', ...FieldRules::money(), $most], 'new_name' => ['required', ...FieldRules::shortText(120)]],
            $this->routeIs('*.check') => ['version' => ['required', 'integer']],
            $this->routeIs('*.approve') => ['version' => ['required', 'integer'], 'looked' => ['boolean'], 'day' => ['required', ...FieldRules::businessDate()]],
            $this->routeIs('*.pay') => ['pay_amount' => ['required', ...FieldRules::money(), $most], 'account_id' => ['required', 'uuid'], 'pay_day' => ['required', ...FieldRules::businessDate()], 'reference' => ['nullable', ...FieldRules::shortText(60)], 'key' => ['required', 'uuid']],
            $this->routeIs('*.back') => ['thing_state' => ['required', ...FieldRules::oneOf(AssetAssignment::STATES)]],
            default => ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]],
        };
    }

    public function taka(string $field): int
    {
        return $this->paisa($this->validated($field));
    }

    public function attributes(): array
    {
        return (array) __('staff_leaving.fields');
    }
}
