<?php

namespace App\Modules\ConBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ConBills\Models\ConSecurity;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M45.05 Security that is given: money, or a guarantee of a bank; on change only its days and papers. Added by hand (batch 28). */
class SecurityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount'];
    }

    protected function textFields(): array
    {
        return ['bank', 'number', 'note'];
    }

    public function rules(): array
    {
        $new = $this->route('security') === null;

        return [
            'ends_on' => ['nullable', ...FieldRules::planDate()], 'bank' => ['nullable', ...FieldRules::shortText(100)], 'number' => ['nullable', ...FieldRules::shortText(80)], 'note' => ['nullable', ...FieldRules::shortText(300)],
        ] + ($new ? [
            'form_key' => ['required', 'uuid'], 'project_id' => ['required', 'uuid'], 'kind' => ['required', ...FieldRules::oneOf(ConSecurity::KINDS)], 'form' => ['required', ...FieldRules::oneOf(ConSecurity::FORMS)],
            'amount' => ['required', ...FieldRules::money()], 'given_on' => ['required', ...FieldRules::businessDate()], 'account_id' => ['nullable', 'uuid', 'required_if:form,money'],
        ] : []);
    }

    public function attributes(): array
    {
        return collect(['project_id', 'kind', 'form', 'amount', 'given_on', 'ends_on', 'account_id', 'bank', 'number', 'note'])->mapWithKeys(fn (string $f) => [$f => __('con_bills.security.fields.'.$f)])->all();
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        $data = $this->validated();
        isset($data['amount']) && $data['amount'] = Money::toPaisa((string) $data['amount']);

        return $data;
    }
}
