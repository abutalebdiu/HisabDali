<?php

namespace App\Modules\BakeBatches\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BakeGoods\Support\BakeSettings;
use App\Modules\BakeRecipes\Requests\BakeRecipeRequest;
use App\Modules\Stock\Support\Num;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * M67.02 What was made on a day: a quantity for each good (rows by item id),
 * and on the second page what was really used. Goods without a quantity are
 * left out. Added by hand (batch 40).
 */
class BakeBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.qty', 'rows.*.lines.*.qty'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $filled = fn (mixed $v) => is_array($v) || (is_numeric($v) ? (float) $v !== 0.0 : filled($v));
        $rows = array_filter(is_array($this->input('rows')) ? $this->input('rows') : [], fn (mixed $r, int|string $id) => Str::isUuid($id) && is_array($r) && $filled($r['qty'] ?? null), ARRAY_FILTER_USE_BOTH);

        foreach ($rows as $id => $r) {
            // The number of the row stays, so that a message stands at its own row.
            isset($r['lined']) && $rows[$id]['lines'] = array_filter((array) ($r['lines'] ?? []), fn ($l) => is_array($l) && filled($l['item_id'] ?? null) && $filled($l['qty'] ?? null));
        }

        $this->merge(['rows' => $rows, 'day' => is_string($this->input('day')) ? trim((string) BanglaInput::digits($this->input('day'))) : $this->input('day')]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'rows' => ['required', 'array', 'max:500'],
            'rows.*.qty' => ['required', ...FieldRules::quantity(), 'max:'.BakeSettings::get('qty_max')],
            'rows.*.lined' => ['nullable', 'in:1'],
            'rows.*.maker_party_id' => ['nullable', 'uuid'],
            'maker_party_id' => ['nullable', 'uuid'],
            'note' => ['nullable', ...FieldRules::shortText(200)],
            'look' => ['nullable', 'in:1'],
        ] + BakeRecipeRequest::lineRules('rows.*.lines', (int) BakeSettings::get('recipe_max') + (int) BakeSettings::get('free_rows'));
    }

    /** By item id, as Batches::writeMany takes them. @return array<string, array<string, mixed>> */
    public function rows(): array
    {
        return array_map(fn (array $r) => ['qty' => Num::parse((string) $r['qty'], Num::QTY), 'lines' => isset($r['lined']) ? (array) ($r['lines'] ?? []) : null, 'maker_party_id' => ($r['maker_party_id'] ?? null) ?: null], $this->validated('rows'));
    }

    /** What the second page needs to know. @return array<string, mixed> */
    public function forReview(): array
    {
        return array_filter(['day' => $this->validated('day'), 'qty' => array_map(fn (array $r) => (string) $r['qty'], $this->validated('rows')), 'maker' => $this->validated('maker_party_id'), 'note' => $this->validated('note')]);
    }

    /** @return array<string, mixed> */
    public function common(): array
    {
        return Arr::only($this->validated(), ['form_key', 'day', 'note', 'maker_party_id']);
    }

    public function messages(): array
    {
        return ['rows.required' => __('bake_batches.errors.nothing')];
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('bake_batches.fields'));

        return $f + ['rows.*.qty' => $f['qty'], 'rows.*.maker_party_id' => $f['maker_party_id'], 'rows.*.lines.*.item_id' => $f['line_item'], 'rows.*.lines.*.qty' => $f['line_qty'], 'rows.*.lines.*.unit_id' => $f['line_unit']];
    }
}
