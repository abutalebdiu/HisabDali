<?php

namespace App\Modules\YearClose\Requests;

use App\Http\Requests\FormRequest;

/** M13.20 The first month of the fiscal year, 1 to 12. Added by hand (batch 21). */
class StartMonthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['month'];
    }

    public function rules(): array
    {
        return ['month' => ['required', 'integer', 'between:1,12']];
    }

    public function attributes(): array
    {
        return ['month' => __('year_close.fields.month')];
    }
}
