<?php

namespace App\Modules\TravelCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\TravelCosts\Models\TravelCost;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\FieldRules;

/** M44.05 The small forms of the costs of a group; the last word of the route says which one it is. Added by hand (batch 28). */
class CostStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function form(): string
    {
        return (string) last(explode('.', (string) $this->route()?->getName()));
    }

    protected function numericFields(): array
    {
        $plan = [];

        foreach (TravelCost::KINDS as $kind) {
            array_push($plan, 'plan.'.$kind.'.each', 'plan.'.$kind.'.fixed');
        }

        return ['back', 'lost', 'day', ...$plan];
    }

    protected function textFields(): array
    {
        return ['reason', 'why'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $why = ['required', 'string', 'min:'.$min, 'max:'.$max];

        return match ($this->form()) {
            'plan' => ['plan' => ['required', 'array'], 'plan.*.each' => ['nullable', ...FieldRules::moneyOrZero()], 'plan.*.fixed' => ['nullable', ...FieldRules::moneyOrZero()]],
            'back' => ['back' => ['nullable', ...FieldRules::moneyOrZero()], 'lost' => ['nullable', ...FieldRules::moneyOrZero()], 'rest_lost' => ['nullable', 'boolean'], 'account_id' => ['nullable', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()],
                'reason' => ['nullable', ...FieldRules::shortText(200)], 'form_key' => ['required', 'uuid'], 'from' => ['nullable', 'in:cancel']],
            'money' => ['give' => ['required', 'array', 'max:500'], 'give.*' => ['uuid'], 'held' => ['required', 'array'], 'held.*' => ['integer', 'min:1'], 'account_id' => ['required', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'form_key' => ['required', 'uuid']],
            default => ['why' => $why],
        };
    }

    public function messages(): array
    {
        return ['give.required' => __('travel_costs.errors.nobody')];
    }

    public function attributes(): array
    {
        $names = (array) __('travel_costs.fields');

        foreach (TravelCost::KINDS as $kind) {
            foreach (['each', 'fixed'] as $part) {
                $names['plan.'.$kind.'.'.$part] = __('travel_costs.kinds.'.$kind).': '.__('travel_costs.plan.'.$part);
            }
        }

        return $names;
    }

    public function paisa(string $key): int
    {
        return blank($value = $this->validated($key)) ? 0 : Money::toPaisa((string) $value);
    }

    public function text(string $key): string
    {
        return (string) $this->validated($key);
    }
}
