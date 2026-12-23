<?php

namespace App\Modules\PressStock\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M46.04 The item of a paper: how many sheets its ream holds, and from how many reams on it runs low. Added by hand (batch 29). */
class PaperItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['ream', 'low'];
    }

    public function rules(): array
    {
        return ['paper_id' => ['required', 'uuid'], 'ream' => ['required', ...FieldRules::count(1, 1000)], 'low' => ['nullable', ...FieldRules::count(0, 10000)]];
    }

    public function attributes(): array
    {
        return ['low' => __('press_stock.fields.low_reams')] + (array) __('press_stock.fields');
    }
}
