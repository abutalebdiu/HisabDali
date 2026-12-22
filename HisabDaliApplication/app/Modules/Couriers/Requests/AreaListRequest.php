<?php

namespace App\Modules\Couriers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Couriers\Support\CourierSettings;
use App\Support\Display;

/** M19.04 A courier's list of places as CSV or Excel. Added by hand (batch 17). */
class AreaListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['file' => ['required', 'file', 'extensions:csv,xlsx', 'max:'.(int) CourierSettings::get('area_kb')]];
    }

    public function messages(): array
    {
        return ['file.extensions' => __('imports.errors.bad_type'), 'file.max' => __('imports.errors.too_large', ['max' => Display::number((int) CourierSettings::get('area_kb'))])];
    }

    public function attributes(): array
    {
        return ['file' => __('couriers.areas.file')];
    }
}
