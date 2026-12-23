<?php

namespace App\Modules\ConMaterials\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Support\FieldRules;

/** M45.04 Rows of item, quantity and unit, as every form of materials has them; a row without a quantity is left out. Added by hand (batch 28). */
abstract class MaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.qty'];
    }

    protected function textFields(): array
    {
        return ['note', 'carried_by', 'vehicle', 'loss_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        // The number of the row stays, so that a message stands at its own row.
        $this->merge(['rows' => array_filter((array) $this->input('rows', []), fn ($r) => is_array($r) && filled($r['qty'] ?? null))]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'note' => ['nullable', ...FieldRules::shortText(200)],
            'rows' => ['required', 'array', 'max:'.(int) ProjectSettings::get('items_max')],
            'rows.*.item_id' => ['required', 'uuid'],
            'rows.*.qty' => ['required', ...FieldRules::quantity()],
            'rows.*.unit_id' => ['nullable', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return ['rows.required' => __('con_materials.errors.no_rows'), 'rows.*.item_id.required' => __('con_materials.errors.item')];
    }

    public function attributes(): array
    {
        $f = (array) __('con_materials.fields');

        return $f + ['rows.*.item_id' => $f['item'], 'rows.*.qty' => $f['qty'], 'rows.*.unit_id' => $f['unit']];
    }

    /** @return array<string, mixed> as Support\Materials takes it */
    public function details(): array
    {
        $v = $this->validated();

        return ['form_key' => strtolower((string) $v['form_key']), 'day' => (string) $v['day'], 'note' => $v['note'] ?? null, 'rows' => $this->rows()];
    }

    /** @return array<int, array{item_id: string, qty: string, unit_id: ?string}> */
    protected function rows(): array
    {
        return array_map(fn (array $r) => ['item_id' => (string) $r['item_id'], 'qty' => (string) $r['qty'], 'unit_id' => ($r['unit_id'] ?? '') ?: null, 'part' => $r['part'] ?? null], (array) $this->validated('rows'));
    }
}
