<?php

namespace App\Modules\ConBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ConBills\Support\BillSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;

/** M45.05 A running bill as the contractor claims it: days, what the work is worth, and pieces of work on wish. Added by hand (batch 28). */
class BillRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['upto', 'this', 'lines.*.quantity', 'lines.*.rate'];
    }

    protected function textFields(): array
    {
        return ['client_ref', 'note', 'lines.*.what', 'lines.*.unit'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        // A row nobody wrote in is no piece of work.
        $this->merge(['lines' => array_values(array_filter(array_filter((array) $this->input('lines'), 'is_array'), fn (array $r) => collect($r)->contains(fn ($v) => filled($v))))]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'], 'billed_on' => ['required', ...FieldRules::businessDate()], 'is_final' => ['nullable', 'boolean'],
            'from_day' => ['nullable', ...FieldRules::businessDate()], 'to_day' => ['nullable', ...FieldRules::businessDate()],
            'upto' => ['nullable', ...FieldRules::money()], 'this' => ['nullable', ...FieldRules::money()], 'over_ok' => ['nullable', 'boolean'],
            'client_ref' => ['nullable', ...FieldRules::shortText(80)], 'note' => ['nullable', ...FieldRules::shortText(300)],
            'lines' => ['nullable', 'array', 'max:'.BillSettings::get('max_lines')],
            'lines.*.what' => ['required', ...FieldRules::shortText(200)], 'lines.*.quantity' => ['required', ...FieldRules::quantity()], 'lines.*.unit' => ['nullable', ...FieldRules::shortText(30)], 'lines.*.rate' => ['required', ...FieldRules::money()],
        ];
    }

    public function attributes(): array
    {
        return collect(['billed_on', 'from_day', 'to_day', 'upto', 'this', 'client_ref', 'note', 'lines'])->mapWithKeys(fn (string $f) => [$f => __('con_bills.fields.'.$f)])->all()
            + collect(['what', 'quantity', 'unit', 'rate'])->mapWithKeys(fn (string $f) => ['lines.*.'.$f => __('con_bills.fields.'.$f)])->all();
    }

    /** As Bills::make() wants it. @return array<string, mixed> */
    public function details(): array
    {
        $paisa = fn (string $f) => blank($this->validated($f)) ? null : Money::toPaisa((string) $this->validated($f));

        return ['upto' => $paisa('upto'), 'this' => $paisa('this'), 'is_final' => $this->boolean('is_final'), 'over_ok' => $this->boolean('over_ok'), 'lines' => array_map(function (array $r) {
            $rate = Money::toPaisa((string) $r['rate']);

            return ['what' => $r['what'], 'quantity' => (string) $r['quantity'], 'unit' => $r['unit'] ?? null, 'rate' => $rate, 'amount' => Num::mulDiv(Num::parse((string) $r['quantity'], Num::QTY), $rate, 1000)];
        }, array_values((array) $this->validated('lines')))] + $this->safe()->except(['lines', 'upto', 'this']);
    }
}
