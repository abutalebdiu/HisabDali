<?php

namespace App\Modules\ServiceWarranty\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceWarranty\Models\GoodsLine;
use App\Support\FieldRules;

/** M81.13 The buyer looks the goods over: arrived, missing or broken, for each thing. Added by hand (batch 24). */
class CheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['results' => ['required', 'array', 'max:200'], 'results.*.result' => ['nullable', ...FieldRules::oneOf(GoodsLine::RESULTS)], 'results.*.note' => ['nullable', ...FieldRules::shortText(200)]];
    }

    /** @return array<string, array{result: string, note?: ?string}> */
    public function results(): array
    {
        return (array) $this->validated('results');
    }

    public function attributes(): array
    {
        return ['results' => __('service_warranty.goods.things'), 'results.*.result' => __('service_warranty.goods.check'), 'results.*.note' => __('service_warranty.goods.result_note')];
    }
}
