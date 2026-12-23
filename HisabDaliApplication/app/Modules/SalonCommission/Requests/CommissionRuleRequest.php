<?php

namespace App\Modules\SalonCommission\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\SalonCommission\Models\CommissionRule;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Support\FieldRules;
use Illuminate\Support\Carbon;

/** M42.04 A rule: for what, for whom, percent or taka, from which day. Added by hand (batch 26). */
class CommissionRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['value'];
    }

    public function rules(): array
    {
        $scope = $this->input('scope');
        $percent = $scope === 'goods' || $this->input('way') === 'percent';

        return [
            'scope' => ['required', ...FieldRules::oneOf(CommissionRule::SCOPES)],
            'service_id' => ['exclude_unless:scope,service', 'required', 'uuid'],
            'kind' => ['exclude_unless:scope,kind', 'required', ...FieldRules::oneOf((array) SalonSettings::get('kinds'))],
            'staff_id' => ['nullable', 'uuid'],
            'way' => ['exclude_if:scope,goods', 'required', ...FieldRules::oneOf(CommissionRule::WAYS)],
            // Nothing is an answer too: from this day on no commission.
            'value' => ['required', ...($percent ? FieldRules::percent() : [...FieldRules::moneyOrZero(), 'max:1000000'])],
            'starts_on' => ['required', ...FieldRules::planDate(), 'before_or_equal:'.Carbon::now('Asia/Dhaka')->addYear()->toDateString()],
        ];
    }

    /** @return array{scope: string, service_id: ?string, kind: ?string, staff_id: ?string, way: string, value: int, starts_on: string} */
    public function details(): array
    {
        $v = $this->validated();

        // Taka to paisa and percent to its hundredths are the same step.
        return ['scope' => (string) $v['scope'], 'service_id' => $v['service_id'] ?? null, 'kind' => $v['kind'] ?? null, 'staff_id' => ($v['staff_id'] ?? '') ?: null, 'way' => $v['way'] ?? 'percent', 'value' => Money::toPaisa((string) $v['value']), 'starts_on' => (string) $v['starts_on']];
    }

    public function attributes(): array
    {
        return (array) __('salon_commission.fields');
    }
}
