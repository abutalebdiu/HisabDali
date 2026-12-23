<?php

namespace App\Modules\PressOutside\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PressOutside\Models\PressOutsideRow;
use App\Support\FieldRules;

/** M46.05 The price of one row; empty takes it away. Added by hand (batch 29). */
class PriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['price'];
    }

    public function rules(): array
    {
        return ['price' => ['nullable', ...FieldRules::money(), 'max:99999999'], 'basis' => ['nullable', 'required_with:price', ...FieldRules::oneOf(PressOutsideRow::BASES)]];
    }

    public function attributes(): array
    {
        return (array) __('press_outside.fields');
    }
}
