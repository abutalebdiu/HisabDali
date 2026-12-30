<?php

namespace App\Modules\FishDaily\Requests;

use App\Support\FieldRules;

/** M85.03 So many fish weighed together so many kilos (or grams). Added by hand (batch 47). */
class FishWeightRequest extends PondForm
{
    protected function numericFields(): array
    {
        return ['pieces', 'kilos'];
    }

    public function rules(): array
    {
        return ['batch' => ['required', 'uuid'], 'kind_id' => ['nullable', 'uuid'], 'pieces' => ['required', ...FieldRules::count(1, 100000)], 'kilos' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:100000'], 'in' => ['required', ...FieldRules::oneOf(['kg', 'gram'])]]
            + array_intersect_key($this->pondRules(), array_flip(['form_key', 'done_on']));
    }

    /** @return array<string, mixed> with the weight in kilos */
    public function values(): array
    {
        $v = $this->validated();

        return ['kilos' => (float) $v['kilos'] / ($v['in'] === 'gram' ? 1000 : 1)] + $v;
    }
}
