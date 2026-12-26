<?php

namespace App\Modules\ClothGoods\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M62.01 Quantities typed in the grid: goods that came (the purchase form follows), or what is in the shop already. Added by hand (batch 37). */
class ClothQtyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty.*', 'rate'];
    }

    public function opening(): bool
    {
        return $this->routeIs('panel.cloth_goods.opening.store');
    }

    public function rules(): array
    {
        return [
            'qty' => ['required', 'array', 'max:1000'],
            // An empty box and a zero both mean: none of this size.
            'qty.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:9999999'],
            'rate' => [$this->opening() ? 'required' : 'nullable', 'numeric', 'decimal:0,2', $this->opening() ? 'min:0.01' : 'min:0', 'max:999999999.99'],
            'day' => $this->opening() ? ['required', ...FieldRules::businessDate()] : ['prohibited'],
            'store_id' => $this->opening() ? ['nullable', 'uuid', Rule::in(array_keys(Stores::options(CurrentBusiness::get())))] : ['prohibited'],
        ];
    }

    /** @return array<string, string> variant id => quantity, only what is above zero */
    public function quantities(): array
    {
        return array_filter(array_map(strval(...), (array) $this->validated('qty')), fn (string $q) => (float) $q > 0);
    }

    public function attributes(): array
    {
        return ['qty.*' => __('cloth_goods.fields.qty')] + array_map(strval(...), (array) __('cloth_goods.fields'));
    }
}
