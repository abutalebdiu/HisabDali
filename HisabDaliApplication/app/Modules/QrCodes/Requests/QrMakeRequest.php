<?php

namespace App\Modules\QrCodes\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Support\QrSettings;
use App\Modules\QrCodes\Support\QrSubjects;
use App\Support\FieldRules;

/** M35.01 Which records get a code. Added by hand (batch 18). */
class QrMakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Somebody who may not see assets does not make a code for one.
        return ! in_array($this->input('kind'), QrCode::KINDS, true) || QrSubjects::maySee((string) $this->input('kind'));
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', ...FieldRules::oneOf(QrCode::KINDS)],
            'subjects' => ['required', 'array', 'max:'.(int) QrSettings::get('make_max')],
            'subjects.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return ['subjects.required' => __('qr_codes.errors.pick_one')];
    }

    public function attributes(): array
    {
        return (array) __('qr_codes.fields');
    }
}
