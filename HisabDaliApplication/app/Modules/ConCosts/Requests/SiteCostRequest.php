<?php

namespace App\Modules\ConCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ConCosts\Support\Costs;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M45.02 A cost of a site. Added by hand (batch 28). */
class SiteCostRequest extends FormRequest
{
    public const PAID = ['all', 'none', 'part'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'paid_now', 'qty', 'rate'];
    }

    protected function textFields(): array
    {
        return ['what', 'party_name', 'machine', 'note', 'receipt_no'];
    }

    public function rules(): array
    {
        $hire = $this->input('kind') === Costs::HIRE;

        return [
            'form_key' => ['required', 'uuid'],
            'project_id' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(Costs::KINDS)],
            'account_id' => ['nullable', 'uuid', 'required_if:kind,'.Costs::HEADING],
            'what' => [$hire || $this->input('kind') === Costs::HEADING ? 'nullable' : 'required', ...FieldRules::shortText(120)],
            // For a machine the sum may come from its time and rate, or there is none: it is the business's own.
            'amount' => [$hire ? 'nullable' : 'required', ...FieldRules::money()],
            'paid' => ['required', ...FieldRules::oneOf(self::PAID)],
            'paid_now' => ['nullable', 'required_if:paid,part', ...FieldRules::money()],
            'payment_account_id' => ['nullable', 'uuid'],
            'party_id' => ['nullable', 'uuid'],
            'party_name' => ['nullable', ...FieldRules::shortText(100), 'min:2'],
            'day' => ['required', ...FieldRules::businessDate()],
            'note' => ['nullable', ...FieldRules::shortText(200)],
            'receipt_no' => ['nullable', ...FieldRules::shortText(40)],
            'machine' => ['nullable', ...FieldRules::shortText(120)],
            'asset_id' => ['nullable', 'uuid'],
            'qty' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999'],
            'per' => ['nullable', ...FieldRules::oneOf((array) ProjectSettings::get('machine_per'))],
            'rate' => ['nullable', ...FieldRules::money()],
        ];
    }

    public function attributes(): array
    {
        return (array) __('con_costs.fields');
    }

    public function messages(): array
    {
        return ['account_id.required_if' => __('con_costs.errors.heading'), 'paid_now.required_if' => __('con_costs.errors.paid_now')];
    }

    /** The own machine worked, nothing was paid for it. */
    public function isOwnMachine(): bool
    {
        $v = $this->validated();

        return $v['kind'] === Costs::HIRE && filled($v['asset_id'] ?? null) && blank($v['amount'] ?? null) && blank($v['rate'] ?? null);
    }

    /** @return array<string, mixed> for Costs::create and Costs::ownMachine */
    public function details(): array
    {
        $v = $this->validated();
        $paisa = fn (string $key) => filled($v[$key] ?? null) ? Money::toPaisa((string) $v[$key]) : null;

        return ['form_key' => strtolower((string) $v['form_key']), 'amount_paisa' => $paisa('amount'), 'rate_paisa' => $paisa('rate'), 'paid_paisa' => match ($v['paid']) {
            'all' => null, 'none' => 0, default => $paisa('paid_now')
        }] + array_map(fn ($k) => $v[$k] ?? null, array_combine($keys = ['kind', 'account_id', 'what', 'payment_account_id', 'party_id', 'party_name', 'day', 'note', 'receipt_no', 'machine', 'asset_id', 'qty', 'per'], $keys));
    }
}
