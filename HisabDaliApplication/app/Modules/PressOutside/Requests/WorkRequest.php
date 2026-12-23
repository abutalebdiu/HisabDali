<?php

namespace App\Modules\PressOutside\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\PressOutside\Models\PressOutsideRow;
use App\Modules\PressOutside\Support\Outside;
use App\Modules\PressRates\Support\PressSettings;
use App\Support\FieldRules;

/** M46.05 Work given to a supplier: rows of job, kind, how many, and the price for who may see it. Digits in Bangla or English; an empty row is left out. Added by hand (batch 29). */
class WorkRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.sent', 'rows.*.price'];
    }

    protected function mobileFields(): array
    {
        return ['supplier_mobile'];
    }

    protected function textFields(): array
    {
        return ['supplier_name', 'note', 'rows.*.what'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $said = fn ($r) => is_array($r) && array_filter(array_intersect_key($r, ['job_id' => 1, 'kind' => 1, 'what' => 1, 'sent' => 1, 'price' => 1]), filled(...)) !== [];
        // The number of the row stays, so that a message stands at its own row.
        $this->merge(['rows' => array_filter((array) $this->input('rows', []), $said)]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'party_id' => ['nullable', 'uuid'],
            'supplier_name' => ['nullable', 'required_without:party_id', 'min:2', ...FieldRules::shortText(100)],
            'supplier_mobile' => ['nullable', ...FieldRules::mobile()],
            'day' => ['required', ...FieldRules::businessDate()],
            'due_on' => ['nullable', ...FieldRules::planDate(), 'after_or_equal:day'],
            'note' => ['nullable', ...FieldRules::shortText(300)],
            'rows' => ['required', 'array', 'max:'.(int) PressSettings::get('outside_rows')],
            'rows.*.job_id' => ['nullable', 'uuid'],
            'rows.*.kind' => ['nullable', ...FieldRules::shortText(60)],
            'rows.*.what' => ['nullable', ...FieldRules::shortText(120)],
            'rows.*.sent' => ['required', ...FieldRules::count(1, (int) PressSettings::get('quantity_max'))],
            'rows.*.price' => ['nullable', ...FieldRules::money(), 'max:99999999'],
            'rows.*.basis' => ['nullable', 'required_with:rows.*.price', ...FieldRules::oneOf(PressOutsideRow::BASES)],
        ];
    }

    public function messages(): array
    {
        return ['rows.required' => __('press_outside.errors.no_rows'), 'supplier_name.required_without' => __('press_outside.errors.supplier')];
    }

    public function attributes(): array
    {
        $f = (array) __('press_outside.fields');

        return $f + ['rows.*.job_id' => $f['job_id'], 'rows.*.kind' => $f['kind'], 'rows.*.what' => $f['what'], 'rows.*.sent' => $f['sent'], 'rows.*.price' => $f['price'], 'rows.*.basis' => $f['basis']];
    }

    /** @return array<string, mixed> as Support\Outside::give() takes it; a price only of who may write one */
    public function details(): array
    {
        $v = $this->validated();
        $money = Outside::seesMoney();
        $rows = array_map(fn (array $r) => ['price_paisa' => $money && filled($r['price'] ?? null) ? Money::toPaisa((string) $r['price']) : null] + $r, $v['rows']);

        return ['form_key' => strtolower((string) $v['form_key']), 'rows' => $rows] + $v;
    }
}
