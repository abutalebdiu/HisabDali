<?php

namespace App\Modules\AdSearches\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AdSearches\Models\AdSearch;
use App\Support\FieldRules;

/** M80.15 Name of a kept search and how to hear of new ads. What is looked for is read by AdSearches::read(), which leaves out whatever it does not know. Added by hand (batch 24). */
class AdSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['name'];
    }

    public function rules(): array
    {
        return ['name' => ['nullable', 'string', 'max:60'], 'how' => ['required', ...FieldRules::oneOf(AdSearch::HOW)], 'with_sms' => ['nullable', 'boolean']];
    }

    public function attributes(): array
    {
        return ['name' => __('ad_search.fields.name'), 'how' => __('ad_search.fields.how'), 'with_sms' => __('ad_search.fields.with_sms')];
    }
}
