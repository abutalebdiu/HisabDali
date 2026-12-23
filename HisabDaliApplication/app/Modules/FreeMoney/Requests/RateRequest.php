<?php

namespace App\Modules\FreeMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FreeProjects\Support\Fx;
use App\Support\FieldRules;

/** M47.03 A rate somebody writes down. Added by hand (batch 29). */
class RateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rate'];
    }

    protected function textFields(): array
    {
        return ['source'];
    }

    public function rules(): array
    {
        return ['currency' => ['required', ...FieldRules::oneOf(array_keys(array_diff_key(Fx::currencies(), [Fx::TAKA => 0])))], 'day' => ['required', ...FieldRules::businessDate()], 'rate' => ['required', ...Fx::rateRules()], 'source' => ['nullable', ...FieldRules::shortText(100)]];
    }

    public function attributes(): array
    {
        return collect(['currency', 'day', 'rate', 'source'])->mapWithKeys(fn (string $f) => [$f => __('free_money.fields.'.$f)])->all();
    }
}
