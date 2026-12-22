<?php

namespace App\Modules\AiDrafts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AiDrafts\Support\AiDraftSettings;
use App\Modules\AiDrafts\Support\PhotoReading;
use App\Support\Display;
use App\Support\FieldRules;

/**
 * M36.03 The photos of one paper to draft from. Added by hand (batch 11):
 * 1 to max_pages pictures, what the paper is, and the tick that the person
 * knows the picture goes to the AI service as it is (asked every time).
 */
class AiPhotoDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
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
        $side = (int) AiDraftSettings::get('photo.upload_max_side');

        return [
            'photos' => ['required', 'array', 'min:1', 'max:'.(int) AiDraftSettings::get('photo.max_pages')],
            'photos.*' => ['required', 'file', 'image', 'mimes:'.implode(',', AiDraftSettings::list('photo.mimes')),
                'max:'.(int) AiDraftSettings::get('photo.max_kb'), 'dimensions:max_width='.$side.',max_height='.$side],
            'paper' => ['required', ...FieldRules::oneOf(PhotoReading::PAPERS)],
            'notice' => ['accepted'],
            'same_is_fine' => ['nullable', 'boolean'],
            'client_request_id' => ['nullable', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return [
            'photos' => __('ai_photos.fields.photos'),
            'photos.*' => __('ai_photos.fields.photos'),
            'paper' => __('ai_photos.fields.paper'),
            'notice' => __('ai_photos.fields.notice'),
        ];
    }

    public function messages(): array
    {
        $kind = __('ai_photos.errors.kind');
        $big = __('ai_photos.errors.too_big', ['mb' => Display::number((string) round((int) AiDraftSettings::get('photo.max_kb') / 1024))]);

        return [
            'photos.required' => __('ai_photos.errors.required'),
            'photos.max' => __('ai_photos.errors.too_many', ['n' => Display::number((string) AiDraftSettings::get('photo.max_pages'))]),
            'photos.*.image' => $kind,
            'photos.*.mimes' => $kind,
            'photos.*.max' => $big,
            'photos.*.uploaded' => $big,
            'photos.*.dimensions' => $big,
            'notice.accepted' => __('ai_photos.errors.notice'),
        ];
    }
}
