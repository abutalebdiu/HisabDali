<?php

namespace App\Modules\AiDrafts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AiDrafts\Support\PhotoReading;
use App\Support\FieldRules;

/** M36.03 Read the same photos again as another kind of paper. Added by hand (batch 11). */
class AiPhotoAgainRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return [];
    }

    protected function mobileFields(): array
    {
        return [];
    }

    protected function textFields(): array
    {
        return [];
    }

    public function rules(): array
    {
        return ['paper' => ['required', ...FieldRules::oneOf(PhotoReading::PAPERS)]];
    }

    public function attributes(): array
    {
        return ['paper' => __('ai_photos.fields.paper')];
    }
}
