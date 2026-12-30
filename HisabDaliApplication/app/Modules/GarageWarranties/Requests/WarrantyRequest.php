<?php

namespace App\Modules\GarageWarranties\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\GarageWarranties\Support\Cover;

/** M84.05 The warranties of a bill on a page of their own: the same fields as at the bill. Added by hand (batch 47). */
class WarrantyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return Cover::numericFields();
    }

    protected function textFields(): array
    {
        return ['warranty.*.words'];
    }

    public function rules(): array
    {
        return Cover::rules();
    }

    public function attributes(): array
    {
        return Cover::attributes();
    }
}
