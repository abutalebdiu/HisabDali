<?php

namespace App\Modules\Quotations\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Sales\Support\SalesSettings;
use App\Support\FieldRules;

/**
 * M12.07 Advance on an order: date, money accounts and amounts, a note.
 * It is saved as a normal collection voucher (SalesService::createCollection).
 * Added by hand.
 */
class QuotationAdvanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['voucher_date', 'payments.*.amount'];
    }

    protected function textFields(): array
    {
        return ['notes'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $this->merge([
            'payments' => array_values(array_filter((array) $this->input('payments', []), fn ($r) => is_array($r) && filled($r['amount'] ?? null))),
        ]);
    }

    public function rules(): array
    {
        return [
            'voucher_date' => ['required', ...FieldRules::businessDate()],
            'payments' => ['required', 'array', 'min:1', 'max:'.(int) SalesSettings::get('max_payment_lines')],
            'payments.*.account_id' => ['required', 'uuid'],
            'payments.*.amount' => ['required', ...FieldRules::money()],
            'notes' => ['nullable', ...FieldRules::longText(500)],
        ];
    }

    public function messages(): array
    {
        return [
            'payments.required' => __('quotations.errors.advance_amount'),
            'payments.min' => __('quotations.errors.advance_amount'),
        ];
    }

    public function attributes(): array
    {
        return [
            'voucher_date' => __('quotations.advance.date'),
            'payments.*.account_id' => __('quotations.invoice.payment_account'),
            'payments.*.amount' => __('quotations.invoice.payment_amount'),
            'notes' => __('quotations.fields.notes'),
        ];
    }
}
