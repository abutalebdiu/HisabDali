<?php

namespace App\Modules\QrCodes\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\QrCodes\Support\QrSettings;
use App\Support\FieldRules;

/** M35.02 Why HisabDali stops a code; the owner reads it. Added by hand (batch 18). */
class QrStopRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$least, $most] = (array) QrSettings::get('reason');

        return ['reason' => ['required', 'min:'.$least, ...FieldRules::shortText($most)]];
    }

    public function attributes(): array
    {
        return (array) __('qr_codes.fields');
    }
}
