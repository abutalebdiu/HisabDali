<?php

namespace App\Modules\Quotations\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Sales\Support\SalesSettings;
use App\Support\FieldRules;

/**
 * M12.07 "Make invoice" from an order: the sale date, the quantity of each
 * order line to sell now (empty = not now) and its store, money received
 * now, a note and, when a due goes over the buyer's credit limit, the
 * reason (M10.06). Quantities left and stores are checked again in
 * QuotationInvoicer and SalesService. Added by hand.
 */
class QuotationInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['voucher_date', 'lines.*.qty', 'payments.*.amount'];
    }

    protected function textFields(): array
    {
        return ['notes', 'override_reason', 'site_over'];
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
            'lines' => ['required', 'array'],
            'lines.*.qty' => ['nullable', ...FieldRules::quantity()],
            'lines.*.stock_location_id' => ['nullable', 'uuid'],
            'payments' => ['array', 'max:'.(int) SalesSettings::get('max_payment_lines')],
            'payments.*.account_id' => ['required', 'uuid'],
            'payments.*.amount' => ['required', ...FieldRules::money()],
            'notes' => ['nullable', ...FieldRules::longText(500)],
            'override_reason' => ['nullable', ...FieldRules::shortText(200)],
            'site_over' => ['nullable', 'min:3', ...FieldRules::shortText(200)], // batch 39 (M64.05)
        ];
    }

    public function attributes(): array
    {
        return [
            'voucher_date' => __('quotations.invoice.date'),
            'lines.*.qty' => __('quotations.invoice.qty_now'),
            'lines.*.stock_location_id' => __('quotations.invoice.store'),
            'payments.*.account_id' => __('quotations.invoice.payment_account'),
            'payments.*.amount' => __('quotations.invoice.payment_amount'),
            'notes' => __('quotations.fields.notes'),
            'override_reason' => __('parties.credit.override_reason'),
            'site_over' => __('site_credits.sale.over'),
        ];
    }

    /** The data QuotationInvoicer::invoice takes. */
    public function serviceData(): array
    {
        $v = $this->validated();

        return [
            'voucher_date' => $v['voucher_date'],
            'lines' => $v['lines'],
            'payments' => $v['payments'] ?? [],
            'notes' => $v['notes'] ?? null,
            'override_reason' => $v['override_reason'] ?? null,
            'site_over' => $v['site_over'] ?? null,
        ];
    }
}
