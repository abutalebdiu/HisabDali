<?php

namespace App\Modules\CropUses\Requests;

use App\Http\Requests\FormRequest;

/** M08.05 "বাতিল" of an other use: a reason of 10–250 characters (MSG-M08.05-06). Added by hand (batch 8). */
class CropUseReverseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:10', 'max:250']];
    }

    public function attributes(): array
    {
        return ['reason' => __('crop_uses.fields.reason')];
    }
}
