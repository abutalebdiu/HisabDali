<?php

namespace App\Modules\RestRecipes\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BakeRecipes\Requests\BakeRecipeRequest;
use App\Modules\RestMenu\Support\MenuSettings;
use App\Support\FieldRules;

/** M82.03 The raw material for so many plates of a dish; empty rows are nothing. The rows are those of a bakery (M67.01). Added by hand (batch 46). */
class RestRecipeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['yield_qty', 'lines.*.qty'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['lines' => array_filter((array) $this->input('lines', []), fn ($r) => is_array($r) && (filled($r['item_id'] ?? null) || filled($r['qty'] ?? null)))]);
    }

    public function rules(): array
    {
        return [
            'yield_qty' => ['required', ...FieldRules::quantity(), 'gt:0', 'max:'.MenuSettings::get('qty_max')],
            'method' => ['nullable', ...FieldRules::longText(2000)],
        ] + BakeRecipeRequest::lineRules('lines', (int) MenuSettings::get('recipe_max'));
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('bake_recipes.fields'));

        return ['yield_qty' => (string) __('rest_recipes.fields.yield_qty'), 'method' => $f['method'], 'lines' => $f['lines'], 'lines.*.item_id' => $f['line_item'], 'lines.*.qty' => $f['line_qty'], 'lines.*.unit_id' => $f['line_unit']];
    }
}
