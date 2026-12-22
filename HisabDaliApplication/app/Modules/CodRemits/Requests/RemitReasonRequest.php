<?php

namespace App\Modules\CodRemits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CodRemits\Support\CodRemitSettings;

/** M18.07 Why a confirmed remit is taken back. Added by hand (batch 16). */
class RemitReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['why'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) CodRemitSettings::get('reason');

        return ['why' => ['required', 'string', 'min:'.$min, 'max:'.$max]];
    }

    public function attributes(): array
    {
        return (array) __('cod_remit.fields');
    }
}
