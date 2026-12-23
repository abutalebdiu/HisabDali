<?php

namespace App\Modules\FarmCases\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CropPhotos\Requests\PictureRules;
use App\Modules\FarmCases\Support\CaseSettings;

/** M27.04 The farmer writes back: words, pictures or both. Added by hand (batch 25). */
class CaseReplyRequest extends FormRequest
{
    use PictureRules;

    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['body'];
    }

    public function rules(): array
    {
        return $this->pictureRules((int) CaseSettings::get('photos'), false) + [
            'body' => ['nullable', 'required_without:photos', 'string', 'max:'.((array) CaseSettings::get('question'))[1]],
            'form_key' => ['nullable', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return ['body' => __('farm_cases.message')];
    }

    public function messages(): array
    {
        return $this->pictureMessages((int) CaseSettings::get('photos')) + ['body.required_without' => __('farm_cases.errors.empty')];
    }
}
