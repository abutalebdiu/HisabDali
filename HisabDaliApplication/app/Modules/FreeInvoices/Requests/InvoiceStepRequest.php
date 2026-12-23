<?php

namespace App\Modules\FreeInvoices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\FieldRules;

/** M47.02 The small forms: issue an invoice, take it back, pay it from an advance, sent or not, the paper of the bank, the rules. The last word of the route says which. Added by hand (batch 29). */
class InvoiceStepRequest extends FormRequest
{
    private const BOXES = [
        'issue' => ['day', 'rate', 'due_on'],
        'cancel' => ['why', 'keep_money'],
        'reverse' => ['why'],
        'copy' => ['form_key'],
        'use' => ['form_key', 'day', 'minor'],
        'sent' => ['sent'],
        'paper' => ['certificate_no', 'certificate_on', 'certificate_got'],
        'save' => ['due_days', 'pay_bn', 'pay_en', 'late_notice'],
    ];

    public function authorize(): bool
    {
        return true;
    }

    public function step(): string
    {
        return (string) last(explode('.', (string) $this->route()?->getName()));
    }

    protected function numericFields(): array
    {
        return ['rate', 'minor', 'due_days'];
    }

    protected function textFields(): array
    {
        return ['why', 'certificate_no', 'pay_bn', 'pay_en'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $all = [
            'day' => ['required', ...FieldRules::businessDate()], 'rate' => ['nullable', ...Fx::rateRules()], 'due_on' => ['nullable', ...FieldRules::planDate()], 'why' => ['required', 'string', 'min:'.$min, 'max:'.min($max, 200)], 'keep_money' => ['nullable', 'boolean'],
            'form_key' => ['required', 'uuid'], 'minor' => ['nullable', ...FieldRules::money()], 'sent' => ['required', 'boolean'],
            'certificate_no' => ['nullable', ...FieldRules::shortText(80)], 'certificate_on' => ['nullable', ...FieldRules::businessDate()], 'certificate_got' => ['nullable', 'boolean'],
            'due_days' => ['required', ...FieldRules::count(0, 365)], 'pay_bn' => ['nullable', ...FieldRules::longText(600)], 'pay_en' => ['nullable', ...FieldRules::longText(600)], 'late_notice' => ['nullable', 'boolean'],
        ];

        return array_intersect_key($all, array_flip(self::BOXES[$this->step()] ?? []));
    }

    public function attributes(): array
    {
        return ['day' => __($this->step() === 'use' ? 'free_receipts.fields.day' : 'free_invoices.fields.day'), 'rate' => __('free_invoices.fields.rate_plain'), 'due_on' => __('free_invoices.fields.due_on'), 'why' => __('free_invoices.fields.why'), 'minor' => __('free_invoices.one.advance_minor'),
            'certificate_no' => __('free_receipts.fields.certificate_no'), 'certificate_on' => __('free_receipts.fields.certificate_on'), 'due_days' => __('free_invoices.settings.due_days'), 'pay_bn' => __('free_invoices.settings.pay_bn'), 'pay_en' => __('free_invoices.settings.pay_en')];
    }
}
