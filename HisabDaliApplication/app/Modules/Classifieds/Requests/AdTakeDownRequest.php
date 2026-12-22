<?php

namespace App\Modules\Classifieds\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Classifieds\Support\AdSettings;

/** M80.02 Why an ad is taken down; the poster reads it. Added by hand (batch 19). */
class AdTakeDownRequest extends FormRequest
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
        [$least, $most] = (array) AdSettings::get('reason');

        return ['reason' => ['required', 'string', 'min:'.$least, 'max:'.$most]];
    }

    public function attributes(): array
    {
        return ['reason' => __('classifieds.fields.reason')];
    }
}
