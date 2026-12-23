<?php

namespace App\Modules\FreeInvoices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FreeInvoices\Support\Invoices;
use App\Modules\FreeProjects\Support\Fx;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M47.02 A draft of an invoice. A line without words and without a price is left out. Added by hand (batch 29). */
class InvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*.qty', 'lines.*.price', 'discount'];
    }

    protected function textFields(): array
    {
        return ['lines.*.words', 'note'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'], 'party_id' => ['required', 'uuid'], 'project_id' => ['nullable', 'uuid'], 'currency' => ['required', ...FieldRules::oneOf(array_keys(Fx::currencies()))],
            'lines' => ['required', 'array', 'max:'.Invoices::MAX_LINES], 'lines.*' => ['array'], 'lines.*.words' => ['nullable', ...FieldRules::shortText(300)], 'lines.*.qty' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999.99'], 'lines.*.price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999.99'], 'lines.*.keep' => ['nullable', 'uuid'],
            'discount' => ['nullable', ...FieldRules::moneyOrZero()], 'language' => ['required', ...FieldRules::oneOf(['bn', 'en'])], 'show_taka' => ['nullable', 'boolean'], 'note' => ['nullable', ...FieldRules::longText(1000)], 'due_on' => ['nullable', ...FieldRules::planDate()],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            foreach ((array) $this->input('lines') as $i => $line) {
                if (! is_array($line)) {
                    continue;
                }

                filled($line['words'] ?? null) && blank($line['price'] ?? null) && $v->errors()->add("lines.$i.price", __('free_invoices.errors.price'));
                blank($line['words'] ?? null) && filled($line['price'] ?? null) && blank($line['keep'] ?? null) && $v->errors()->add("lines.$i.words", __('free_invoices.errors.words'));
            }
        });
    }

    public function attributes(): array
    {
        return collect(['party_id', 'project_id', 'currency', 'lines', 'discount', 'note', 'language', 'due_on', 'show_taka'])->mapWithKeys(fn (string $f) => [$f => __('free_invoices.fields.'.$f)])->all()
            + ['lines.*.words' => __('free_invoices.fields.words'), 'lines.*.qty' => __('free_invoices.fields.qty'), 'lines.*.price' => __('free_invoices.fields.price')];
    }

    /** As Invoices::draft() wants it. @return array<string, mixed> */
    public function details(): array
    {
        $lines = collect((array) $this->validated('lines'))->filter(fn ($l) => is_array($l) && filled($l['words'] ?? null))->values()
            ->map(fn (array $l) => ['words' => $l['words'], 'qty' => blank($l['qty'] ?? null) ? '1' : (string) $l['qty'], 'price_minor' => (int) Fx::minor((string) $l['price']), 'keep' => $l['keep'] ?? null])->all();

        return ['lines' => $lines, 'discount_minor' => (int) Fx::minor($this->validated('discount')), 'show_taka' => $this->boolean('show_taka')] + $this->safe()->only(['form_key', 'party_id', 'project_id', 'currency', 'language', 'note', 'due_on']);
    }
}
