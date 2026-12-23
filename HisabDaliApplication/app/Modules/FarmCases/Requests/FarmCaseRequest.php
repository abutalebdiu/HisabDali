<?php

namespace App\Modules\FarmCases\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CropPhotos\Models\CropPhoto;
use App\Modules\CropPhotos\Requests\PictureRules;
use App\Modules\CropPhotos\Support\PlantChoice;
use App\Modules\FarmCases\Support\CaseSettings;
use App\Support\FieldRules;

/** M27.04 A question to an expert. The place is never asked: it comes from the field or the business. Added by hand (batch 25). */
class FarmCaseRequest extends FormRequest
{
    use PictureRules;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['began_days'];
    }

    protected function textFields(): array
    {
        return ['question', 'tried'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) CaseSettings::get('question');

        return $this->pictureRules((int) CaseSettings::get('photos'), false) + [
            'plant' => ['required', 'string', fn (string $a, mixed $v, \Closure $fail) => PlantChoice::resolve($v) === null ? $fail(__('crop_photos.errors.plant')) : null],
            'plant_part' => ['nullable', ...FieldRules::oneOf(CropPhoto::PARTS)],
            'began_days' => ['nullable', ...FieldRules::count(0, (int) CaseSettings::get('began_max'))],
            'question' => ['required', 'string', 'min:'.$min, 'max:'.$max],
            'tried' => ['nullable', 'string', 'max:'.(int) CaseSettings::get('tried_max')],
            // Only a look of the open business (its global scope).
            'crop_photo_id' => ['nullable', 'uuid', fn (string $a, mixed $v, \Closure $fail) => CropPhoto::query()->whereKey($v)->exists() ? null : $fail(__('farm_cases.errors.look_gone'))],
            'form_key' => ['required', 'uuid'],
        ];
    }

    /** @return array{crop_id: string, operation_id: ?string, crop_photo_id: ?string, plant_part: ?string, began_days: ?int, question: string, tried: ?string, form_key: string} */
    public function values(): array
    {
        $v = $this->validated();

        return PlantChoice::resolve($v['plant']) + [
            'crop_photo_id' => $v['crop_photo_id'] ?? null, 'plant_part' => $v['plant_part'] ?? null, 'began_days' => isset($v['began_days']) ? (int) $v['began_days'] : null,
            'question' => (string) $v['question'], 'tried' => $v['tried'] ?? null, 'form_key' => strtolower((string) $v['form_key']),
        ];
    }

    public function attributes(): array
    {
        return __('farm_cases.fields') + __('crop_photos.fields');
    }

    public function messages(): array
    {
        return $this->pictureMessages((int) CaseSettings::get('photos')) + ['question.min' => __('farm_cases.errors.question_short'), 'question.required' => __('farm_cases.errors.question_short')];
    }
}
