<?php

namespace App\Modules\FreeInvoices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FreeProjects\Support\Fx;
use App\Support\FieldRules;

/** M47.02 Money of a client that came, or an advance that goes back. "to" is w:<wallet> or a:<account>. Added by hand (batch 29). */
class ReceiptRequest extends FormRequest
{
    private const SUMS = ['minor', 'fee', 'transfer', 'got', 'tax', 'paid'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return [...self::SUMS, 'rate'];
    }

    protected function textFields(): array
    {
        return ['certificate_no', 'note'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'], 'party_id' => ['required', 'uuid'], 'currency' => ['required', ...FieldRules::oneOf(array_keys(Fx::currencies()))], 'day' => ['required', ...FieldRules::businessDate()], 'to' => ['required', 'string', 'regex:/^[wa]:[0-9a-f-]{36}$/'],
            'rate' => ['nullable', ...Fx::rateRules()], 'invoice_ids' => ['nullable', 'array', 'max:200'], 'invoice_ids.*' => ['uuid'], 'advance' => ['nullable', 'boolean'], 'rest_ahead' => ['nullable', 'boolean'], 'project_id' => ['nullable', 'uuid'],
            'certificate_no' => ['nullable', ...FieldRules::shortText(80)], 'certificate_on' => ['nullable', ...FieldRules::businessDate()], 'certificate_got' => ['nullable', 'boolean'], 'note' => ['nullable', ...FieldRules::shortText(150)],
        ] + array_fill_keys(self::SUMS, ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999.99']);
    }

    public function messages(): array
    {
        return ['to.required' => __('free_invoices.errors.account'), 'to.regex' => __('free_invoices.errors.account')];
    }

    public function attributes(): array
    {
        return collect(['minor', 'fee', 'transfer', 'rate'])->mapWithKeys(fn (string $f) => [$f => __('free_receipts.fields.'.$f.'_plain')])->all()
            + collect(['party_id', 'currency', 'day', 'to', 'got', 'tax', 'paid', 'invoice_ids', 'project_id', 'certificate_no', 'certificate_on', 'note'])->mapWithKeys(fn (string $f) => [$f => __('free_receipts.fields.'.$f)])->all();
    }

    /** As Receipts::pay() and Receipts::refund() want it. @return array<string, mixed> */
    public function details(): array
    {
        $sum = fn (string $box) => Fx::minor($this->validated($box));
        [$where, $id] = explode(':', (string) $this->validated('to'));

        return ['minor' => $sum('minor'), 'fee_minor' => (int) $sum('fee'), 'transfer_minor' => (int) $sum('transfer'), 'got_paisa' => (int) $sum('got'), 'tax_paisa' => (int) $sum('tax'), 'paid_paisa' => (int) $sum('paid'), 'wallet_id' => $where === 'w' ? $id : null, 'account_id' => $where === 'a' ? $id : null,
            'invoice_ids' => array_values((array) $this->validated('invoice_ids')), 'advance' => $this->boolean('advance'), 'rest_ahead' => $this->boolean('rest_ahead'), 'certificate_got' => $this->boolean('certificate_got')]
            + $this->safe()->only(['form_key', 'currency', 'day', 'rate', 'project_id', 'certificate_no', 'certificate_on', 'note']);
    }
}
