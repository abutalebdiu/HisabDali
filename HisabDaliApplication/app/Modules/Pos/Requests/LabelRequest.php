<?php

namespace App\Modules\Pos\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Pos\Support\PosSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M14.02 Barcode labels to print: items and how many copies of each, the
 * layout (A4 sheet or a label roll), whether to show the price and of which
 * kind. Bangla digits in copies are accepted. Written by hand (batch 9).
 */
class LabelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['items.*.copies'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $this->merge([
            'items' => array_values(array_filter((array) $this->input('items', []), fn ($r) => is_array($r) && filled($r['item_id'] ?? null))),
            'show_price' => $this->boolean('show_price'),
        ]);
    }

    public function rules(): array
    {
        $max = (int) PosSettings::get('labels.max_copies');

        return [
            'items' => ['required', 'array', 'min:1', 'max:'.(int) PosSettings::get('labels.max_total')],
            'items.*.item_id' => ['required', 'uuid'],
            'items.*.copies' => ['required', ...FieldRules::count(1, $max)],
            'layout' => ['nullable', ...FieldRules::oneOf((array) PosSettings::get('labels.layouts'))],
            'kind' => ['nullable', ...FieldRules::oneOf(PosSettings::kinds())],
            'show_price' => ['boolean'],
            'outlet_id' => ['nullable', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => __('pos.labels.errors.none'),
            'items.min' => __('pos.labels.errors.none'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $total = array_sum(array_map(fn ($r) => (int) $r['copies'], (array) $this->input('items')));
            $max = (int) PosSettings::get('labels.max_total');
            if ($total > $max) {
                $v->errors()->add('items', __('pos.labels.errors.too_many', ['max' => \App\Support\Display::number($max)]));
            }
        });
    }

    public function attributes(): array
    {
        return [
            'items.*.item_id' => __('pos.labels.item'),
            'items.*.copies' => __('pos.labels.copies'),
            'layout' => __('pos.labels.layout'),
            'kind' => __('pos.labels.kind'),
        ];
    }
}
